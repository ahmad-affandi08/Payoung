import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/Penyedia.dart';
import '../Data/RepositoriKasir.dart';
import '../Domain/Perangkat/PemindaiKamera.dart';
import '../Domain/Perangkat/PengaturanPerangkat.dart';
import '../Domain/Sesi/StafLokal.dart';
import 'BagianBantuan.dart';
import 'BagianLogPerangkat.dart';
import 'Komponen/FormatWaktu.dart';
import 'LembarMutasiKas.dart';
import 'Pengaturan/BagianDeteksiQris.dart';
import 'Pengaturan/BarisPengaturan.dart';
import 'Pengaturan/BagianPerangkat.dart';
import 'Pengaturan/DaftarKategoriPengaturan.dart';
import 'Pengaturan/DialogUbahPin.dart';
import 'Pengaturan/KategoriPengaturan.dart';
import 'Pengaturan/KesiapanPerangkat.dart';
import 'RuangKerja/IsiAreaKerja.dart';
import 'Struk/BagianLayarPelanggan.dart';
import 'Struk/BagianPrinter.dart';
import 'Struk/BagianRuteDapur.dart';
import 'Struk/BagianUjiPerangkat.dart';

/// Pengaturan perangkat kasir (PRD §17.2.7, D-301 disusun ulang D-367 gaya Majoo): kategori dikelompokkan Saat
/// berjualan, Kasir, Perangkat. Di layar lebar daftar ada di kolom kiri dan isinya di kanan (dua kolom saja, kesiapan
/// perangkat jadi kotak "perlu dicek" di atas daftar dan kelompok di Perangkat ini); di HP daftar tampil penuh dan satu
/// kategori dibuka dengan diketuk (tombol kembali di kepala). Satu pengaturan = satu baris. Semua pengaturan tersimpan lokal di perangkat ini dan langsung berlaku.
class LayarPengaturan extends ConsumerStatefulWidget {
  const LayarPengaturan({super.key});

  /// Area kerja minimum untuk panel kategori di samping isi; di bawah ini kategori jadi daftar penuh (HP).
  static const double lebarMinimumDuaKolom = 700;

  @override
  ConsumerState<LayarPengaturan> createState() => _LayarPengaturanState();
}

class _LayarPengaturanState extends ConsumerState<LayarPengaturan> {
  /// null = belum memilih (HP menampilkan daftar kategori; layar lebar membuka Perangkat).
  KategoriPengaturan? _kategori;

  Future<void> _Simpan(PengaturanPerangkat baru) => ref.read(penyediaPengaturanPerangkat.notifier).Simpan(baru);

