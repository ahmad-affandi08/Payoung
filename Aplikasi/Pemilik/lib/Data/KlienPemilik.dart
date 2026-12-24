import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:klien_api/KlienApi.dart';

import 'AksiCepat.dart';

/// Tenant yang boleh diakses pengguna di Aplikasi Owner.
class TenantPemilik {
  const TenantPemilik({required this.uuid, required this.nama, required this.pemilik});

  final String uuid;
  final String nama;
  final bool pemilik;

  static TenantPemilik DariJson(Map<String, Object?> json) => TenantPemilik(
    uuid: UraiJson.AmbilTeks(json['Uuid']),
    nama: UraiJson.AmbilTeks(json['Nama']),
    pemilik: UraiJson.AmbilBenar(json['Pemilik']),
  );
}

/// Hasil masuk: token + tenant, atau tantangan dua faktor.
class HasilMasukPemilik {
  const HasilMasukPemilik({this.token, this.namaPengguna = '', this.tenant = const [], this.tokenTantangan});

  final String? token;
  final String namaPengguna;
  final List<TenantPemilik> tenant;

  /// Terisi bila akun memakai 2FA: kirim kode lewat [KlienPemilik.MasukDuaFaktor].
  final String? tokenTantangan;

  bool get perluDuaFaktor => tokenTantangan != null;

  static HasilMasukPemilik DariJson(Map<String, Object?> json) => HasilMasukPemilik(
    token: UraiJson.AmbilTeksAtauNull(json['Token']),
    namaPengguna: UraiJson.AmbilTeks(UraiJson.AmbilPeta(json['Pengguna'])['Nama']),
    tenant: [for (final t in UraiJson.AmbilDaftarPeta(json['Tenant'])) TenantPemilik.DariJson(t)],
    tokenTantangan: UraiJson.AmbilBenar(json['PerluDuaFaktor'])
        ? UraiJson.AmbilTeksAtauNull(json['TokenTantangan'])
        : null,
  );
}

class OutletRingkas {
  const OutletRingkas({required this.uuid, required this.nama});

  final String uuid;
  final String nama;

  static OutletRingkas DariJson(Map<String, Object?> json) =>
      OutletRingkas(uuid: UraiJson.AmbilTeks(json['Uuid']), nama: UraiJson.AmbilTeks(json['Nama']));
}

/// Satu baris nilai (per outlet, per produk, per jam, dll.). Uang & jumlah berupa string desimal.
class BarisNilai {
  const BarisNilai({required this.nama, required this.omzet, this.jumlah, this.transaksi});

  final String nama;
  final String omzet;
  final String? jumlah;
  final int? transaksi;

  static BarisNilai DariJson(Map<String, Object?> json, {String kunciNama = 'Nama'}) => BarisNilai(
    nama: json[kunciNama] is int ? '${json[kunciNama]}' : UraiJson.AmbilTeks(json[kunciNama]),
    omzet: UraiJson.AmbilDesimal(json['Omzet']),
    jumlah: UraiJson.AmbilDesimalAtauNull(json['Jumlah']),
    transaksi: UraiJson.AmbilBulatAtauNull(json['Transaksi']),
  );
}

class HalPerluTindakan {
  const HalPerluTindakan({required this.jenis, required this.judul, required this.keterangan});

  final String jenis;
  final String judul;
  final String keterangan;

  static HalPerluTindakan DariJson(Map<String, Object?> json) => HalPerluTindakan(
    jenis: UraiJson.AmbilTeks(json['Jenis']),
    judul: UraiJson.AmbilTeks(json['Judul']),
    keterangan: UraiJson.AmbilTeks(json['Keterangan']),
  );
}

/// Dasbor OWN-02: satu angka besar (omzet) + perbandingan, lalu hal yang butuh tindakan.
class DasborPemilik {
  const DasborPemilik({
    required this.tanggal,
    required this.outlet,
    required this.omzet,
    required this.labaKotor,
    required this.transaksi,
    required this.rataRata,
    required this.omzetKemarin,
    required this.omzetMingguLalu,
    required this.perOutlet,
    required this.perJam,
    required this.produkTeratas,
    required this.perluTindakan,
  });

  final String tanggal;
  final List<OutletRingkas> outlet;
  final String omzet;

  /// Null bila pengguna tidak berizin melihat laporan keuangan.
  final String? labaKotor;
  final int transaksi;
  final String rataRata;
  final String omzetKemarin;
  final String omzetMingguLalu;
  final List<BarisNilai> perOutlet;
  final List<BarisNilai> perJam;
  final List<BarisNilai> produkTeratas;
  final List<HalPerluTindakan> perluTindakan;

  static DasborPemilik DariJson(Map<String, Object?> json) {
    final r = UraiJson.AmbilPeta(json['Ringkasan']);
    return DasborPemilik(
      tanggal: UraiJson.AmbilTeks(json['Tanggal']),
      outlet: [for (final o in UraiJson.AmbilDaftarPeta(json['Outlet'])) OutletRingkas.DariJson(o)],
      omzet: UraiJson.AmbilDesimal(r['Omzet']),
      labaKotor: UraiJson.AmbilDesimalAtauNull(r['LabaKotor']),
      transaksi: UraiJson.AmbilBulat(r['Transaksi']),
      rataRata: UraiJson.AmbilDesimal(r['RataRata']),
      omzetKemarin: UraiJson.AmbilDesimal(r['OmzetKemarin']),
      omzetMingguLalu: UraiJson.AmbilDesimal(r['OmzetMingguLalu']),
      perOutlet: [for (final o in UraiJson.AmbilDaftarPeta(json['PerOutlet'])) BarisNilai.DariJson(o)],
      perJam: [for (final j in UraiJson.AmbilDaftarPeta(json['PerJam'])) BarisNilai.DariJson(j, kunciNama: 'Jam')],
      produkTeratas: [for (final p in UraiJson.AmbilDaftarPeta(json['ProdukTeratas'])) BarisNilai.DariJson(p)],
      perluTindakan: [for (final h in UraiJson.AmbilDaftarPeta(json['PerluTindakan'])) HalPerluTindakan.DariJson(h)],
    );
  }
}

class LaporanPenjualanPemilik {
  const LaporanPenjualanPemilik({required this.kelompok, required this.baris, required this.totalOmzet});

  final String kelompok;
  final List<BarisNilai> baris;
  final String totalOmzet;

  static LaporanPenjualanPemilik DariJson(Map<String, Object?> json) => LaporanPenjualanPemilik(
    kelompok: UraiJson.AmbilTeks(json['Kelompok']),
    baris: [for (final b in UraiJson.AmbilDaftarPeta(json['Baris'])) BarisNilai.DariJson(b)],
    totalOmzet: UraiJson.AmbilDesimal(UraiJson.AmbilPeta(json['Total'])['Omzet']),
  );
}

/// OWN-05: satu angka laba rugi untuk periode ini dan periode pembanding sama panjang.
class NilaiLabaRugi {
  const NilaiLabaRugi({required this.nilai, required this.nilaiSebelumnya});

  final String nilai;
  final String nilaiSebelumnya;

  static NilaiLabaRugi DariJson(Map<String, Object?> json) => NilaiLabaRugi(
    nilai: UraiJson.AmbilDesimal(json['Nilai']),
    nilaiSebelumnya: UraiJson.AmbilDesimal(json['NilaiSebelumnya']),
  );
}

/// Satu baris rincian laba rugi: akun (`Jenis` = Akun), kepala/subtotal kelompok, atau baris laba.
class BarisLabaRugi {
  const BarisLabaRugi({
    required this.jenis,
    required this.kelompok,
    required this.label,
    required this.kode,
    required this.nilai,
    required this.nilaiSebelumnya,
  });

  final String jenis;
  final String kelompok;
  final String label;
  final String? kode;
  final String? nilai;
  final String? nilaiSebelumnya;

  static BarisLabaRugi DariJson(Map<String, Object?> json) => BarisLabaRugi(
    jenis: UraiJson.AmbilTeks(json['Jenis']),
    kelompok: UraiJson.AmbilTeks(json['Kelompok']),
    label: UraiJson.AmbilTeks(json['Label']),
    kode: UraiJson.AmbilTeksAtauNull(json['Kode']),
    nilai: UraiJson.AmbilDesimalAtauNull(json['Nilai']),
    nilaiSebelumnya: UraiJson.AmbilDesimalAtauNull(json['NilaiSebelumnya']),
  );
}

/// OWN-05: laba rugi sederhana (`GET laporan/laba-rugi`), angkanya sama dengan laporan keuangan di back-office.
class LabaRugiPemilik {
  const LabaRugiPemilik({
    required this.dari,
    required this.sampai,
    required this.pendapatan,
    required this.hpp,
    required this.labaKotor,
    required this.beban,
    required this.labaBersih,
    required this.baris,
  });

