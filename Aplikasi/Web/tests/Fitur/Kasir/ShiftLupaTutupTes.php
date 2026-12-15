<?php

declare(strict_types=1);

use App\Domain\Akuntansi\Enum\JenisSumberJurnal;
use App\Domain\Akuntansi\Model\Jurnal;
use App\Domain\Bersama\Audit\Model\LogAudit;
use App\Domain\Kasir\Enum\StatusShift;
use App\Domain\Kasir\Model\Shift;
use Tests\Pendukung\Kasir\BantuanKasir;
use Tests\Pendukung\Organisasi\BantuanOrganisasi;
use Tests\Pendukung\Organisasi\BantuanPerangkat;
use Tests\Pendukung\Tenant\BantuanPendaftaran;

beforeEach(function (): void {
    BantuanPendaftaran::SiapkanPrasyarat();
});

describe('F-06 BR-06.1 D-341: shift yang lupa ditutup kemarin tidak menahan shift hari ini', function (): void {
    $kemarin = fn (): array => ['DibukaPada' => now()->subDays(2)->utc()->toIso8601ZuluString()];

    it('perangkat yang sama: shift lama ditutup otomatis (kas aktual = seharusnya, perlu tinjauan) dan shift baru diterima', function () use ($kemarin): void {
        $k = BantuanKasir::Siapkan($this);
        $lama = BantuanKasir::ItemBukaShift($k['Kasir'], timpa: $kemarin());
        $baru = BantuanKasir::ItemBukaShift($k['Kasir']);

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$lama]))->toBe([['Diterima', null]])
            ->and(BantuanKasir::KirimRingkas($this, $k['Token'], [$baru]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $shiftLama = Shift::query()->where('Uuid', $lama['Uuid'])->firstOrFail();
        $shiftBaru = Shift::query()->where('Uuid', $baru['Uuid'])->firstOrFail();

        expect($shiftLama->Status)->toBe(StatusShift::Tertutup)
            ->and($shiftLama->PerluTinjauan)->toBeTrue()
            ->and($shiftLama->AlasanTinjauan)->toContain('Ditutup otomatis')
            ->and($shiftLama->KasAktual)->toBe($shiftLama->KasSeharusnya)
            ->and($shiftLama->Selisih)->toBe('0.00')
            ->and($shiftLama->DitutupOleh)->toBe($k['Kasir']->Id)
            ->and($shiftBaru->Status)->toBe(StatusShift::Terbuka)
            ->and(LogAudit::query()->where('Peristiwa', 'shift.tutup-paksa')->count())->toBe(1);
    });

    it('perangkat lain: kasir yang sama membuka shift baru, shift kemarin di perangkat pertama ditutup otomatis', function () use ($kemarin): void {
        $k = BantuanKasir::Siapkan($this);
        $lama = BantuanKasir::ItemBukaShift($k['Kasir'], timpa: $kemarin());
        BantuanKasir::KirimRingkas($this, $k['Token'], [$lama]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $b = BantuanPerangkat::BuatDanAktifkan($this, $k['Tenant']->Id, $k['Outlet'], nama: 'Kasir Belakang');

        // Pemeriksaan sebelum buka shift (online) tidak lagi menghalangi: shift kemarin tidak dihitung.
        $this->withToken($b['Token'])->getJson('/api/pos/v1/shift/kasir-terbuka?UuidPengguna='.$k['Kasir']->Uuid)
            ->assertOk()->assertJson(['Shift' => []]);

        $baru = BantuanKasir::ItemBukaShift($k['Kasir']);
        expect(BantuanKasir::KirimRingkas($this, $b['Token'], [$baru]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(Shift::query()->where('Uuid', $lama['Uuid'])->firstOrFail()->Status)->toBe(StatusShift::Tertutup)
            ->and(Shift::query()->where('Uuid', $baru['Uuid'])->firstOrFail()->PerluTinjauan)->toBeFalse();
    });

    it('shift hari yang sama tetap ditolak atau ditandai: aturan BR-06.1 untuk shift ganda sungguhan tidak berubah', function (): void {
        $k = BantuanKasir::Siapkan($this);
        $pertama = BantuanKasir::ItemBukaShift($k['Kasir']);
        $kedua = BantuanKasir::ItemBukaShift($k['Kasir']);

        $hasil = BantuanKasir::Kirim($this, $k['Token'], [$pertama, $kedua])->assertOk()->json('Hasil');

        expect($hasil[0]['Status'])->toBe('Diterima')
            ->and($hasil[1]['Status'])->toBe('Ditolak')
            ->and($hasil[1]['Galat']['Kode'])->toBe('ShiftSudahTerbuka');

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(Shift::query()->where('Uuid', $pertama['Uuid'])->firstOrFail()->Status)->toBe(StatusShift::Terbuka);
    });

    it('shift bersama milik kasir lain di perangkat lain tidak disentuh', function () use ($kemarin): void {
        $k = BantuanKasir::Siapkan($this);
        $milikSupervisor = BantuanKasir::ItemBukaShift($k['Supervisor'], timpa: $kemarin());
        BantuanKasir::KirimRingkas($this, $k['Token'], [$milikSupervisor]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $b = BantuanPerangkat::BuatDanAktifkan($this, $k['Tenant']->Id, $k['Outlet'], nama: 'Kasir Belakang');
        $baru = BantuanKasir::ItemBukaShift($k['Kasir']);

        expect(BantuanKasir::KirimRingkas($this, $b['Token'], [$baru]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(Shift::query()->where('Uuid', $milikSupervisor['Uuid'])->firstOrFail()->Status)->toBe(StatusShift::Terbuka);
    });

    it('hitungan kas asli yang menyusul dari perangkat menggantikan tutup otomatis, lengkap dengan jurnal selisihnya', function () use ($kemarin): void {
        $k = BantuanKasir::Siapkan($this);
        $lama = BantuanKasir::ItemBukaShift($k['Kasir'], timpa: $kemarin());
        BantuanKasir::KirimRingkas($this, $k['Token'], [$lama]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $b = BantuanPerangkat::BuatDanAktifkan($this, $k['Tenant']->Id, $k['Outlet'], nama: 'Kasir Belakang');
        BantuanKasir::KirimRingkas($this, $b['Token'], [BantuanKasir::ItemBukaShift($k['Kasir'])]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $seharusnya = Shift::query()->where('Uuid', $lama['Uuid'])->firstOrFail()->KasSeharusnya;
        $kurang = bcsub($seharusnya, '5000', 2);
        // Perangkat pertama baru online: hitungannya kurang Rp 5.000.
        $tutup = ['Jenis' => 'Shift.Tutup', 'Uuid' => BantuanKasir::Uuid(), 'Data' => [
            'UuidShift' => $lama['Uuid'], 'UuidPengguna' => $k['Kasir']->Uuid, 'DitutupPada' => now()->subDay()->utc()->toIso8601ZuluString(),
            'KasAktual' => $kurang, 'PecahanKasAkhir' => null, 'NonTunai' => [], 'Alasan' => 'Uang kurang saat dihitung', 'UuidPenyetuju' => $k['Supervisor']->Uuid,
            'Ringkasan' => ['KasSeharusnya' => $seharusnya, 'Selisih' => '-5000.00'],
        ]];

        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$tutup]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $shift = Shift::query()->where('Uuid', $lama['Uuid'])->firstOrFail();

        expect($shift->KasAktual)->toBe($kurang)
            ->and($shift->Selisih)->toBe('-5000.00')
            ->and($shift->AlasanTinjauan)->toContain('menggantikan tutup otomatis')
            ->and(Jurnal::query()->where('JenisSumber', JenisSumberJurnal::TutupShift)->where('IdSumber', $shift->Id)->count())->toBe(1);

        // Kiriman ulang = duplikat, bukan jurnal kedua.
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$tutup]))->toBe([['Duplikat', null]]);
        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        expect(Jurnal::query()->where('IdSumber', $shift->Id)->where('JenisSumber', JenisSumberJurnal::TutupShift)->count())->toBe(1);
    });

    it('shift yang dibuka ulang lalu ditutup otomatis mempertahankan selisih hitungan sebelumnya', function () use ($kemarin): void {
        $k = BantuanKasir::Siapkan($this);
        $lama = BantuanKasir::ItemBukaShift($k['Kasir'], timpa: $kemarin());
        $kurang = ['Jenis' => 'Shift.Tutup', 'Uuid' => BantuanKasir::Uuid(), 'Data' => [
            'UuidShift' => $lama['Uuid'], 'UuidPengguna' => $k['Kasir']->Uuid, 'DitutupPada' => now()->subDays(2)->addHour()->utc()->toIso8601ZuluString(),
            'KasAktual' => '493000.00', 'PecahanKasAkhir' => null, 'NonTunai' => [], 'Alasan' => 'Uang kurang saat dihitung', 'UuidPenyetuju' => $k['Supervisor']->Uuid,
            'Ringkasan' => ['KasSeharusnya' => '500000.00', 'Selisih' => '-7000.00'],
        ]];
        $bukaUlang = ['Jenis' => 'Shift.BukaUlang', 'Uuid' => BantuanKasir::Uuid(), 'Data' => [
            'UuidShift' => $lama['Uuid'], 'UuidPengguna' => $k['Kasir']->Uuid, 'UuidPenyetuju' => $k['Supervisor']->Uuid,
            'Alasan' => 'Lupa mencatat penjualan terakhir', 'DibukaUlangPada' => now()->subDays(2)->addHours(2)->utc()->toIso8601ZuluString(),
        ]];
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$lama, $kurang, $bukaUlang]))->toBe(array_fill(0, 3, ['Diterima', null]));
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [BantuanKasir::ItemBukaShift($k['Kasir'])]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $shift = Shift::query()->where('Uuid', $lama['Uuid'])->firstOrFail();

        expect($shift->Status)->toBe(StatusShift::Tertutup)
            ->and($shift->Selisih)->toBe('-7000.00')
            ->and($shift->KasAktual)->toBe('493000.00');
        // Jurnal yang berlaku: selisih lama dicatat lagi (jurnal awal + pembalik + tutup otomatis).
        expect(Jurnal::query()->where('JenisSumber', JenisSumberJurnal::TutupShift)->where('IdSumber', $shift->Id)->count())->toBe(3);

        // Tutup lama yang terkirim ulang tidak menimpa tutupan otomatis.
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$kurang]))->toBe([['Duplikat', null]]);

        // Hitungan baru dari perangkat menggantikannya: jurnal tutup otomatis dibalik, hanya yang baru yang berlaku.
        $baru = $kurang;
        $baru['Uuid'] = BantuanKasir::Uuid();
        $baru['Data'] = ['DitutupPada' => now()->subDay()->utc()->toIso8601ZuluString(), 'KasAktual' => '497000.00'] + $kurang['Data'];
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$baru]))->toBe([['Diterima', null]]);

        BantuanOrganisasi::AturKonteks($k['Tenant']->Id);
        $shift->refresh();
        expect($shift->Selisih)->toBe('-3000.00')
            ->and(Jurnal::query()->where('JenisSumber', JenisSumberJurnal::TutupShift)->where('IdSumber', $shift->Id)->count())->toBe(5);
    });

    it('alasan dari perangkat tidak bisa memalsukan penanda tutup otomatis', function (): void {
        $k = BantuanKasir::Siapkan($this);
        $buka = BantuanKasir::ItemBukaShift($k['Kasir']);
        $tutup = ['Jenis' => 'Shift.Tutup', 'Uuid' => BantuanKasir::Uuid(), 'Data' => [
            'UuidShift' => $buka['Uuid'], 'UuidPengguna' => $k['Kasir']->Uuid, 'DitutupPada' => now()->utc()->toIso8601ZuluString(),
            'KasAktual' => '500000.00', 'PecahanKasAkhir' => null, 'NonTunai' => [], 'Alasan' => 'Ditutup otomatis: karangan', 'UuidPenyetuju' => null,
            'Ringkasan' => ['KasSeharusnya' => '500000.00', 'Selisih' => '0.00'],
        ]];
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$buka, $tutup]))->toBe(array_fill(0, 2, ['Diterima', null]));

        $lagi = $tutup;
        $lagi['Uuid'] = BantuanKasir::Uuid();
        $lagi['Data']['KasAktual'] = '400000.00';
        expect(BantuanKasir::KirimRingkas($this, $k['Token'], [$lagi]))->toBe([['Ditolak', 'ShiftSudahDitutup']]);
    });
});
