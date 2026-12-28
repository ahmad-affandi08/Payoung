import 'dart:convert';
import 'dart:typed_data';

import 'package:drift/drift.dart' show Value;
import 'package:inti/Inti.dart';
import 'package:klien_api/KlienApi.dart';

import '../../Data/BasisData/BasisDataKasir.dart';
import '../../Data/RepositoriKasir.dart';
import '../GalatKasir.dart';
import '../Sesi/StafLokal.dart';

/// Pecahan uang Rupiah untuk hitung kas (kertas & logam yang beredar).
const List<int> daftarPecahanRupiah = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100];

/// Jenis mutasi kas (sama dengan server).
abstract final class JenisMutasi {
  static const String masuk = 'Masuk';
  static const String keluar = 'Keluar';
  static const String setoran = 'Setoran';
}

/// Satu baris hitungan pecahan kas awal.
class BarisPecahan {
  const BarisPecahan(this.nominal, this.jumlah);

  final int nominal;
  final int jumlah;

  Uang AmbilTotal() => Uang.DariBulat(nominal).Kali(Decimal.fromInt(jumlah));
}

/// D-381: satu barang belanjaan dari uang laci, dicatat kasir bersama kas keluar "Belanja stok dari uang laci". Kasir mengisi
/// [total] persis dari nota; server menghitung harga per satuannya. [uuidProdukSatuan] null = satuan dasar produk.
class BarisBelanjaLaci {
  const BarisBelanjaLaci({
    required this.uuidProduk,
    required this.namaProduk,
    required this.uuidProdukSatuan,
    required this.namaSatuan,
    required this.jumlah,
    required this.total,
  });

  final String uuidProduk;
  final String namaProduk;
  final String? uuidProdukSatuan;
  final String namaSatuan;
  final Kuantitas jumlah;
  final Uang total;

  Map<String, Object?> KeJson() => {
    'UuidProduk': uuidProduk,
    'UuidProdukSatuan': ?uuidProdukSatuan,
    'Jumlah': jumlah.KeString(),
    'Total': total.KeString(),
  };
}

/// D-381: biaya perjalanan belanja (parkir, bensin) yang dibayar dari uang laci yang sama. Dicatat sebagai kas keluar
/// tersendiri berkategori biaya, jadi masuk beban, bukan stok.
class BiayaBelanjaLaci {
  const BiayaBelanjaLaci({required this.uuidKategori, required this.namaKategori, required this.jumlah});

  final String uuidKategori;
  final String namaKategori;
  final Uang jumlah;
}

/// Buka shift & kas masuk/keluar/setoran di perangkat (F-06), berlaku offline (BR-06.3). Aturan sama dengan server
/// agar kasir langsung tahu bila ditolak: BR-06.1 satu shift terbuka per perangkat, kas awal ≥ 0 & sama dengan hitungan
/// pecahan, kategori wajib untuk masuk/keluar, BR-06.2 hanya pemilik shift/supervisor di shift bukan bersama, BR-06.4
/// kas keluar di atas batas butuh supervisor berizin `kas.keluar.setujui` (PIN diperiksa `LayananMasuk`). Dokumen &
/// entri outbox disimpan dalam satu transaksi SQLite.
class LayananShift {
  LayananShift({required this.repositori, this.cekShiftKasirLain, PembuatUlid? ulid, DateTime Function()? jam})
    : _ulid = ulid ?? PembuatUlid(),
      _jam = jam ?? DateTime.now;

  final RepositoriKasir repositori;

  /// BR-06.1 per kasir: menanyakan server (hanya saat online) apakah kasir ini masih punya shift terbuka di perangkat
  /// lain. Jawaban kosong atau tidak bisa dijawab (offline) = shift tetap dibuka; server menandai bentrokan yang
  /// datang belakangan sebagai `PerluTinjauan`.
  final Future<List<ShiftKasirPerangkatLainPos>> Function(String uuidKasir)? cekShiftKasirLain;
  final PembuatUlid _ulid;
  final DateTime Function() _jam;

  /// Toleransi jam HP lebih lambat dari sinkron terakhir sebelum buka shift ditolak.
  static const Duration batasJamMundur = Duration(minutes: 10);