  final String dari;
  final String sampai;
  final NilaiLabaRugi pendapatan;
  final NilaiLabaRugi hpp;
  final NilaiLabaRugi labaKotor;
  final NilaiLabaRugi beban;
  final NilaiLabaRugi labaBersih;
  final List<BarisLabaRugi> baris;

  static LabaRugiPemilik DariJson(Map<String, Object?> json) {
    final ringkasan = UraiJson.AmbilPeta(json['Ringkasan']);
    final periode = UraiJson.AmbilPeta(json['Periode']);
    NilaiLabaRugi Ambil(String kunci) => NilaiLabaRugi.DariJson(UraiJson.AmbilPeta(ringkasan[kunci]));
    return LabaRugiPemilik(
      dari: UraiJson.AmbilTeks(periode['Dari']),
      sampai: UraiJson.AmbilTeks(periode['Sampai']),
      pendapatan: Ambil('Pendapatan'),
      hpp: Ambil('Hpp'),
      labaKotor: Ambil('LabaKotor'),
      beban: Ambil('Beban'),
      labaBersih: Ambil('LabaBersih'),
      baris: [for (final b in UraiJson.AmbilDaftarPeta(json['Baris'])) BarisLabaRugi.DariJson(b)],
    );
  }
}

/// D-255: satu angka uang kas (masuk, keluar, atau selisih) dengan pembanding dan persen perubahan dari server.
/// [perubahan] null bila pembanding nol.
class AngkaUangKas {
  const AngkaUangKas({required this.nilai, required this.nilaiSebelumnya, required this.perubahan});

  final String nilai;
  final String nilaiSebelumnya;
  final String? perubahan;
}

/// D-255: satu kelompok uang masuk atau keluar (Penjualan, Belanja stok, Gaji, ...) beserta porsinya.
class KelompokUangKas {
  const KelompokUangKas({
    required this.kelompok,
    required this.nilai,
    required this.nilaiSebelumnya,
    required this.porsi,
  });

  final String kelompok;
  final String nilai;
  final String nilaiSebelumnya;
  final String? porsi;

  static KelompokUangKas DariJson(Map<String, Object?> json) => KelompokUangKas(
    kelompok: UraiJson.AmbilTeks(json['Kelompok']),
    nilai: UraiJson.AmbilDesimal(json['Nilai']),
    nilaiSebelumnya: UraiJson.AmbilDesimal(json['NilaiSebelumnya']),
    porsi: UraiJson.AmbilDesimalAtauNull(json['Porsi']),
  );
}

/// D-255: uang yang benar-benar masuk dan keluar kas & bank (`GET laporan/pemasukan-pengeluaran`), angkanya sama
/// dengan halaman Pemasukan & Pengeluaran di back-office. Tanpa HPP.
class UangKasPemilik {
  const UangKasPemilik({
    required this.dari,
    required this.sampai,
    required this.jenisPembanding,
    required this.masuk,
    required this.keluar,
    required this.selisih,
    required this.kelompokMasuk,
    required this.kelompokKeluar,
    required this.cocok,
    required this.selisihKecocokan,
    required this.adaAkunKas,
  });

  final String dari;
  final String sampai;

  /// `Kemarin`, `MingguLalu`, `BulanLalu`, `TahunLalu`, atau `PeriodeSebelumnya`.
  final String jenisPembanding;
  final AngkaUangKas masuk;
  final AngkaUangKas keluar;
  final AngkaUangKas selisih;
  final List<KelompokUangKas> kelompokMasuk;
  final List<KelompokUangKas> kelompokKeluar;

  /// Selisih uang + di luar usaha sama dengan perubahan saldo kas & bank pada periode yang sama.
  final bool cocok;
  final String selisihKecocokan;
  final bool adaAkunKas;

  static UangKasPemilik DariJson(Map<String, Object?> json) {
    final periode = UraiJson.AmbilPeta(json['Periode']);
    final ringkasan = UraiJson.AmbilPeta(json['Ringkasan']);
    final kecocokan = UraiJson.AmbilPeta(json['Kecocokan']);
    AngkaUangKas Angka(String kunci, String sebelumnya, String perubahan) => AngkaUangKas(
      nilai: UraiJson.AmbilDesimal(ringkasan[kunci]),
      nilaiSebelumnya: UraiJson.AmbilDesimal(ringkasan[sebelumnya]),
      perubahan: UraiJson.AmbilDesimalAtauNull(ringkasan[perubahan]),
    );
    return UangKasPemilik(
      dari: UraiJson.AmbilTeks(periode['Dari']),
      sampai: UraiJson.AmbilTeks(periode['Sampai']),
      jenisPembanding: UraiJson.AmbilTeks(periode['Pembanding'], 'PeriodeSebelumnya'),
      masuk: Angka('Masuk', 'MasukSebelumnya', 'PerubahanMasuk'),
      keluar: Angka('Keluar', 'KeluarSebelumnya', 'PerubahanKeluar'),
      selisih: Angka('Selisih', 'SelisihSebelumnya', 'PerubahanSelisih'),
      kelompokMasuk: [for (final k in UraiJson.AmbilDaftarPeta(json['KelompokMasuk'])) KelompokUangKas.DariJson(k)],
      kelompokKeluar: [for (final k in UraiJson.AmbilDaftarPeta(json['KelompokKeluar'])) KelompokUangKas.DariJson(k)],
      cocok: UraiJson.AmbilBenar(kecocokan['Cocok'], true),
      selisihKecocokan: UraiJson.AmbilDesimal(kecocokan['Selisih']),
      adaAkunKas: UraiJson.AmbilBenar(json['AdaAkunKas'], true),
    );
  }
}

/// OWN-09: skor risiko satu kasir pada periode laporan, dengan alasan berteks (petunjuk untuk diperiksa, bukan bukti).
class RisikoKasirPemilik {
  const RisikoKasirPemilik({
    required this.nama,
    required this.skor,
    required this.tingkat,
    required this.alasan,
    required this.jumlahTransaksi,
    required this.jumlahVoid,
  });

  final String nama;
  final int skor;

  /// `Tinggi`, `Sedang`, atau `Rendah`.
  final String tingkat;
  final List<String> alasan;
  final int jumlahTransaksi;
  final int jumlahVoid;

  static RisikoKasirPemilik DariJson(Map<String, Object?> json) => RisikoKasirPemilik(
    nama: UraiJson.AmbilTeks(json['NamaKasir']),
    skor: UraiJson.AmbilBulat(json['Skor']),
    tingkat: UraiJson.AmbilTeks(json['Tingkat']),
    alasan: [for (final a in (json['Alasan'] as List<Object?>? ?? const [])) UraiJson.AmbilTeks(a)],
    jumlahTransaksi: UraiJson.AmbilBulat(json['JumlahTransaksi']),
    jumlahVoid: UraiJson.AmbilBulat(json['JumlahVoid']),
  );
}

/// OWN-06: satu baris saldo stok (produk × lokasi stok).
class SaldoStokPemilik {
  const SaldoStokPemilik({
    required this.uuidProduk,
    required this.uuidGudang,
    required this.nama,
    required this.sku,
    required this.satuan,
    required this.lokasi,
    required this.jumlah,
    required this.nilai,
    this.minimum,
  });

  final String uuidProduk;
  final String uuidGudang;
  final String nama;
  final String? sku;
  final String satuan;

  /// `Outlet | Lokasi stok`.
  final String lokasi;
  final String jumlah;
  final String nilai;

  /// Terisi hanya pada daftar stok kritis.
  final String? minimum;

  static SaldoStokPemilik DariJson(Map<String, Object?> json) {
    final outlet = UraiJson.AmbilTeks(json['NamaOutlet']);
    final gudang = UraiJson.AmbilTeks(json['NamaGudang']);
    return SaldoStokPemilik(
      uuidProduk: UraiJson.AmbilTeks(json['UuidProduk']),
      uuidGudang: UraiJson.AmbilTeks(json['UuidGudang']),
      nama: UraiJson.AmbilTeks(json['NamaProduk']),
      sku: UraiJson.AmbilTeksAtauNull(json['Sku']),
      satuan: UraiJson.AmbilTeks(json['SimbolSatuan']),
      lokasi: outlet.isEmpty ? gudang : '$outlet | $gudang',
      jumlah: UraiJson.AmbilDesimal(json['JumlahTersedia'] ?? json['Saldo']),
      nilai: UraiJson.AmbilDesimal(json['NilaiPersediaan']),
      minimum: UraiJson.AmbilDesimalAtauNull(json['StokMinimum']),
    );
  }
}

/// OWN-06: ringkasan nilai persediaan, stok kritis teratas, dan halaman pertama saldo (`GET stok`).
class StokPemilik {
  const StokPemilik({
    required this.nilaiPersediaan,
    required this.jumlahProduk,
    required this.jumlahKritis,
    required this.jumlahMinus,
    required this.kritis,
    required this.saldo,
    required this.totalSaldo,
  });