  /// Audit kemudahan pakai #32: menyalakan mode latihan butuh PIN supervisor (izin `shift.selisih.setujui`) supaya
  /// penjualan sungguhan tidak hilang karena kasir lupa; kasir yang sudah ber-izin (atau Pemilik) tidak ditanya lagi.
  /// Mematikan selalu bebas.
  Future<void> _UbahPin(BuildContext context, StafLokal kasir) async {
    final berhasil = await showDialog<bool>(
      context: context,
      builder: (_) => DialogUbahPin(kasir: kasir),
    );
    if (berhasil == true && context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('PIN sudah diganti.')));
    }
  }

  Future<void> _AturModeLatihan(BuildContext context, WidgetRef ref, bool nilai) async {
    if (nilai && !(ref.read(penyediaSesi).kasir?.PunyaIzin(IzinKasir.shiftSelisihSetujui) ?? false)) {
      final penyetuju = await showDialog<StafLokal>(
        context: context,
        builder: (_) => const DialogPinSupervisor(
          izin: IzinKasir.shiftSelisihSetujui,
          judul: 'Nyalakan mode latihan',
          pesan: 'Selama mode latihan, penjualan tidak disimpan. Pilih supervisor yang menyetujui.',
        ),
      );
      if (penyetuju == null || !mounted) {
        return;
      }
    }
    ref.read(penyediaModeLatihan.notifier).Atur(nilai);
  }

  @override
  Widget build(BuildContext context) {
    final koneksi = ref.watch(penyediaKoneksi);
    final printer = ref.watch(penyediaPrinter);
    final tertunda = ref.watch(penyediaJumlahTertunda).value ?? 0;
    final pengaturanSinkron = ref.watch(penyediaPengaturanSinkron).value ?? const <String, String>{};
    final kesiapan = SusunKesiapanPerangkat(
      koneksi: koneksi,
      tertunda: tertunda,
      printer: printer,
      selisihJamDetik: int.tryParse(pengaturanSinkron[KunciPengaturan.selisihJamDetik] ?? ''),
      dataDiperbarui: DateTime.tryParse(pengaturanSinkron[KunciPengaturan.dataAwalPada] ?? '')?.toLocal(),
      sekarang: ref.watch(penyediaJam)(),
      responsServerMs: ref.watch(penyediaWaktuResponsServer),
    );
    final perluDicek = [for (final b in kesiapan.where((b) => b.nada == NadaStatus.Peringatan)) b.judul];
    final latihan = ref.watch(penyediaModeLatihan);
    final tersedia = [
      for (final k in KategoriPengaturan.values)
        if (k != KategoriPengaturan.qris || ref.watch(penyediaSumberNotifikasiBank).CekDidukung()) k,
    ];

    final lencana = <KategoriPengaturan, LencanaKategori>{
      if (perluDicek.isNotEmpty) KategoriPengaturan.perangkat: (teks: 'Cek', nada: NadaStatus.Peringatan),
      KategoriPengaturan.printer: switch (printer.keadaan) {
        KeadaanPrinter.BelumDiatur => (teks: 'Atur', nada: NadaStatus.Peringatan),
        KeadaanPrinter.Gagal => (teks: 'Cek', nada: NadaStatus.Peringatan),
        _ => (teks: 'Siap', nada: NadaStatus.Sukses),
      },
      if (latihan) KategoriPengaturan.latihan: (teks: 'Hidup', nada: NadaStatus.Info),
    };

    return LayoutBuilder(
      builder: (context, batas) {
        final duaKolom = batas.maxWidth >= LayarPengaturan.lebarMinimumDuaKolom;
        final aktif = _kategori ?? (duaKolom ? KategoriPengaturan.printer : null);
        final daftar = DaftarKategoriPengaturan(
          aktif: duaKolom ? aktif : null,
          saatPilih: (k) => setState(() => _kategori = k),
          tersedia: tersedia,
          lencana: lencana,
          nilai: {KategoriPengaturan.latihan: latihan ? 'Hidup' : 'Mati'},
          perluDicek: perluDicek,
          saatBukaPerluDicek: () => setState(() => _kategori = KategoriPengaturan.perangkat),
        );

        // HP: tanpa pilihan = daftar kategori penuh; dengan pilihan = isi satu kategori + tombol kembali.
        if (!duaKolom) {
          // Kunci berbeda supaya posisi gulir mulai dari atas setiap pindah antara daftar dan isi kategori.
          if (aktif == null) {
            return IsiAreaKerja(key: const ValueKey('DaftarPengaturan'), judul: 'Pengaturan', anak: [daftar]);
          }
          return IsiAreaKerja(
            key: ValueKey('IsiPengaturan-${aktif.name}'),
            judul: aktif.label,
            aksi: [
              TextButton.icon(
                key: const ValueKey('KembaliKeKategori'),
                onPressed: () => setState(() => _kategori = null),
                icon: const Icon(Icons.chevron_left),
                label: const Text('Semua pengaturan'),
              ),
            ],
            anak: [_IsiKategori(aktif, kesiapan)],
            panelSamping: const [],
          );
        }

        final teks = Theme.of(context).textTheme;
        return IsiAreaKerja(
          judul: 'Pengaturan',
          lebarMaksimum: 1400,
          anak: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                SizedBox(width: 300, child: daftar),
                const SizedBox(width: TokenJarak.jarak24),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Padding(
                        padding: const EdgeInsets.only(bottom: TokenJarak.jarak12),
                        child: Semantics(
                          header: true,
                          child: Text(aktif!.label, style: teks.titleLarge?.copyWith(fontWeight: FontWeight.w700)),
                        ),
                      ),
                      _IsiKategori(aktif, kesiapan),
                    ],
                  ),
                ),
              ],
            ),
          ],
        );
      },
    );
  }

  /// Isi satu kategori (D-367): kelompok berlabel berisi baris pengaturan (judul, satu kalimat, kontrol di kanan).
  Widget _IsiKategori(KategoriPengaturan kategori, List<ButirKesiapan> kesiapan) {
    final pengaturan = ref.watch(penyediaPengaturanPerangkat);

    Widget Segmen<T>(Key? kunci, List<T> nilai, String Function(T) label, T pilihan, ValueChanged<T> saatUbah) =>
        SegmentedButton<T>(
          key: kunci,
          showSelectedIcon: false,
          segments: [for (final v in nilai) ButtonSegment(value: v, label: Text(label(v)))],
          selected: {pilihan},
          onSelectionChanged: (p) => saatUbah(p.single),
        );

    Widget Bungkus(String? judul, Widget isi) => KelompokPengaturan(
      judul: judul,
      anak: [IsiKelompok(anak: isi)],
    );

    return switch (kategori) {
      KategoriPengaturan.printer => const Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [BagianPrinter(), _KelompokRuteDapur()],
      ),
      KategoriPengaturan.tampilan => KelompokPengaturan(
        judul: 'Layar',
        anak: [
          BarisPengaturan(
            judul: 'Ukuran tampilan',
            keterangan: 'Kecil memuat lebih banyak di layar, Besar memperbesar huruf.',
            kontrolLebar: true,
            kontrol: Segmen(
              null,
              UkuranTampilan.values,
              (u) => u.label,
              pengaturan.ukuran,
              (u) => _Simpan(pengaturan.copyWith(ukuran: u)),
            ),
          ),
          BarisPengaturan(
            judul: 'Posisi keranjang',
            kontrolLebar: true,
            keterangan: 'Kiri cocok untuk kasir kidal.',
            kontrol: Segmen(
              null,
              PosisiKeranjang.values,
              (p) => p.label,
              pengaturan.posisiKeranjang,
              (p) => _Simpan(pengaturan.copyWith(posisiKeranjang: p)),
            ),
          ),
          BarisPengaturan(
            judul: 'Tampilan produk',
            kontrolLebar: true,
            keterangan: 'Bawaannya mengikuti jenis usaha outlet.',
            kontrol: Segmen(
              const ValueKey('TampilanKatalog'),
              TampilanKatalog.values,
              (t) => t.label,
              pengaturan.tampilanKatalog,
              (t) => _Simpan(pengaturan.copyWith(tampilanKatalog: t)),
            ),
          ),
        ],
      ),
      KategoriPengaturan.pemindai => KelompokPengaturan(
        judul: 'Pemindai barcode',
        anak: [
          BarisPengaturan(
            judul: 'Bunyi & getar saat memindai',
            keterangan: 'Menandai pindaian berhasil atau gagal.',
            kontrol: Switch(
              key: const ValueKey('UmpanBalikPindai'),
              value: pengaturan.umpanBalikPindai,
              onChanged: (nilai) => _Simpan(pengaturan.copyWith(umpanBalikPindai: nilai)),
            ),
          ),
          if (ref.watch(penyediaPemindaiKamera).CekTersedia())
            BarisPengaturan(
              judul: 'Kamera pemindai',
              kontrolLebar: true,
              keterangan: 'Kamera yang dibuka tombol kamera di layar Jual.',
              kontrol: Segmen(
                const ValueKey('KameraPindai'),
                ArahKamera.values,
                (a) => a.label,
                pengaturan.kameraPindai,
                (a) => _Simpan(pengaturan.copyWith(kameraPindai: a)),
              ),
            ),
        ],
      ),
      KategoriPengaturan.layarPelanggan => Bungkus(null, const BagianLayarPelanggan()),
      KategoriPengaturan.qris => Bungkus('Deteksi dana masuk', const BagianDeteksiQris()),
      KategoriPengaturan.kunci => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const _KelompokKasirMasuk(),
          KelompokPengaturan(
            judul: 'Keamanan',
            anak: [
              BarisPengaturan(
                judul: 'Kunci otomatis',
                keterangan: 'Layar terkunci bila tidak disentuh. Shift tetap terbuka.',
                kontrol: SizedBox(
                  width: 180,
                  child: DropdownButtonFormField<int>(
                    isExpanded: true,
                    key: ValueKey(pengaturan.menitKunciOtomatis),
                    initialValue: pengaturan.menitKunciOtomatis,
                    decoration: const InputDecoration(isDense: true),
                    items: [
                      for (final menit in {...PengaturanPerangkat.pilihanMenitKunci, pengaturan.menitKunciOtomatis})
                        DropdownMenuItem(value: menit, child: Text(PengaturanPerangkat.AmbilLabelKunci(menit))),
                    ],
                    onChanged: (menit) =>
                        menit == null ? null : _Simpan(pengaturan.copyWith(menitKunciOtomatis: menit)),
                  ),
                ),
              ),
              if (ref.watch(penyediaSesi).kasir case final kasir?)
                BarisPengaturan(
                  judul: 'PIN saya',
                  keterangan: 'Ganti PIN ${kasir.nama}. Perlu internet dan PIN lama.',
                  kontrol: OutlinedButton(
                    key: const ValueKey('UbahPin'),
                    onPressed: () => unawaited(_UbahPin(context, kasir)),
                    child: const Text('Ubah PIN'),
                  ),
                ),
            ],
          ),
        ],
      ),
      KategoriPengaturan.latihan => KelompokPengaturan(
        anak: [
          BarisPengaturan(
            judul: 'Mode latihan',
            keterangan:
                'Untuk melatih kasir baru. Transaksi tidak disimpan, tidak dicetak, dan tidak mengubah stok atau kas. '
                'Menyalakannya butuh PIN supervisor, dan mati lagi saat aplikasi dibuka ulang.',
            kontrol: Switch(
              key: const ValueKey('ModeLatihan'),
              value: ref.watch(penyediaModeLatihan),
              onChanged: (nilai) => unawaited(_AturModeLatihan(context, ref, nilai)),
            ),
          ),
        ],
      ),
      KategoriPengaturan.perangkat => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          KelompokKesiapanPerangkat(butir: kesiapan),
          const KelompokPengaturan(judul: 'Sinkron', anak: [_RingkasanSinkron()]),
          const BagianPerangkat(),
        ],
      ),
      KategoriPengaturan.uji => Bungkus('Printer, laci, dan pemindai', const BagianUjiPerangkat()),
      KategoriPengaturan.bantuan => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Bungkus('Hubungi tim Payoung', const BagianBantuan()),
          Bungkus('Log & laporan galat', const BagianLogPerangkat()),
        ],
      ),
    };
  }
}