  Future<Uang> AmbilBatasKasKeluar() async =>
      Uang.Dari(await repositori.AmbilPengaturan(KunciPengaturan.batasKasKeluar) ?? '200000.00');

  Future<bool> CekShiftBersama() async => await repositori.AmbilPengaturan(KunciPengaturan.shiftBersama) == '1';

  static const GalatKasir shiftMasihTerbuka = GalatKasir(
    'ShiftSudahTerbuka',
    'Perangkat ini masih punya shift terbuka. Tutup shift itu dulu.',
  );

  /// Dipanggil di dalam transaksi simpan setiap dokumen shift: shift bisa ditutup sejak diperiksa di awal, dan dokumen
  /// sesudahnya tidak ikut kas seharusnya yang sudah dikirim.
  static Future<void> PastikanMasihTerbuka(RepositoriKasir repositori, String uuidShift) async {
    if ((await repositori.AmbilShiftAktif())?.Uuid != uuidShift) {
      throw const GalatKasir('ShiftSudahDitutup', 'Shift ini baru saja ditutup. Buka shift dulu, lalu ulangi.');
    }
  }

  Future<BarisShift> BukaShift({required StafLokal kasir, required Uang kasAwal, List<BarisPecahan>? pecahan}) async {
    if (!kasir.PunyaIzin(IzinKasir.penjualanBuat)) {
      throw GalatKasir('TanpaIzin', '${kasir.nama} tidak punya izin berjualan dan membuka shift.');
    }

    if (kasAwal.BernilaiNegatif()) {
      throw const GalatKasir('KasAwalTidakValid', 'Kas awal tidak boleh minus.');
    }

    final pecahanTerisi = pecahan?.where((p) => p.jumlah > 0).toList();
    if (pecahanTerisi != null && pecahanTerisi.isNotEmpty) {
      final total = pecahanTerisi.fold(Uang.Nol(), (jumlah, p) => jumlah.Tambah(p.AmbilTotal()));
      if (!total.SamaDengan(kasAwal)) {
        throw GalatKasir(
          'PecahanTidakSesuai',
          'Jumlah hitungan pecahan (${total.FormatRupiah()}) tidak sama dengan kas awal (${kasAwal.FormatRupiah()}).',
        );
      }
    }

    if (await repositori.AmbilShiftAktif() != null) {
      throw shiftMasihTerbuka;
    }

    // Jam HP yang mundur dari sinkron terakhir membuat shift bertanggal salah (server hanya menolak masa depan).
    final sinkron = DateTime.tryParse(await repositori.AmbilPengaturan(KunciPengaturan.sinkronTerakhir) ?? '');
    if (sinkron != null && _jam().toUtc().isBefore(sinkron.toUtc().subtract(batasJamMundur))) {
      throw const GalatKasir(
        'JamPerangkatMundur',
        'Tanggal atau jam di perangkat ini mundur dari terakhir kali tersambung ke server. Betulkan tanggal dan jam '
            'di pengaturan perangkat (aktifkan waktu otomatis), lalu buka shift lagi.',
      );
    }

    final bersama = await CekShiftBersama();
    final cek = cekShiftKasirLain;

    // Shift bersama (BR-06.2) memang berdampingan dengan shift kasir lain di perangkat lain.
    if (!bersama && cek != null) {
      final lain = await cek(kasir.uuid);
      if (lain.isNotEmpty) {
        final pertama = lain.first;
        final jam = pertama.dibukaPada.toLocal();
        final hhmm = '${jam.hour.toString().padLeft(2, '0')}.${jam.minute.toString().padLeft(2, '0')}';
        throw GalatKasir(
          'ShiftKasirDiPerangkatLain',
          '${kasir.nama} masih punya shift terbuka di "${pertama.namaPerangkat}" sejak $hhmm. Tutup shift itu dulu, '
              'atau minta supervisor menutup paksanya dari back-office.',
        );
      }
    }

    final sekarang = _jam().toUtc();
    final uuid = _ulid.Buat();
    final dataPecahan = pecahanTerisi == null || pecahanTerisi.isEmpty
        ? null
        : [
            for (final p in pecahanTerisi) {'Nominal': '${p.nominal}', 'Jumlah': p.jumlah},
          ];

    try {
      await repositori.SimpanShiftBaru(
        ShiftCompanion.insert(
          Uuid: uuid,
          DibukaOleh: kasir.uuid,
          NamaKasir: kasir.nama,
          DibukaPada: sekarang,
          KasAwal: kasAwal.KeString(),
          PecahanKasAwal: Value(dataPecahan == null ? null : jsonEncode(dataPecahan)),
          Bersama: bersama,
          Status: StatusShiftLokal.terbuka,
        ),
        ItemOutbox(
          jenis: 'Shift.Buka',
          uuid: uuid,
          data: {
            'UuidPengguna': kasir.uuid,
            'DibukaPada': sekarang.toIso8601String(),
            'KasAwal': kasAwal.KeString(),
            'Pecahan': ?dataPecahan,
            'Bersama': bersama,
          },
        ),
        sekarang,
      );
    } on StateError {
      throw shiftMasihTerbuka;
    }

    return (await repositori.AmbilShiftAktif())!;
  }