  final String nilaiPersediaan;
  final int jumlahProduk;
  final int jumlahKritis;
  final int jumlahMinus;
  final List<SaldoStokPemilik> kritis;
  final List<SaldoStokPemilik> saldo;
  final int totalSaldo;

  static StokPemilik DariJson(Map<String, Object?> json) {
    final ringkasan = UraiJson.AmbilPeta(json['Ringkasan']);
    final saldo = UraiJson.AmbilPeta(json['Saldo']);
    return StokPemilik(
      nilaiPersediaan: UraiJson.AmbilDesimal(ringkasan['NilaiPersediaan']),
      jumlahProduk: UraiJson.AmbilBulat(ringkasan['JumlahProduk']),
      jumlahKritis: UraiJson.AmbilBulat(ringkasan['JumlahKritis']),
      jumlahMinus: UraiJson.AmbilBulat(ringkasan['JumlahMinus']),
      kritis: [for (final k in UraiJson.AmbilDaftarPeta(json['Kritis'])) SaldoStokPemilik.DariJson(k)],
      saldo: [for (final b in UraiJson.AmbilDaftarPeta(saldo['Data'])) SaldoStokPemilik.DariJson(b)],
      totalSaldo: UraiJson.AmbilBulat(UraiJson.AmbilPeta(saldo['Meta'])['Total']),
    );
  }
}

/// OWN-06: satu mutasi di kartu stok.
class MutasiStokPemilik {
  const MutasiStokPemilik({
    required this.tanggal,
    required this.jenis,
    required this.referensi,
    required this.masuk,
    required this.keluar,
    required this.saldo,
  });

  final String tanggal;
  final String jenis;
  final String? referensi;
  final String? masuk;
  final String? keluar;
  final String saldo;

  static MutasiStokPemilik DariJson(Map<String, Object?> json) => MutasiStokPemilik(
    tanggal: UraiJson.AmbilTeks(json['TanggalBisnis']),
    jenis: UraiJson.AmbilTeks(json['LabelJenisMutasi']),
    referensi: UraiJson.AmbilTeksAtauNull(json['NomorReferensi']),
    masuk: UraiJson.AmbilDesimalAtauNull(json['Masuk']),
    keluar: UraiJson.AmbilDesimalAtauNull(json['Keluar']),
    saldo: UraiJson.AmbilDesimal(json['SaldoSetelah']),
  );
}

/// OWN-06: riwayat kartu stok satu produk di satu lokasi (30 hari terakhir, 50 mutasi pertama).
class KartuStokPemilik {
  const KartuStokPemilik({
    required this.namaProduk,
    required this.satuan,
    required this.lokasi,
    required this.saldoAwal,
    required this.saldoAkhir,
    required this.mutasi,
  });

  final String namaProduk;
  final String satuan;
  final String lokasi;
  final String saldoAwal;
  final String saldoAkhir;
  final List<MutasiStokPemilik> mutasi;

  static KartuStokPemilik DariJson(Map<String, Object?> json) {
    final produk = UraiJson.AmbilPeta(json['Produk']);
    final gudang = UraiJson.AmbilPeta(json['Gudang']);
    final outlet = UraiJson.AmbilTeks(gudang['NamaOutlet']);
    final namaGudang = UraiJson.AmbilTeks(gudang['Nama']);
    return KartuStokPemilik(
      namaProduk: UraiJson.AmbilTeks(produk['Nama']),
      satuan: UraiJson.AmbilTeks(produk['SimbolSatuan']),
      lokasi: outlet.isEmpty ? namaGudang : '$outlet | $namaGudang',
      saldoAwal: UraiJson.AmbilDesimal(UraiJson.AmbilPeta(json['SaldoAwal'])['Jumlah']),
      saldoAkhir: UraiJson.AmbilDesimal(UraiJson.AmbilPeta(json['SaldoAkhir'])['Jumlah']),
      mutasi: [
        for (final m in UraiJson.AmbilDaftarPeta(UraiJson.AmbilPeta(json['Mutasi'])['Data']))
          MutasiStokPemilik.DariJson(m),
      ],
    );
  }
}

/// OWN-04: dokumen (PO atau penyesuaian stok) yang menunggu persetujuan Owner. Sejak D-366 juga shift kosong yang
/// diambil karyawan dan tukar shift yang sudah disetujui rekan (tanpa nilai uang).
class DokumenMenunggu {
  const DokumenMenunggu({
    required this.jenis,
    required this.uuid,
    required this.nomor,
    required this.judul,
    required this.rincian,
    required this.nilai,
    required this.diajukanOleh,
    required this.diajukanPada,
    required this.bisaDisetujui,
  });

  /// `PesananPembelian`, `PenyesuaianStok`, `ShiftKosong`, atau `TukarShift`.
  final String jenis;
  final String uuid;
  final String? nomor;
  final String judul;
  final List<String> rincian;

  /// Null untuk dokumen jadwal (tidak bernilai uang).
  final String? nilai;

  bool get jadwal => jenis == 'ShiftKosong' || jenis == 'TukarShift';
  final String? diajukanOleh;
  final DateTime? diajukanPada;

  /// False bila pengguna sendiri pembuat/pengaju dokumen (pemisahan tugas); tombol setujui dimatikan.
  final bool bisaDisetujui;

  static DokumenMenunggu DariPesanan(Map<String, Object?> json) => DokumenMenunggu(
    jenis: 'PesananPembelian',
    uuid: UraiJson.AmbilTeks(json['Uuid']),
    nomor: UraiJson.AmbilTeksAtauNull(json['Nomor']),
    judul: 'PO ${UraiJson.AmbilTeks(json['NamaPemasok'])}',
    rincian: ['${UraiJson.AmbilBulat(json['JumlahBaris'])} barang', ?UraiJson.AmbilTeksAtauNull(json['Catatan'])],
    nilai: UraiJson.AmbilDesimal(json['Total']),
    diajukanOleh: UraiJson.AmbilTeksAtauNull(json['DiajukanOleh']),
    diajukanPada: DateTime.tryParse(UraiJson.AmbilTeks(json['DiajukanPada']))?.toLocal(),
    bisaDisetujui: UraiJson.AmbilBenar(json['BisaDisetujui']),
  );

  static DokumenMenunggu DariPenyesuaian(Map<String, Object?> json) {
    final outlet = UraiJson.AmbilTeks(json['NamaOutlet']);
    final gudang = UraiJson.AmbilTeks(json['NamaGudang']);
    return DokumenMenunggu(
      jenis: 'PenyesuaianStok',
      uuid: UraiJson.AmbilTeks(json['Uuid']),
      nomor: UraiJson.AmbilTeksAtauNull(json['Nomor']),
      judul: 'Penyesuaian stok | ${UraiJson.AmbilTeks(json['Alasan'])}',
      rincian: [
        outlet.isEmpty ? gudang : '$outlet | $gudang',
        '${UraiJson.AmbilBulat(json['JumlahBaris'])} barang',
        ?UraiJson.AmbilTeksAtauNull(json['Keterangan']),
      ],
      nilai: UraiJson.AmbilDesimal(json['NilaiPerkiraan']),
      diajukanOleh: UraiJson.AmbilTeksAtauNull(json['DiajukanOleh']),
      diajukanPada: DateTime.tryParse(UraiJson.AmbilTeks(json['DiajukanPada']))?.toLocal(),
      bisaDisetujui: UraiJson.AmbilBenar(json['BisaDisetujui']),
    );
  }

  static String _Jam(Map<String, Object?> json) =>
      '${_TanggalPendek(UraiJson.AmbilTeks(json['Tanggal']))} | ${UraiJson.AmbilTeks(json['JamMulai'])}–${UraiJson.AmbilTeks(json['JamSelesai'])}';

  static DokumenMenunggu DariShiftKosong(Map<String, Object?> json) => DokumenMenunggu(
    jenis: 'ShiftKosong',
    uuid: UraiJson.AmbilTeks(json['Uuid']),
    nomor: null,
    judul: 'Shift kosong diambil ${UraiJson.AmbilTeks(json['NamaKaryawan'])}',
    rincian: [
      _Jam(json),
      ?UraiJson.AmbilTeksAtauNull(json['NamaOutlet']),
      ?UraiJson.AmbilTeksAtauNull(json['Catatan']),
    ],
    nilai: null,
    diajukanOleh: UraiJson.AmbilTeksAtauNull(json['NamaKaryawan']),
    diajukanPada: DateTime.tryParse(UraiJson.AmbilTeks(json['DiajukanPada']))?.toLocal(),
    bisaDisetujui: true,
  );