/// Kasir yang sedang masuk dengan Ganti kasir dan Kunci layar (D-367: pindah dari Perangkat ke Kunci & PIN).
class _KelompokKasirMasuk extends ConsumerWidget {
  const _KelompokKasirMasuk();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final sesi = ref.watch(penyediaSesi);
    final teks = Theme.of(context).textTheme;
    return KelompokPengaturan(
      judul: 'Kasir yang masuk',
      anak: [
        BarisPengaturan(
          ikon: Icons.person_outline,
          judul: sesi.kasir?.nama ?? '-',
          keterangan: sesi.kasir == null ? null : (sesi.kasir!.pemilik ? 'Pemilik' : 'Kasir'),
          bawah: Wrap(
            spacing: TokenJarak.jarak8,
            runSpacing: TokenJarak.jarak8,
            children: [
              OutlinedButton.icon(
                key: const ValueKey('GantiKasir'),
                onPressed: sesi.kasir == null ? null : () => ref.read(penyediaSesi.notifier).Kunci(gantiKasir: true),
                icon: const Icon(Icons.swap_horiz),
                label: const Text('Ganti kasir'),
              ),
              OutlinedButton.icon(
                key: const ValueKey('KunciLayar'),
                onPressed: sesi.kasir == null ? null : () => ref.read(penyediaSesi.notifier).Kunci(),
                icon: const Icon(Icons.lock_outline),
                label: const Text('Kunci layar'),
              ),
              Text(
                'Shift tetap terbuka.',
                style: teks.bodySmall?.copyWith(color: TokenWarna.AmbilDari(context).teksSekunder),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Stasiun dapur & bar di Printer & struk: penyunting rute dalam kartu berlabel.
class _KelompokRuteDapur extends StatelessWidget {
  const _KelompokRuteDapur();

  @override
  Widget build(BuildContext context) => const KelompokPengaturan(
    judul: 'Dapur & bar',
    anak: [IsiKelompok(anak: BagianRuteDapur())],
  );
}

/// Ringkasan sinkron di Perangkat ini: sinkron terakhir dan jumlah data tertunda. Kirim sekarang ada di menu Sinkron.
class _RingkasanSinkron extends ConsumerWidget {
  const _RingkasanSinkron();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final tertunda = ref.watch(penyediaJumlahTertunda).value ?? 0;
    final pengaturan = ref.watch(penyediaPengaturanSinkron).value ?? const <String, String>{};
    final terakhir = DateTime.tryParse(pengaturan[KunciPengaturan.sinkronTerakhir] ?? '')?.toLocal();
    return BarisPengaturan(
      judul: terakhir == null ? 'Belum pernah sinkron' : 'Sinkron terakhir ${FormatWaktu.FormatTanggalJam(terakhir)}',
      keterangan: tertunda == 0
          ? 'Semua data sudah terkirim.'
          : '$tertunda data belum terkirim. Kirim dari menu Sinkron.',
    );
  }
}