  /// Batas ukuran foto bukti kas (sama dengan server `kasir.UkuranMaksimalBuktiKasKb`, K-18).
  static const int ukuranMaksimalBuktiKb = 400;

  /// Panjang alasan buka ulang minimal (sama dengan server, K-18).
  static const int panjangAlasanBukaUlangMinimal = 5;

  /// Shift yang boleh dibuka ulang (K-18): shift perangkat ini yang terakhir ditutup, pada tanggal yang sama (jam
  /// perangkat), dan tidak ada shift terbuka. Server tetap menolak bila tutup harian tanggal itu sudah dibuat.
  Future<BarisShift?> AmbilShiftBisaDibukaUlang() async {
    if (await repositori.AmbilShiftAktif() != null) {
      return null;
    }
    final shift = await repositori.AmbilShiftTertutupTerakhir();
    final ditutup = shift?.DitutupPada?.toLocal();
    final hariIni = _jam().toLocal();
    if (shift == null ||
        ditutup == null ||
        ditutup.year != hariIni.year ||
        ditutup.month != hariIni.month ||
        ditutup.day != hariIni.day) {
      return null;
    }
    return shift;
  }

  /// Buka ulang shift yang tertutup karena salah tutup (K-18). Wajib alasan dan persetujuan supervisor berizin
  /// `shift.selisih.setujui`; server membalik jurnal selisih kas tutup sebelumnya dan menyimpan salinannya.
  Future<BarisShift> BukaUlangShift({
    required BarisShift shift,
    required StafLokal peminta,
    required StafLokal penyetuju,
    required String alasan,
  }) async {
    if (!peminta.PunyaIzin(IzinKasir.penjualanBuat)) {
      throw GalatKasir('TanpaIzin', '${peminta.nama} tidak punya izin membuka shift.');
    }
    if (!penyetuju.PunyaIzin(IzinKasir.shiftSelisihSetujui)) {
      throw GalatKasir('PenyetujuTidakBerwenang', '${penyetuju.nama} tidak punya izin membuka ulang shift.');
    }
    final alasanRapi = alasan.trim();
    if (alasanRapi.length < panjangAlasanBukaUlangMinimal) {
      throw const GalatKasir('AlasanDiperlukan', 'Tulis alasan buka ulang minimal 5 huruf.');
    }
    if ((await AmbilShiftBisaDibukaUlang())?.Uuid != shift.Uuid) {
      throw const GalatKasir(
        'TidakBisaDibukaUlang',
        'Hanya shift terakhir yang ditutup hari ini yang bisa dibuka ulang, dan tidak boleh ada shift terbuka.',
      );
    }

    final sekarang = _jam().toUtc();
    try {
      await repositori.SimpanBukaUlangShift(
        shift.Uuid,
        ItemOutbox(
          jenis: 'Shift.BukaUlang',
          uuid: _ulid.Buat(),
          data: {
            'UuidShift': shift.Uuid,
            'UuidPengguna': peminta.uuid,
            'UuidPenyetuju': penyetuju.uuid,
            'Alasan': alasanRapi,
            'DibukaUlangPada': sekarang.toIso8601String(),
          },
        ),
        sekarang,
      );
    } on StateError {
      throw const GalatKasir('TidakBisaDibukaUlang', 'Shift ini tidak bisa dibuka ulang.');
    }

    return (await repositori.AmbilShiftAktif())!;
  }