  static DokumenMenunggu DariTukarShift(Map<String, Object?> json) {
    final tukarDengan = UraiJson.AmbilTeksAtauNull(json['TukarDengan']);
    final alasan = UraiJson.AmbilTeks(json['Alasan']);
    return DokumenMenunggu(
      jenis: 'TukarShift',
      uuid: UraiJson.AmbilTeks(json['Uuid']),
      nomor: null,
      judul: 'Tukar shift ${UraiJson.AmbilTeks(json['Pemohon'])} → ${UraiJson.AmbilTeks(json['Rekan'])}',
      rincian: [
        _Jam(json),
        ?UraiJson.AmbilTeksAtauNull(json['NamaOutlet']),
        if (tukarDengan != null) 'Ditukar dengan shift $tukarDengan',
        if (alasan.isNotEmpty) 'Alasan: $alasan',
      ],
      nilai: null,
      diajukanOleh: UraiJson.AmbilTeksAtauNull(json['Pemohon']),
      diajukanPada: DateTime.tryParse(UraiJson.AmbilTeks(json['DiajukanPada']))?.toLocal(),
      bisaDisetujui: true,
    );
  }
}

/// `2026-09-26` → `Sab, 26/09` (tanpa paket intl; nama hari Indonesia).
String _TanggalPendek(String tanggal) {
  final t = DateTime.tryParse(tanggal);
  if (t == null) return tanggal;
  const hari = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
  return '${hari[t.weekday - 1]}, ${t.day.toString().padLeft(2, '0')}/${t.month.toString().padLeft(2, '0')}';
}

class ShiftPemilik {
  const ShiftPemilik({
    required this.uuid,
    required this.outlet,
    required this.kasir,
    required this.dibukaPada,
    required this.ditutupPada,
    required this.status,
    required this.selisih,
  });

  final String uuid;
  final String outlet;
  final String kasir;
  final DateTime? dibukaPada;
  final DateTime? ditutupPada;
  final String status;

  /// Null selama shift belum ditutup.
  final String? selisih;

  static ShiftPemilik DariJson(Map<String, Object?> json) => ShiftPemilik(
    uuid: UraiJson.AmbilTeks(json['Uuid']),
    outlet: UraiJson.AmbilTeks(json['Outlet']),
    kasir: UraiJson.AmbilTeks(json['Kasir']),
    dibukaPada: DateTime.tryParse(UraiJson.AmbilTeks(json['DibukaPada']))?.toLocal(),
    ditutupPada: DateTime.tryParse(UraiJson.AmbilTeks(json['DitutupPada']))?.toLocal(),
    status: UraiJson.AmbilTeks(json['Status']),
    selisih: UraiJson.AmbilDesimalAtauNull(json['Selisih']),
  );
}

class PerangkatPemilik {
  const PerangkatPemilik({
    required this.uuid,
    required this.kode,
    required this.nama,
    required this.jenis,
    required this.outlet,
    required this.status,
    required this.terakhirAktifPada,
    required this.outboxTertunda,
    required this.versiAplikasi,
  });

  final String uuid;
  final String kode;
  final String nama;
  final String jenis;
  final String outlet;
  final String status;
  final DateTime? terakhirAktifPada;
  final int outboxTertunda;
  final String? versiAplikasi;

  static PerangkatPemilik DariJson(Map<String, Object?> json) => PerangkatPemilik(
    uuid: UraiJson.AmbilTeks(json['Uuid']),
    kode: UraiJson.AmbilTeks(json['Kode']),
    nama: UraiJson.AmbilTeks(json['Nama']),
    jenis: UraiJson.AmbilTeks(json['Jenis']),
    outlet: UraiJson.AmbilTeks(json['Outlet']),
    status: UraiJson.AmbilTeks(json['Status']),
    terakhirAktifPada: DateTime.tryParse(UraiJson.AmbilTeks(json['TerakhirAktifPada']))?.toLocal(),
    outboxTertunda: UraiJson.AmbilBulat(json['JumlahOutboxTertunda']),
    versiAplikasi: UraiJson.AmbilTeksAtauNull(json['VersiAplikasi']),
  );
}

/// D-391: pengumuman pemilik yang sedang aktif di layar kasir semua outlet.
class PengumumanKasirPemilik {
  const PengumumanKasirPemilik({
    required this.uuid,
    required this.judul,
    required this.isi,
    required this.tampilSampai,
  });

  final String uuid;
  final String judul;
  final String isi;
  final DateTime? tampilSampai;

  static PengumumanKasirPemilik DariJson(Map<String, Object?> json) => PengumumanKasirPemilik(
    uuid: UraiJson.AmbilTeks(json['Uuid']),
    judul: UraiJson.AmbilTeks(json['Judul']),
    isi: UraiJson.AmbilTeks(json['Isi']),
    tampilSampai: DateTime.tryParse(UraiJson.AmbilTeks(json['TampilSampai']))?.toLocal(),
  );
}

/// OWN-10: pantau karyawan — kehadiran hari ini, komisi & progres target bulan berjalan.
class PantauKaryawanPemilik {
  const PantauKaryawanPemilik({
    required this.tanggal,
    required this.periode,
    required this.hadir,
    required this.sedangBekerja,
    required this.terlambat,
    required this.belumMasuk,
    required this.kehadiran,
    required this.daftarBelumMasuk,
    required this.komisi,
    required this.target,
    this.jadwalHariIni = const [],
    this.kurangStaf = const [],
    this.shiftDitolak = const [],
  });

  final String tanggal;
  final String periode;
  final int hadir;
  final int sedangBekerja;
  final int terlambat;
  final int belumMasuk;
  final List<KehadiranKaryawan> kehadiran;
  final List<({String nama, String? outlet, String jadwal})> daftarBelumMasuk;
  final List<({String nama, String komisi})> komisi;
  final List<TargetKaryawanPemilik> target;

  /// D-366: siapa terjadwal hari ini (jadwal terbit), [cuti] = sedang cuti/izin, [tidakBisa] = menjawab "Tidak bisa".
  final List<({String nama, String? outlet, String jadwal, bool cuti, bool tidakBisa})> jadwalHariIni;

  /// D-366: rentang jam hari ini yang stafnya di bawah kebutuhan.
  final List<({String? outlet, String jam, int minimal, int terjadwal, int kurang})> kurangStaf;

  /// D-366: shift terbit 7 hari ke depan yang dijawab "Tidak bisa" oleh karyawan.
  final List<({String tanggal, String nama, String? outlet, String jadwal, String? alasan})> shiftDitolak;

  static PantauKaryawanPemilik DariJson(Map<String, Object?> json) {
    final ringkasan = UraiJson.AmbilPeta(json['Ringkasan']);
    return PantauKaryawanPemilik(
      tanggal: UraiJson.AmbilTeks(json['Tanggal']),
      periode: UraiJson.AmbilTeks(json['Periode']),
      hadir: UraiJson.AmbilBulat(ringkasan['Hadir']),
      sedangBekerja: UraiJson.AmbilBulat(ringkasan['SedangBekerja']),
      terlambat: UraiJson.AmbilBulat(ringkasan['Terlambat']),
      belumMasuk: UraiJson.AmbilBulat(ringkasan['BelumMasuk']),
      kehadiran: [for (final k in UraiJson.AmbilDaftarPeta(json['Kehadiran'])) KehadiranKaryawan.DariJson(k)],
      daftarBelumMasuk: [
        for (final b in UraiJson.AmbilDaftarPeta(json['BelumMasuk']))
          (
            nama: UraiJson.AmbilTeks(b['NamaKaryawan']),
            outlet: UraiJson.AmbilTeksAtauNull(b['NamaOutlet']),
            jadwal: UraiJson.AmbilTeks(b['Jadwal']),
          ),
      ],
      komisi: [
        for (final k in UraiJson.AmbilDaftarPeta(json['Komisi']))
          (nama: UraiJson.AmbilTeks(k['NamaKaryawan']), komisi: UraiJson.AmbilDesimal(k['Komisi'])),
      ],
      target: [for (final t in UraiJson.AmbilDaftarPeta(json['Target'])) TargetKaryawanPemilik.DariJson(t)],
      jadwalHariIni: [
        for (final j in UraiJson.AmbilDaftarPeta(json['JadwalHariIni']))
          (
            nama: UraiJson.AmbilTeks(j['NamaKaryawan']),
            outlet: UraiJson.AmbilTeksAtauNull(j['NamaOutlet']),
            jadwal: UraiJson.AmbilTeks(j['Jadwal']),
            cuti: UraiJson.AmbilBenar(j['Cuti']),
            tidakBisa: UraiJson.AmbilBenar(j['TidakBisa']),
          ),
      ],
      kurangStaf: [
        for (final k in UraiJson.AmbilDaftarPeta(json['KurangStaf']))
          (
            outlet: UraiJson.AmbilTeksAtauNull(k['NamaOutlet']),
            jam: '${UraiJson.AmbilTeks(k['JamMulai'])}–${UraiJson.AmbilTeks(k['JamSelesai'])}',
            minimal: UraiJson.AmbilBulat(k['Minimal']),
            terjadwal: UraiJson.AmbilBulat(k['Terjadwal']),
            kurang: UraiJson.AmbilBulat(k['Kurang']),
          ),
      ],
      shiftDitolak: [
        for (final d in UraiJson.AmbilDaftarPeta(json['ShiftDitolak']))
          (
            tanggal: UraiJson.AmbilTeks(d['Tanggal']),
            nama: UraiJson.AmbilTeks(d['NamaKaryawan']),
            outlet: UraiJson.AmbilTeksAtauNull(d['NamaOutlet']),
            jadwal: UraiJson.AmbilTeks(d['Jadwal']),
            alasan: UraiJson.AmbilTeksAtauNull(d['Alasan']),
          ),
      ],
    );
  }
}

class KehadiranKaryawan {
  const KehadiranKaryawan({
    required this.nama,
    required this.outlet,
    required this.jadwal,
    required this.jamMasuk,
    required this.jamKeluar,
    required this.terlambatMenit,
    required this.sumber,
  });

  final String nama;
  final String? outlet;
  final String? jadwal;
  final String jamMasuk;
  final String? jamKeluar;
  final int terlambatMenit;

  /// `Pos` (aplikasi kasir), `Web` (HP pribadi), atau `Manual` (dicatat pengelola).
  final String sumber;

  static KehadiranKaryawan DariJson(Map<String, Object?> json) => KehadiranKaryawan(
    nama: UraiJson.AmbilTeks(json['NamaKaryawan']),
    outlet: UraiJson.AmbilTeksAtauNull(json['NamaOutlet']),
    jadwal: UraiJson.AmbilTeksAtauNull(json['Jadwal']),
    jamMasuk: UraiJson.AmbilTeks(json['JamMasuk']),
    jamKeluar: UraiJson.AmbilTeksAtauNull(json['JamKeluar']),
    terlambatMenit: UraiJson.AmbilBulat(json['TerlambatMenit']),
    sumber: UraiJson.AmbilTeks(json['Sumber'], 'Pos'),
  );
}

class TargetKaryawanPemilik {
  const TargetKaryawanPemilik({
    required this.cakupan,
    required this.sasaran,
    required this.nilai,
    required this.realisasi,
    required this.persen,
    required this.proyeksi,
  });

  final String cakupan;
  final String sasaran;
  final String nilai;
  final String realisasi;
  final String persen;
  final String? proyeksi;

  static TargetKaryawanPemilik DariJson(Map<String, Object?> json) => TargetKaryawanPemilik(
    cakupan: UraiJson.AmbilTeks(json['LabelCakupan']),
    sasaran: UraiJson.AmbilTeks(json['NamaSasaran']),
    nilai: UraiJson.AmbilDesimal(json['Nilai']),
    realisasi: UraiJson.AmbilDesimal(json['Realisasi']),
    persen: UraiJson.AmbilDesimal(json['Persen']),
    proyeksi: UraiJson.AmbilDesimalAtauNull(json['Proyeksi']),
  );
}

/// OWN-11: insight minggu lalu (Senin–Minggu) dibanding minggu sebelumnya; sama dengan pesan WhatsApp mingguan.
class InsightMingguanPemilik {
  const InsightMingguanPemilik({
    required this.dari,
    required this.sampai,
    required this.bersih,
    required this.bersihSebelumnya,
    required this.persenPerubahan,
    required this.jumlahTransaksi,
    required this.rataTransaksi,
    required this.hariTeramai,
    required this.terlaris,
    required this.naik,
    required this.turun,
    required this.restock,
    required this.lebaran,
  });

  final String dari;
  final String sampai;
  final String bersih;
  final String bersihSebelumnya;
  final String? persenPerubahan;
  final int jumlahTransaksi;
  final String rataTransaksi;
  final ({String tanggal, String bersih})? hariTeramai;
  final List<({String nama, String qty, String bersih})> terlaris;
  final List<({String nama, String selisih})> naik;
  final List<({String nama, String selisih})> turun;
  final List<({String nama, String gudang, int hariHabis, String saranBeli, String satuan})> restock;
  final ({String tanggal, int sisaHari})? lebaran;

  static InsightMingguanPemilik DariJson(Map<String, Object?> json) {
    final teramai = UraiJson.AmbilPetaAtauNull(json['HariTeramai']);
    final lebaran = UraiJson.AmbilPetaAtauNull(json['Lebaran']);
    List<({String nama, String selisih})> Perubahan(Object? nilai) => [
      for (final p in UraiJson.AmbilDaftarPeta(nilai))
        (nama: UraiJson.AmbilTeks(p['NamaProduk']), selisih: UraiJson.AmbilDesimal(p['Selisih'])),
    ];
    return InsightMingguanPemilik(
      dari: UraiJson.AmbilTeks(json['Dari']),
      sampai: UraiJson.AmbilTeks(json['Sampai']),
      bersih: UraiJson.AmbilDesimal(json['Bersih']),
      bersihSebelumnya: UraiJson.AmbilDesimal(json['BersihSebelumnya']),
      persenPerubahan: UraiJson.AmbilDesimalAtauNull(json['PersenPerubahan']),
      jumlahTransaksi: UraiJson.AmbilBulat(json['JumlahTransaksi']),
      rataTransaksi: UraiJson.AmbilDesimal(json['RataTransaksi']),
      hariTeramai: teramai == null
          ? null
          : (tanggal: UraiJson.AmbilTeks(teramai['Tanggal']), bersih: UraiJson.AmbilDesimal(teramai['Bersih'])),
      terlaris: [
        for (final p in UraiJson.AmbilDaftarPeta(json['Terlaris']))
          (
            nama: UraiJson.AmbilTeks(p['NamaProduk']),
            qty: UraiJson.AmbilDesimal(p['Qty']),
            bersih: UraiJson.AmbilDesimal(p['Bersih']),
          ),
      ],
      naik: Perubahan(json['Naik']),
      turun: Perubahan(json['Turun']),
      restock: [
        for (final r in UraiJson.AmbilDaftarPeta(json['Restock']))
          (
            nama: UraiJson.AmbilTeks(r['NamaProduk']),
            gudang: UraiJson.AmbilTeks(r['NamaGudang']),
            hariHabis: UraiJson.AmbilBulat(r['HariHabis']),
            saranBeli: UraiJson.AmbilDesimal(r['SaranBeli']),
            satuan: UraiJson.AmbilTeks(r['SimbolSatuan']),
          ),
      ],
      lebaran: lebaran == null
          ? null
          : (tanggal: UraiJson.AmbilTeks(lebaran['Tanggal']), sisaHari: UraiJson.AmbilBulat(lebaran['SisaHari'])),
    );
  }
}

class NotifikasiPemilik {
  const NotifikasiPemilik({
    required this.uuid,
    required this.jenis,
    required this.judul,
    required this.isi,
    required this.data,
    required this.dibuatPada,
    this.dibacaPada,
  });

  final String uuid;
  final String jenis;
  final String judul;
  final String isi;
  final Map<String, String> data;
  final DateTime? dibacaPada;
  final DateTime? dibuatPada;

  bool get belumDibaca => dibacaPada == null;

  static NotifikasiPemilik DariJson(Map<String, Object?> json) {
    final mentah = UraiJson.AmbilPeta(json['Data']);
    return NotifikasiPemilik(
      uuid: UraiJson.AmbilTeks(json['Uuid']),
      jenis: UraiJson.AmbilTeks(json['Jenis']),
      judul: UraiJson.AmbilTeks(json['Judul']),
      isi: UraiJson.AmbilTeks(json['Isi']),
      data: {for (final MapEntry(:key, :value) in mentah.entries) key: '$value'},
      dibacaPada: DateTime.tryParse(UraiJson.AmbilTeks(json['DibacaPada']))?.toLocal(),
      dibuatPada: DateTime.tryParse(UraiJson.AmbilTeks(json['DibuatPada']))?.toLocal(),
    );
  }
}

class DaftarNotifikasiPemilik {
  const DaftarNotifikasiPemilik({required this.notifikasi, required this.belumDibaca});

  final List<NotifikasiPemilik> notifikasi;
  final int belumDibaca;

  static DaftarNotifikasiPemilik DariJson(Map<String, Object?> json) => DaftarNotifikasiPemilik(
    notifikasi: [for (final n in UraiJson.AmbilDaftarPeta(json['Notifikasi'])) NotifikasiPemilik.DariJson(n)],
    belumDibaca: UraiJson.AmbilBulat(json['BelumDibaca']),
  );
}

/// Klien `/api/pemilik/v1` (PRD §16, OWN-01..08) dengan user token Sanctum + header `X-Tenant` (tenant aktif).
/// Galat seragam `GalatApi`/`GalatJaringan` dari `klien_api`. 401 berbadan `Galat` = token kedaluwarsa/dicabut → masuk
/// ulang; 401 tanpa badan itu datang dari perantara (`GalatServer`) dan bukan tanda sesi berakhir.
class KlienPemilik {
  KlienPemilik({
    required this.alamatDasar,
    required this.versiAplikasi,
    required this.ambilToken,
    required this.ambilTenant,
    this.platform,
    http.Client? klien,
    this.batasWaktu = const Duration(seconds: 20),
    DateTime Function()? ambilWaktu,
  }) : _klien = klien ?? http.Client(),
       _ambilWaktu = ambilWaktu ?? DateTime.now;