  /// Apakah kas keluar sebesar `jumlah` butuh persetujuan supervisor (BR-06.4).
  Future<bool> CekButuhPersetujuan(String jenis, Uang jumlah) async =>
      jenis == JenisMutasi.keluar && jumlah.Bandingkan(await AmbilBatasKasKeluar()) > 0;

  /// D-381: kategori bawaan kas keluar uang laci untuk belanja stok (nama dari `SiapkanKategoriBiayaBawaan` server).
  /// shortcut: dikenali dari nama karena data awal kasir belum membawa akun kategori, perlu penanda dari server bila nama
  /// kategori bawaan boleh diganti. Server tetap memeriksa akunnya, jadi kategori lain tidak pernah mencatat barang.
  static const Set<String> namaKategoriBelanjaLaci = {'Belanja stok dari uang laci', 'Belanja bahan dari uang laci'};

  static const int batasBarangBelanja = 50;

  /// D-422: kategori bawaan kas keluar untuk membayar penagih pemasok dari uang laci (nama dari `SiapkanKategoriBiayaBawaan`).
  /// shortcut: dikenali dari nama seperti kategori belanja laci, server tetap memeriksa akunnya.
  static const String namaKategoriBayarHutangLaci = 'Bayar hutang pemasok dari uang laci';

  /// D-457: semua kas masuk dan keluar di kasir memang dari laci, jadi akhiran itu tidak ditampilkan. Nama aslinya tetap
  /// dipakai untuk mengenali kategori dan di back-office.
  static String AmbilNamaKategoriTampil(String nama) => nama.replaceFirst(RegExp(r' dari uang laci$'), '');

  static bool CekKategoriBayarHutangLaci(BarisKategoriKas? kategori) =>
      kategori != null && kategori.Jenis == JenisMutasi.keluar && kategori.Nama == namaKategoriBayarHutangLaci;

  static bool CekKategoriBelanjaLaci(BarisKategoriKas? kategori) =>
      kategori != null && kategori.Jenis == JenisMutasi.keluar && namaKategoriBelanjaLaci.contains(kategori.Nama);

  /// Kategori yang boleh jadi biaya belanja: kas keluar selain kategori uang laci. Bayar hutang ikut dikecualikan karena
  /// di biaya tidak ada pilihan pemasok, sehingga hutangnya tidak akan berkurang.
  static bool CekKategoriBiayaBelanja(BarisKategoriKas? kategori) =>
      kategori != null &&
      kategori.Jenis == JenisMutasi.keluar &&
      !CekKategoriBelanjaLaci(kategori) &&
      !CekKategoriBayarHutangLaci(kategori);

  static Uang HitungTotalBarang(List<BarisBelanjaLaci> barang) =>
      barang.fold(Uang.Nol(), (total, b) => total.Tambah(b.total));

  static Uang HitungTotalBiaya(List<BiayaBelanjaLaci> biaya) =>
      biaya.fold(Uang.Nol(), (total, b) => total.Tambah(b.jumlah));