  /// Jeda berturut-turut setelah server menolak dari lapisan jaringan, sama dengan `KlienPos` (D-389, D-415).
  static const List<Duration> _jedaTahan = [
    Duration(seconds: 15),
    Duration(seconds: 30),
    Duration(minutes: 1),
    Duration(minutes: 2),
  ];
  static const Duration _jedaTahanMaksimal = Duration(minutes: 10);
  final DateTime Function() _ambilWaktu;
  DateTime? _tahanSampai;
  int _urutanTahan = 0;

  final Uri alamatDasar;
  final String versiAplikasi;

  /// `Android` atau `Ios` (header `X-Platform-Aplikasi`): menentukan rilis yang dibandingkan di `konfigurasi-aplikasi`.
  /// Null = tidak dikirim (server menganggap Android).
  final String? platform;
  final FutureOr<String?> Function() ambilToken;
  final FutureOr<String?> Function() ambilTenant;
  final Duration batasWaktu;
  final http.Client _klien;

  Future<HasilMasukPemilik> Masuk({
    required String email,
    required String kataSandi,
    required String namaPerangkat,
  }) async => HasilMasukPemilik.DariJson(
    await _Kirim('POST', 'masuk', {
      'Email': email.trim(),
      'KataSandi': kataSandi,
      'NamaPerangkat': namaPerangkat,
    }, pakaiToken: false),
  );

  Future<HasilMasukPemilik> MasukDuaFaktor({
    required String tokenTantangan,
    required String kode,
    required String namaPerangkat,
  }) async => HasilMasukPemilik.DariJson(
    await _Kirim('POST', 'masuk/dua-faktor', {
      'TokenTantangan': tokenTantangan,
      'Kode': kode.replaceAll(' ', ''),
      'NamaPerangkat': namaPerangkat,
    }, pakaiToken: false),
  );

  /// Lupa kata sandi: server mengirim tautan atur ulang ke email dan selalu menjawab sama, terdaftar atau tidak.
  /// Mengembalikan pesan jawaban server untuk ditampilkan apa adanya.
  Future<String> LupaKataSandi(String email) async {
    final json = await _Kirim('POST', 'lupa-kata-sandi', {'Email': email.trim()}, pakaiToken: false);
    final pesan = UraiJson.AmbilTeks(json['Pesan']);

    return pesan.isEmpty ? 'Jika email tersebut terdaftar, tautan atur ulang sudah dikirim.' : pesan;
  }

  /// D-57: Client ID web Google untuk `serverClientId`; `null` bila toko belum mengaktifkan Masuk dengan Google.
  Future<String?> AmbilClientIdGoogle() async {
    final json = await _Kirim('GET', 'masuk/google/konfigurasi', null, pakaiToken: false);
    return json['Aktif'] == true ? UraiJson.AmbilTeks(json['ClientId']) : null;
  }

  /// D-57: masuk dengan token ID Google; menggantikan 2FA (jawaban tidak pernah berupa tantangan).
  Future<HasilMasukPemilik> MasukGoogle({required String idToken, required String namaPerangkat}) async =>
      HasilMasukPemilik.DariJson(
        await _Kirim('POST', 'masuk/google', {'IdToken': idToken, 'NamaPerangkat': namaPerangkat}, pakaiToken: false),
      );

  /// Mencabut [token] (token sesi yang baru dihapus dari perangkat) beserta pendaftaran push miliknya di server.
  Future<void> Keluar(String token) =>
      _Kirim('POST', 'keluar', null, pakaiToken: false, headerTambahan: {'Authorization': 'Bearer $token'});

  Future<HasilMasukPemilik> AmbilProfil() async => HasilMasukPemilik.DariJson(await _Kirim('GET', 'profil', null));

  Future<DasborPemilik> AmbilDasbor({required String tanggal, String? outlet}) async =>
      DasborPemilik.DariJson(await _Kirim('GET', _Jalur('dasbor', {'tanggal': tanggal, 'outlet': ?outlet}), null));

  Future<LaporanPenjualanPemilik> AmbilLaporanPenjualan({
    required String dari,
    required String sampai,
    required String kelompok,
    String? outlet,
  }) async => LaporanPenjualanPemilik.DariJson(
    await _Kirim(
      'GET',
      _Jalur('laporan/penjualan', {'dari': dari, 'sampai': sampai, 'kelompok': kelompok, 'outlet': ?outlet}),
      null,
    ),
  );

  /// OWN-05: laba rugi periode [dari]–[sampai] (izin `laporan.keuangan.lihat`, paket Laporan lengkap).
  Future<LabaRugiPemilik> AmbilLabaRugi({required String dari, required String sampai, String? outlet}) async =>
      LabaRugiPemilik.DariJson(
        await _Kirim('GET', _Jalur('laporan/laba-rugi', {'dari': dari, 'sampai': sampai, 'outlet': ?outlet}), null),
      );

  /// D-255: uang masuk dan keluar kas & bank periode [dari]–[sampai] (izin `laporan.keuangan.lihat`, paket Laporan lengkap).
  Future<UangKasPemilik> AmbilUangKas({required String dari, required String sampai, String? outlet}) async =>
      UangKasPemilik.DariJson(
        await _Kirim(
          'GET',
          _Jalur('laporan/pemasukan-pengeluaran', {'dari': dari, 'sampai': sampai, 'outlet': ?outlet}),
          null,
        ),
      );

  /// OWN-09: skor risiko kasir periode [dari]–[sampai] (maks. 31 hari; izin laporan penjualan, paket Anti-fraud).
  Future<List<RisikoKasirPemilik>> AmbilAntiFraud({
    required String dari,
    required String sampai,
    String? outlet,
  }) async {
    final json = await _Kirim(
      'GET',
      _Jalur('laporan/anti-fraud', {'dari': dari, 'sampai': sampai, 'outlet': ?outlet}),
      null,
    );
    return [for (final k in UraiJson.AmbilDaftarPeta(json['Kasir'])) RisikoKasirPemilik.DariJson(k)];
  }

  /// OWN-06: nilai persediaan, stok kritis, dan saldo per produk (izin `persediaan.lihat`); [cari] = nama/SKU/barcode.
  Future<StokPemilik> AmbilStok({String? outlet, String cari = ''}) async => StokPemilik.DariJson(
    await _Kirim('GET', _Jalur('stok', {'outlet': ?outlet, if (cari.trim().isNotEmpty) 'cari': cari.trim()}), null),
  );

  /// OWN-06: kartu stok [uuidProduk] di [uuidGudang] (bawaan 30 hari terakhir menurut tanggal bisnis outlet).
  Future<KartuStokPemilik> AmbilKartuStok({required String uuidProduk, required String uuidGudang}) async =>
      KartuStokPemilik.DariJson(
        await _Kirim('GET', _Jalur('stok/kartu', {'produk': uuidProduk, 'gudang': uuidGudang}), null),
      );

  Future<List<ShiftPemilik>> AmbilShift({required String tanggal, String? outlet}) async {
    final json = await _Kirim('GET', _Jalur('shift', {'tanggal': tanggal, 'outlet': ?outlet}), null);
    return [for (final s in UraiJson.AmbilDaftarPeta(json['Shift'])) ShiftPemilik.DariJson(s)];
  }

  Future<List<PerangkatPemilik>> AmbilPerangkat() async {
    final json = await _Kirim('GET', 'perangkat', null);
    return [for (final p in UraiJson.AmbilDaftarPeta(json['Perangkat'])) PerangkatPemilik.DariJson(p)];
  }

  /// OWN-08: cabut perangkat POS (izin `perangkat.kelola`); perangkat langsung ditolak server. Idempoten.
  Future<PerangkatPemilik> CabutPerangkat(String uuid) async => PerangkatPemilik.DariJson(
    UraiJson.AmbilPeta((await _Kirim('POST', 'perangkat/${Uri.encodeComponent(uuid)}/cabut', null))['Perangkat']),
  );

  /// D-391: pengumuman pemilik ke layar kasir semua outlet (izin `outlet.kelola`). Kasir menerimanya saat konfigurasi
  /// aplikasinya dibaca ulang (sekitar 15 menit, atau saat "Perbarui data kasir").
  Future<List<PengumumanKasirPemilik>> AmbilPengumumanKasir() async {
    final json = await _Kirim('GET', 'pengumuman-kasir', null);
    return [for (final p in UraiJson.AmbilDaftarPeta(json['Pengumuman'])) PengumumanKasirPemilik.DariJson(p)];
  }