  Future<BarisMutasiKas> CatatMutasi({
    required BarisShift shift,
    required String jenis,
    required Uang jumlah,
    required StafLokal pencatat,
    String? uuidKategori,
    String? catatan,
    StafLokal? penyetuju,
    Uint8List? bukti,
    List<BarisBelanjaLaci> barang = const [],
    List<BiayaBelanjaLaci> biaya = const [],
    String? uuidPemasokHutang,
  }) async {
    if (jumlah.Bandingkan(Uang.Nol()) <= 0) {
      throw const GalatKasir('JumlahTidakValid', 'Jumlah kas harus lebih dari Rp 0.');
    }

    if (!pencatat.PunyaIzin(IzinKasir.penjualanBuat)) {
      throw GalatKasir('TanpaIzin', '${pencatat.nama} tidak punya izin mencatat kas.');
    }

    if (!shift.Bersama && pencatat.uuid != shift.DibukaOleh && !pencatat.PunyaIzin(IzinKasir.kasKeluarSetujui)) {
      throw const GalatKasir('BukanShiftSendiri', 'Kas hanya bisa dicatat oleh kasir pemilik shift atau supervisor.');
    }

    BarisKategoriKas? kategori;
    if (jenis == JenisMutasi.setoran) {
      uuidKategori = null;
    } else {
      kategori = uuidKategori == null ? null : await repositori.CariKategori(uuidKategori);
      if (kategori == null || kategori.Jenis != jenis) {
        throw const GalatKasir('KategoriTidakValid', 'Pilih kategori kas terlebih dahulu.');
      }
    }

    if (await CekButuhPersetujuan(jenis, jumlah)) {
      if (penyetuju == null) {
        throw GalatKasir(
          'PersetujuanDiperlukan',
          'Kas keluar di atas ${(await AmbilBatasKasKeluar()).FormatRupiah()} wajib disetujui supervisor dengan PIN.',
        );
      }
    }

    if (penyetuju != null && !penyetuju.PunyaIzin(IzinKasir.kasKeluarSetujui)) {
      throw GalatKasir('PenyetujuTidakBerwenang', '${penyetuju.nama} tidak punya izin menyetujui kas keluar.');
    }

    if (CekKategoriBayarHutangLaci(kategori) != (uuidPemasokHutang != null)) {
      throw const GalatKasir('PemasokTidakValid', 'Pilih pemasok yang hutangnya dibayar.');
    }
    if (uuidPemasokHutang != null && (barang.isNotEmpty || biaya.isNotEmpty)) {
      throw const GalatKasir('PemasokTidakValid', 'Bayar hutang pemasok tidak bisa bersama barang belanjaan.');
    }

    // D-381: `jumlah` = seluruh uang yang keluar dari laci. Biaya (parkir, bensin) dipecah jadi kas keluar sendiri,
    // sisanya kas keluar belanja yang membawa barangnya.
    final kategoriBiaya = <BarisKategoriKas>[];
    if (barang.isNotEmpty || biaya.isNotEmpty) {
      if (!CekKategoriBelanjaLaci(kategori)) {
        throw const GalatKasir(
          'BarangTidakValid',
          'Barang dan biaya hanya bisa dicatat pada kas keluar belanja stok dari uang laci.',
        );
      }
      if (barang.length > batasBarangBelanja || biaya.length > batasBarangBelanja) {
        throw const GalatKasir('BarangTerlaluBanyak', 'Paling banyak $batasBarangBelanja barang sekali catat.');
      }
      for (final b in biaya) {
        final k = await repositori.CariKategori(b.uuidKategori);
        if (k == null || !CekKategoriBiayaBelanja(k)) {
          throw GalatKasir('BiayaTidakValid', 'Kategori biaya ${b.namaKategori} tidak bisa dipakai.');
        }
        if (b.jumlah.Bandingkan(Uang.Nol()) <= 0) {
          throw GalatKasir('BiayaTidakValid', 'Isi jumlah biaya ${b.namaKategori}.');
        }
        kategoriBiaya.add(k);
      }
      final totalBarang = HitungTotalBarang(barang);
      final totalBiaya = HitungTotalBiaya(biaya);
      if (totalBarang.Tambah(totalBiaya).Bandingkan(jumlah) > 0) {
        throw GalatKasir(
          'BarangMelebihiUang',
          'Total barang dan biaya ${totalBarang.Tambah(totalBiaya).FormatRupiah()} melebihi uang yang keluar ${jumlah.FormatRupiah()}.',
        );
      }
      if (biaya.isNotEmpty && totalBiaya.Bandingkan(jumlah) >= 0) {
        throw const GalatKasir(
          'BiayaMenghabiskanUang',
          'Semua uang terpakai untuk biaya. Catat dengan kategori biayanya saja, misalnya Parkir.',
        );
      }
    }

    if (bukti != null && jenis == JenisMutasi.setoran) {
      throw const GalatKasir('BuktiTidakValid', 'Setoran tidak memakai foto bukti.');
    }
    if (bukti != null && bukti.length > ukuranMaksimalBuktiKb * 1024) {
      throw const GalatKasir('BuktiTerlaluBesar', 'Foto bukti terlalu besar. Ambil ulang fotonya.');
    }

    final sekarang = _jam().toUtc();
    final uuid = _ulid.Buat();
    final catatanRapi = catatan?.trim();
    final teksCatatan = catatanRapi == null || catatanRapi.isEmpty ? null : catatanRapi;

    final jumlahBelanja = jumlah.Kurangi(HitungTotalBiaya(biaya));
    // Penyetuju menyetujui seluruh uang yang keluar, jadi ikut di setiap bagiannya.
    final bagian = <(MutasiKasCompanion, ItemOutbox)>[
      (
        MutasiKasCompanion.insert(
          Uuid: uuid,
          UuidShift: shift.Uuid,
          Jenis: jenis,
          UuidKategori: Value(kategori?.Uuid),
          NamaKategori: Value(kategori?.Nama),
          Jumlah: jumlahBelanja.KeString(),
          Catatan: Value(teksCatatan),
          DicatatOleh: pencatat.uuid,
          DicatatPada: sekarang,
          DisetujuiOleh: Value(penyetuju?.uuid),
        ),
        ItemOutbox(
          jenis: 'MutasiKas.Catat',
          uuid: uuid,
          data: {
            'UuidShift': shift.Uuid,
            'Jenis': jenis,
            'UuidKategori': kategori?.Uuid,
            'Jumlah': jumlahBelanja.KeString(),
            'Catatan': teksCatatan,
            'UuidPencatat': pencatat.uuid,
            'DicatatPada': sekarang.toIso8601String(),
            'UuidPenyetuju': penyetuju?.uuid,
            'Bukti': ?(bukti == null ? null : base64Encode(bukti)),
            if (barang.isNotEmpty) 'Barang': [for (final b in barang) b.KeJson()],
            'UuidPemasokHutang': ?uuidPemasokHutang,
          },
        ),
      ),
      for (final (i, b) in biaya.indexed)
        _BagianBiaya(shift, kategoriBiaya[i], b.jumlah, pencatat, penyetuju, teksCatatan, sekarang),
    ];
    try {
      await repositori.SimpanMutasiBaru(bagian, sekarang);
    } on StateError {
      throw const GalatKasir('ShiftSudahDitutup', 'Shift ini sudah ditutup. Kas tidak dicatat.');
    }

    return (await repositori.AmbilMutasi(shift.Uuid)).firstWhere((m) => m.Uuid == uuid);
  }

  /// D-381: satu biaya belanja uang laci sebagai kas keluar berkategori biaya (tanpa barang & bukti).
  (MutasiKasCompanion, ItemOutbox) _BagianBiaya(
    BarisShift shift,
    BarisKategoriKas kategori,
    Uang jumlah,
    StafLokal pencatat,
    StafLokal? penyetuju,
    String? catatan,
    DateTime sekarang,
  ) {
    final uuid = _ulid.Buat();
    final teks = catatan ?? 'Bagian dari belanja uang laci';
    return (
      MutasiKasCompanion.insert(
        Uuid: uuid,
        UuidShift: shift.Uuid,
        Jenis: JenisMutasi.keluar,
        UuidKategori: Value(kategori.Uuid),
        NamaKategori: Value(kategori.Nama),
        Jumlah: jumlah.KeString(),
        Catatan: Value(teks),
        DicatatOleh: pencatat.uuid,
        DicatatPada: sekarang,
        DisetujuiOleh: Value(penyetuju?.uuid),
      ),
      ItemOutbox(
        jenis: 'MutasiKas.Catat',
        uuid: uuid,
        data: {
          'UuidShift': shift.Uuid,
          'Jenis': JenisMutasi.keluar,
          'UuidKategori': kategori.Uuid,
          'Jumlah': jumlah.KeString(),
          'Catatan': teks,
          'UuidPencatat': pencatat.uuid,
          'DicatatPada': sekarang.toIso8601String(),
          'UuidPenyetuju': penyetuju?.uuid,
        },
      ),
    );
  }

  /// Ringkasan kas non-penjualan shift (kas awal + masuk − keluar − setoran); penjualan tunai ditambah F-07.
  static Uang HitungKasNonPenjualan(BarisShift shift, List<BarisMutasiKas> mutasi) => mutasi.fold(
    Uang.Dari(shift.KasAwal),
    (kas, m) => m.Jenis == JenisMutasi.masuk ? kas.Tambah(Uang.Dari(m.Jumlah)) : kas.Kurangi(Uang.Dari(m.Jumlah)),
  );
}