  Future<PengumumanKasirPemilik> KirimPengumumanKasir({
    required String judul,
    required String isi,
    required int lamaHari,
  }) async => PengumumanKasirPemilik.DariJson(
    UraiJson.AmbilPeta(
      (await _Kirim('POST', 'pengumuman-kasir', {'Judul': judul, 'Isi': isi, 'LamaHari': lamaHari}))['Pengumuman'],
    ),
  );

  Future<void> CabutPengumumanKasir(String uuid) async {
    await _Kirim('DELETE', 'pengumuman-kasir/${Uri.encodeComponent(uuid)}', null);
  }

  /// OWN-07: cari produk untuk aksi cepat (harga dasar dan, bila [outlet] diberikan, status habis di outlet itu).
  Future<List<ProdukAksiCepat>> CariProdukAksiCepat({String cari = '', String? outlet}) async {
    final kueri = {'cari': ?(cari.trim().isEmpty ? null : cari.trim()), 'outlet': ?outlet};
    final json = await _Kirim('GET', _Jalur('aksi-cepat/produk', kueri), null);
    return [for (final p in UraiJson.AmbilDaftarPeta(json['Produk'])) ProdukAksiCepat.DariJson(p)];
  }

  /// OWN-07: tetapkan harga dasar satu produk (izin `produk.harga.ubah`). [harga] berupa angka Rupiah, misal `20000`.
  Future<HasilUbahHarga> UbahHargaProduk(String uuidProduk, String harga) async => HasilUbahHarga.DariJson(
    await _Kirim('PUT', 'aksi-cepat/produk/${Uri.encodeComponent(uuidProduk)}/harga', {'Harga': harga}),
  );

  /// OWN-07: tandai produk habis ("86") atau tersedia lagi di satu outlet (izin `produk.kelola`). Mengembalikan keadaan akhir.
  Future<bool> TandaiProdukHabis({required String uuidProduk, required String outlet, required bool habis}) async =>
      UraiJson.AmbilBenar(
        (await _Kirim('PUT', 'aksi-cepat/produk/${Uri.encodeComponent(uuidProduk)}/habis', {
          'Outlet': outlet,
          'Habis': habis,
        }))['Habis'],
      );

  Future<List<PromoAksiCepat>> AmbilPromoAksiCepat({String cari = ''}) async {
    final json = await _Kirim(
      'GET',
      _Jalur('aksi-cepat/promo', {'cari': ?(cari.trim().isEmpty ? null : cari.trim())}),
      null,
    );
    return [for (final p in UraiJson.AmbilDaftarPeta(json['Promo'])) PromoAksiCepat.DariJson(p)];
  }

  /// OWN-07: nyalakan (`aktif` true) atau matikan promo (izin `pelanggan.kelola`); mengembalikan keadaan akhir.
  Future<bool> UbahStatusPromo(String uuidPromo, {required bool aktif}) async => UraiJson.AmbilBenar(
    UraiJson.AmbilPeta(
      (await _Kirim('PUT', 'aksi-cepat/promo/${Uri.encodeComponent(uuidPromo)}/status', {'Aktif': aktif}))['Promo'],
    )['Aktif'],
  );

  Future<OpsiPengeluaran> AmbilOpsiPengeluaran() async =>
      OpsiPengeluaran.DariJson(await _Kirim('GET', 'aksi-cepat/pengeluaran/opsi', null));

  /// OWN-07: catat pengeluaran dengan foto nota opsional (JPEG). [kunciIdempotensi] yang sama menghasilkan satu
  /// pengeluaran saja walau terkirim dua kali (sinyal putus, ketuk ganda).
  Future<HasilPengeluaran> CatatPengeluaran({
    required String uuidKategori,
    required String uuidAkunSumber,
    required String jumlah,
    required String kunciIdempotensi,
    String keterangan = '',
    String? outlet,
    List<int>? foto,
  }) async => HasilPengeluaran.DariJson(
    await _Kirim(
      'POST',
      'aksi-cepat/pengeluaran',
      {
        'UuidKategori': uuidKategori,
        'UuidAkunSumber': uuidAkunSumber,
        'Jumlah': jumlah,
        if (keterangan.trim().isNotEmpty) 'Keterangan': keterangan.trim(),
        'Outlet': ?outlet,
      },
      headerTambahan: {'Idempotency-Key': kunciIdempotensi},
      berkas: foto == null ? null : [http.MultipartFile.fromBytes('Foto', foto, filename: 'nota.jpg')],
    ),
  );

  /// OWN-11: insight minggu lalu; null bila belum ada penjualan dua minggu terakhir.
  Future<InsightMingguanPemilik?> AmbilInsight() async {
    final isi = UraiJson.AmbilPetaAtauNull((await _Kirim('GET', 'insight', null))['Insight']);
    return isi == null ? null : InsightMingguanPemilik.DariJson(isi);
  }

  /// OWN-10: kehadiran karyawan hari ini, komisi & target bulan berjalan (izin `karyawan.lihat`).
  Future<PantauKaryawanPemilik> AmbilPantauKaryawan() async =>
      PantauKaryawanPemilik.DariJson(await _Kirim('GET', 'karyawan', null));

  /// P-10 PGL-19 (v3.47): pengumuman platform yang berlaku untuk tenant aktif di Aplikasi Pemilik.
  Future<List<PengumumanAplikasi>> AmbilPengumuman() async {
    final json = await _Kirim('GET', 'pengumuman', null);
    return [for (final p in UraiJson.AmbilDaftarPeta(json['Pengumuman'])) PengumumanAplikasi.DariJson(p)];
  }

  /// P-10 PGL-18: versi terbaru/minimal Aplikasi Owner dan flag fitur tenant aktif (bentuk sama dengan konfigurasi POS).
  Future<KonfigurasiAplikasi> AmbilKonfigurasiAplikasi() async =>
      KonfigurasiAplikasi.DariJson(await _Kirim('GET', 'konfigurasi-aplikasi', null));

  /// P-09: tiket bantuan tenant aktif (semua tiket tenant, sama dengan back-office), terbaru dulu.
  Future<List<TiketBantuan>> DaftarTiketBantuan() async =>
      TiketBantuan.DaftarDariJson((await _Kirim('GET', 'bantuan/tiket', null))['Tiket']);

  /// P-09: buat tiket dari Aplikasi Owner. Versi & platform aplikasi ikut di header; [layarAsal] dan [logSingkat]
  /// (disaring ulang server) dilampirkan sebagai konteks.
  Future<TiketBantuan> BuatTiketBantuan({
    required String kategori,
    required String judul,
    required String isi,
    String? prioritas,
    String? layarAsal,
    List<String> logSingkat = const [],
    String? kunciIdempotensi,
  }) async => TiketBantuan.DariJson(
    UraiJson.AmbilPeta(
      (await _Kirim(
        'POST',
        'bantuan/tiket',
        {
          'Kategori': kategori,
          'Judul': judul,
          'Isi': isi,
          'Prioritas': ?prioritas,
          'LayarAsal': ?layarAsal,
          if (logSingkat.isNotEmpty) 'LogSingkat': logSingkat,
        },
        headerTambahan: {'Idempotency-Key': ?kunciIdempotensi},
      ))['Tiket'],
    ),
  );

  Future<TiketBantuan> AmbilTiketBantuan(String uuidTiket) async => TiketBantuan.DariJson(
    UraiJson.AmbilPeta((await _Kirim('GET', 'bantuan/tiket/${Uri.encodeComponent(uuidTiket)}', null))['Tiket']),
  );

  Future<TiketBantuan> BalasTiketBantuan(String uuidTiket, String isi, {String? kunciIdempotensi}) async =>
      TiketBantuan.DariJson(
        UraiJson.AmbilPeta(
          (await _Kirim(
            'POST',
            'bantuan/tiket/${Uri.encodeComponent(uuidTiket)}/balas',
            {'Isi': isi},
            headerTambahan: {'Idempotency-Key': ?kunciIdempotensi},
          ))['Tiket'],
        ),
      );

  Future<DaftarNotifikasiPemilik> AmbilNotifikasi() async =>
      DaftarNotifikasiPemilik.DariJson(await _Kirim('GET', 'notifikasi', null));

  Future<void> TandaiNotifikasiDibaca({List<String> uuid = const [], bool semua = false}) async {
    await _Kirim('PATCH', 'notifikasi', {'Uuid': uuid, 'Semua': semua});
  }

  Future<void> DaftarkanTokenNotifikasi({
    required String token,
    required String platform,
    required String namaPerangkat,
  }) async {
    await _Kirim('POST', 'token-notifikasi', {'Token': token, 'Platform': platform, 'NamaPerangkat': namaPerangkat});
  }

  /// OWN-04: PO dan penyesuaian stok yang menunggu persetujuan (jenis tanpa izin pengguna tidak ikut).
  Future<List<DokumenMenunggu>> AmbilDokumenPersetujuan() async {
    final json = await _Kirim('GET', 'persetujuan-dokumen', null);
    return [
      for (final p in UraiJson.AmbilDaftarPeta(json['PesananPembelian'])) DokumenMenunggu.DariPesanan(p),
      for (final p in UraiJson.AmbilDaftarPeta(json['PenyesuaianStok'])) DokumenMenunggu.DariPenyesuaian(p),
      // D-366: server lama tanpa kunci ini = daftar kosong.
      for (final p in UraiJson.AmbilDaftarPeta(json['ShiftKosong'])) DokumenMenunggu.DariShiftKosong(p),
      for (final p in UraiJson.AmbilDaftarPeta(json['TukarShift'])) DokumenMenunggu.DariTukarShift(p),
    ];
  }

  /// OWN-04: setujui atau tolak ([alasan] 5–255 karakter) satu dokumen. Aturan sama dengan back-office.
  Future<void> PutuskanDokumen(DokumenMenunggu dokumen, {required bool setujui, String? alasan}) async {
    final jenis = switch (dokumen.jenis) {
      'PesananPembelian' => 'pesanan-pembelian',
      'ShiftKosong' => 'shift-kosong',
      'TukarShift' => 'tukar-shift',
      _ => 'penyesuaian-stok',
    };
    await _Kirim(
      'POST',
      'persetujuan-dokumen/$jenis/${Uri.encodeComponent(dokumen.uuid)}/${setujui ? 'setujui' : 'tolak'}',
      setujui ? null : {'Alasan': alasan?.trim() ?? ''},
    );
  }

  /// OWN-03 / X4: antrean persetujuan jarak jauh yang boleh diputuskan pengguna (terlama dulu).
  Future<List<PermintaanPersetujuanPos>> AmbilPersetujuan() async {
    final json = await _Kirim('GET', 'persetujuan', null);
    return [for (final p in UraiJson.AmbilDaftarPeta(json['Persetujuan'])) PermintaanPersetujuanPos.DariJson(p)];
  }

  Future<PermintaanPersetujuanPos> SetujuiPersetujuan(String uuid) async => PermintaanPersetujuanPos.DariJson(
    UraiJson.AmbilPeta((await _Kirim('POST', 'persetujuan/${Uri.encodeComponent(uuid)}/setujui', null))['Persetujuan']),
  );

  /// Tolak dengan [alasan] 5–255 karakter (ditampilkan ke kasir).
  Future<PermintaanPersetujuanPos> TolakPersetujuan(String uuid, String alasan) async =>
      PermintaanPersetujuanPos.DariJson(
        UraiJson.AmbilPeta(
          (await _Kirim('POST', 'persetujuan/${Uri.encodeComponent(uuid)}/tolak', {
            'Alasan': alasan.trim(),
          }))['Persetujuan'],
        ),
      );

  static String _Jalur(String jalur, Map<String, String> kueri) =>
      kueri.isEmpty ? jalur : '$jalur?${Uri(queryParameters: kueri).query}';

  bool _SedangDitahan() => _tahanSampai?.isAfter(_ambilWaktu()) ?? false;

  /// Penolakan dari perantara (firewall, pembatas laju hosting): 403 berbadan bukan JSON, atau 429 tanpa badan `Galat`.
  static bool _DitolakPerantara(http.Response respons, Map<String, Object?>? json) => switch (respons.statusCode) {
    403 => (json?.isEmpty ?? true) && !(respons.headers['content-type'] ?? '').contains('json'),
    429 => json?['Galat'] is! Map<String, Object?>,
    _ => false,
  };

  void _MulaiTahan(http.Response respons) {
    var jeda = _jedaTahan[_urutanTahan.clamp(0, _jedaTahan.length - 1)];
    final tunggu = Duration(seconds: int.tryParse(respons.headers['retry-after'] ?? '') ?? 0);
    if (tunggu > jeda) {
      jeda = tunggu < _jedaTahanMaksimal ? tunggu : _jedaTahanMaksimal;
    }
    _urutanTahan++;
    _tahanSampai = _ambilWaktu().add(jeda);
  }

  Future<Map<String, Object?>> _Kirim(
    String metode,
    String jalur,
    Map<String, Object?>? isi, {
    bool pakaiToken = true,
    Map<String, String> headerTambahan = const {},
    List<http.MultipartFile>? berkas,
  }) async {
    // Hanya pengambilan data (polling, muat ulang) yang ditahan. Aksi yang ditekan pemilik tetap dicoba sekali.
    if (metode == 'GET' && _SedangDitahan()) {
      throw const GalatJaringan('Server menolak sementara dari jaringan ini. Coba lagi sebentar lagi.');
    }
    final alamat = alamatDasar.resolve('api/pemilik/v1/$jalur');
    // Unggah berkas (foto nota) memakai multipart; selainnya JSON.
    final http.BaseRequest permintaan = berkas == null
        ? http.Request(metode, alamat)
        : (http.MultipartRequest(metode, alamat)
            ..fields.addAll({for (final e in (isi ?? const <String, Object?>{}).entries) e.key: '${e.value}'})
            ..files.addAll(berkas));
    permintaan.headers.addAll({
      'Accept': 'application/json',
      'X-Versi-Aplikasi': versiAplikasi,
      'X-Platform-Aplikasi': ?platform,
      ...headerTambahan,
    });
    if (pakaiToken) {
      final token = await ambilToken();
      if (token != null && token.isNotEmpty) {
        permintaan.headers['Authorization'] = 'Bearer $token';
      }
      final tenant = await ambilTenant();
      if (tenant != null && tenant.isNotEmpty) {
        permintaan.headers['X-Tenant'] = tenant;
      }
    }
    if (isi != null && permintaan is http.Request) {
      permintaan.headers['Content-Type'] = 'application/json';
      permintaan.body = jsonEncode(isi);
    }

    final http.Response respons;
    try {
      // Batas waktu mencakup SELURUH respons (header lalu isi). Bila hanya header yang dibatasi, server yang mengirim
      // header lalu berhenti mengalirkan isi membuat layar berputar tanpa akhir, tanpa pesan galat dan tanpa "Coba lagi".
      respons = await (() async => http.Response.fromStream(await _klien.send(permintaan)))().timeout(batasWaktu);
    } on TimeoutException {
      throw const GalatJaringan('Server tidak menjawab. Periksa koneksi internet.');
    } on SocketException {
      throw const GalatJaringan('Tidak ada koneksi ke server.');
    } on http.ClientException catch (galat) {
      throw GalatJaringan(galat.message);
    } on IOException {
      // Jabat tangan TLS gagal (jam perangkat salah, jaringan berhalaman login): sama dengan offline.
      throw const GalatJaringan('Koneksi ke server gagal. Periksa jaringan dan jam perangkat.');
    }
    final terurai = _Urai(respons.body);
    if (_DitolakPerantara(respons, terurai)) {
      _MulaiTahan(respons);
      throw GalatJaringan(
        'Server menolak sementara dari jaringan ini (${respons.statusCode}). Coba lagi sebentar lagi.',
      );
    }
    if (respons.statusCode >= 500) {
      throw GalatJaringan('Server sedang bermasalah (${respons.statusCode}). Coba lagi sebentar lagi.');
    }

    _urutanTahan = 0;
    _tahanSampai = null;

    final json = terurai ?? const <String, Object?>{};
    if (respons.statusCode >= 400) {
      final galat = UraiJson.AmbilPetaAtauNull(json['Galat']);
      final petaKesalahan = UraiJson.AmbilPetaAtauNull(json['errors']);
      final kesalahan = petaKesalahan == null || petaKesalahan.isEmpty ? null : petaKesalahan;
      throw GalatApi(
        kode: galat != null
            ? UraiJson.AmbilTeks(galat['Kode'], 'GalatServer')
            : kesalahan != null
            ? 'DataTidakValid'
            : 'GalatServer',
        pesan: galat != null
            ? UraiJson.AmbilTeks(galat['Pesan'], 'Permintaan ditolak server.')
            : kesalahan != null && kesalahan.values.first is List && (kesalahan.values.first! as List).isNotEmpty
            ? '${(kesalahan.values.first! as List).first}'
            : 'Permintaan ditolak server (${respons.statusCode}).',
        statusHttp: respons.statusCode,
        bidang: kesalahan?.keys.first,
      );
    }
    if (terurai == null || respons.statusCode >= 300) {
      // Halaman HTML atau pengalihan (login wifi, proksi): permintaan tidak sampai ke Payoung, bukan keberhasilan.
      throw const GalatJaringan('Jawaban bukan dari server Payoung. Periksa koneksi internet.');
    }
    return json;
  }

  /// Badan kosong = peta kosong (204). Null = badannya bukan JSON, jadi bukan jawaban server Payoung.
  static Map<String, Object?>? _Urai(String isi) {
    if (isi.trim().isEmpty) {
      return const {};
    }
    try {
      final hasil = jsonDecode(isi);
      return hasil is Map<String, Object?> ? hasil : const {};
    } on FormatException {
      return null;
    }
  }
}
