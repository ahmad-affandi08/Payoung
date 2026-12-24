import 'dart:async';

import 'package:flutter/foundation.dart' show TargetPlatform, defaultTargetPlatform;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:http/http.dart' as http;
import 'package:klien_api/KlienApi.dart';

import '../Data/KameraNota.dart';
import '../Data/KlienPemilik.dart';
import '../Data/NotifikasiPush.dart';
import '../Data/PenyediaMasukGoogle.dart';
import '../Data/PenyimpanSesi.dart';
import 'Lingkungan.dart';

const String versiAplikasi = '1.0.7';

final penyediaLingkungan = Provider<Lingkungan>((ref) => Lingkungan.Dev);
final penyediaKlienHttp = Provider<http.Client>((ref) => http.Client());
final penyediaPenyimpanSesi = Provider<PenyimpanSesi>((ref) => PenyimpanSesiAman());
final penyediaJam = Provider<DateTime Function()>((ref) => DateTime.now);
final penyediaMasukGoogle = Provider<PenyediaMasukGoogle>((ref) => const PenyediaMasukGoogleTidakAda());
final penyediaNotifikasiPush = Provider<NotifikasiPush>((ref) => const NotifikasiPushTidakAda());
final penyediaKameraNota = Provider<KameraNota>((ref) => const KameraNotaTidakAda());

/// D-35: alamat server toko sendiri yang tersimpan saat aplikasi dibuka (diisi `Persiapan` dari secure storage).
final penyediaAlamatServerAwal = Provider<Uri?>((ref) => null);

/// D-35 edisi Lisensi: alamat server toko sendiri (null = alamat bawaan build). Diganti saat masuk; klien API ikut
/// dibuat ulang karena menonton penyedia ini.
class AlamatServer extends Notifier<Uri?> {
  @override
  Uri? build() => ref.watch(penyediaAlamatServerAwal);

  Future<void> Atur(Uri? alamat) async {
    await ref.read(penyediaPenyimpanSesi).Tulis(PenyimpanSesi.kunciAlamatServer, alamat?.toString() ?? '');
    state = alamat;
  }
}

final penyediaAlamatServer = NotifierProvider<AlamatServer, Uri?>(AlamatServer.new);

final penyediaKlien = Provider<KlienPemilik>((ref) {
  final sesi = ref.watch(penyediaPenyimpanSesi);
  return KlienPemilik(
    alamatDasar: ref.watch(penyediaLingkungan).AmbilAlamatServer(tersimpan: ref.watch(penyediaAlamatServer)),
    versiAplikasi: versiAplikasi,
    platform: defaultTargetPlatform == TargetPlatform.iOS ? 'Ios' : 'Android',
    ambilToken: () => sesi.Baca(PenyimpanSesi.kunciToken),
    ambilTenant: () => sesi.Baca(PenyimpanSesi.kunciTenant),
    klien: ref.watch(penyediaKlienHttp),
    ambilWaktu: ref.watch(penyediaJam),
  );
});

/// D-57: Client ID Google bila server mengaktifkan Masuk dengan Google; gagal/offline = tombol tidak tampil.
final penyediaClientIdGoogle = FutureProvider.autoDispose<String?>((ref) async {
  // `read`, bukan `watch`: alamat server toko sendiri baru tersimpan saat masuk, dan itu tidak boleh memicu ambil ulang.
  final klien = ref.read(penyediaKlien);
  if (klien.alamatDasar.host.endsWith('.invalid')) {
    return null;
  }
  try {
    return await klien.AmbilClientIdGoogle();
  } on Object {
    return null;
  }
});

enum TahapSesi { Memuat, Keluar, DuaFaktor, PilihTenant, Masuk }

class KeadaanSesi {
  const KeadaanSesi({
    required this.tahap,
    this.namaPengguna = '',
    this.tenant = const [],
    this.namaTenant,
    this.pesan,
    this.sibuk = false,
    this.tokenTantangan,
  });

  final TahapSesi tahap;
  final String namaPengguna;
  final List<TenantPemilik> tenant;
  final String? namaTenant;
  final String? pesan;
  final bool sibuk;
  final String? tokenTantangan;

  KeadaanSesi Salin({
    TahapSesi? tahap,
    String? namaPengguna,
    List<TenantPemilik>? tenant,
    String? namaTenant,
    String? Function()? pesan,
    bool? sibuk,
    String? tokenTantangan,
  }) => KeadaanSesi(
    tahap: tahap ?? this.tahap,
    namaPengguna: namaPengguna ?? this.namaPengguna,
    tenant: tenant ?? this.tenant,
    namaTenant: namaTenant ?? this.namaTenant,
    pesan: pesan == null ? this.pesan : pesan(),
    sibuk: sibuk ?? this.sibuk,
    tokenTantangan: tokenTantangan ?? this.tokenTantangan,
  );
}

/// Sesi OWN-01: masuk email + kata sandi (+ kode 2FA bila aktif), pilih tenant, keluar. Token di secure storage;
/// 401 dari server Payoung → kembali ke layar masuk.
class PengaturSesi extends Notifier<KeadaanSesi> {
  static const String namaPerangkat = 'Aplikasi Owner';

  @override
  KeadaanSesi build() {
    unawaited(_Muat());
    return const KeadaanSesi(tahap: TahapSesi.Memuat);
  }

  PenyimpanSesi get _sesi => ref.read(penyediaPenyimpanSesi);

  Future<void> _Muat() async {
    unawaited(CabutTertunda());
    final token = await _sesi.Baca(PenyimpanSesi.kunciToken);
    if (token == null || token.isEmpty) {
      state = const KeadaanSesi(tahap: TahapSesi.Keluar);
      return;
    }
    final namaPengguna = await _sesi.Baca(PenyimpanSesi.kunciNamaPengguna) ?? '';
    final namaTenant = await _sesi.Baca(PenyimpanSesi.kunciNamaTenant);
    final tenant = await _sesi.Baca(PenyimpanSesi.kunciTenant);
    state = KeadaanSesi(
      tahap: tenant == null ? TahapSesi.PilihTenant : TahapSesi.Masuk,
      namaPengguna: namaPengguna,
      namaTenant: namaTenant,
    );
    // Segarkan daftar tenant; offline tetap memakai sesi tersimpan.
    try {
      final profil = await ref.read(penyediaKlien).AmbilProfil();
      if (await _sesi.Baca(PenyimpanSesi.kunciToken) != token) {
        return; // Sudah keluar atau masuk dengan akun lain selagi menunggu.
      }
      state = state.Salin(tenant: profil.tenant, namaPengguna: profil.namaPengguna);
    } on GalatApi catch (galat) {
      if (_CekSesiBerakhir(galat) && await _sesi.Baca(PenyimpanSesi.kunciToken) == token) {
        await Keluar(pesan: 'Sesi berakhir. Masuk lagi.');
      }
    } on GalatJaringan {
      // Offline: lanjut dengan sesi tersimpan.
    }
  }

  /// [alamatServer] (D-35): server toko sendiri; disimpan sebelum masuk agar klien API memakainya.
  Future<void> Masuk(String email, String kataSandi, {Uri? alamatServer}) async {
    if (state.sibuk) {
      return;
    }
    if (email.trim().isEmpty || kataSandi.isEmpty) {
      state = state.Salin(pesan: () => 'Isi email dan kata sandi.');
      return;
    }
    state = state.Salin(sibuk: true, pesan: () => null);
    try {
      if (alamatServer != null) {
        await ref.read(penyediaAlamatServer.notifier).Atur(alamatServer);
      }
      final hasil = await ref
          .read(penyediaKlien)
          .Masuk(email: email, kataSandi: kataSandi, namaPerangkat: namaPerangkat);
      await _Terapkan(hasil);
    } on GalatApi catch (galat) {
      state = state.Salin(sibuk: false, pesan: () => galat.pesan);
    } on GalatJaringan catch (galat) {
      state = state.Salin(sibuk: false, pesan: () => galat.pesan);
    } on Object {
      state = state.Salin(sibuk: false);
      rethrow;
    }
  }

  /// D-57: masuk dengan akun Google (menggantikan 2FA). Dialog dibatalkan = diam saja.
  Future<void> MasukGoogle(String clientId) async {
    if (state.sibuk) {
      return;
    }
    state = state.Salin(sibuk: true, pesan: () => null);
    try {
      final idToken = await ref.read(penyediaMasukGoogle).AmbilTokenId(clientIdServer: clientId);
      if (idToken == null || idToken.isEmpty) {
        state = state.Salin(sibuk: false);
        return;
      }
      final hasil = await ref.read(penyediaKlien).MasukGoogle(idToken: idToken, namaPerangkat: namaPerangkat);
      await _Terapkan(hasil);
    } on GalatApi catch (galat) {
      state = state.Salin(sibuk: false, pesan: () => galat.pesan);
    } on GalatJaringan catch (galat) {
      state = state.Salin(sibuk: false, pesan: () => galat.pesan);
    } on Object {
      state = state.Salin(
        sibuk: false,
        pesan: () => 'Masuk dengan Google gagal. Coba lagi atau pakai email dan kata sandi.',
      );
    }
  }

  Future<void> KonfirmasiDuaFaktor(String kode) async {
    final tantangan = state.tokenTantangan;
    if (tantangan == null || state.sibuk) {
      return;
    }
    state = state.Salin(sibuk: true, pesan: () => null);
    try {
      final hasil = await ref
          .read(penyediaKlien)
          .MasukDuaFaktor(tokenTantangan: tantangan, kode: kode, namaPerangkat: namaPerangkat);
      await _Terapkan(hasil);
    } on GalatApi catch (galat) {
      state = state.Salin(sibuk: false, pesan: () => galat.pesan);
    } on GalatJaringan catch (galat) {
      state = state.Salin(sibuk: false, pesan: () => galat.pesan);
    }
  }

  Future<void> _Terapkan(HasilMasukPemilik hasil) async {
    if (hasil.perluDuaFaktor) {
      state = KeadaanSesi(tahap: TahapSesi.DuaFaktor, tokenTantangan: hasil.tokenTantangan);
      return;
    }
    await _sesi.Tulis(PenyimpanSesi.kunciToken, hasil.token ?? '');
    await _sesi.Tulis(PenyimpanSesi.kunciNamaPengguna, hasil.namaPengguna);
    unawaited(CabutTertunda());
    state = KeadaanSesi(tahap: TahapSesi.PilihTenant, namaPengguna: hasil.namaPengguna, tenant: hasil.tenant);
    if (hasil.tenant.isEmpty) {
      state = state.Salin(pesan: () => 'Akun ini belum terdaftar di usaha mana pun.');
    } else if (hasil.tenant.length == 1) {
      await PilihTenant(hasil.tenant.single);
    }
  }

  Future<void> PilihTenant(TenantPemilik tenant) async {
    await _sesi.Tulis(PenyimpanSesi.kunciTenant, tenant.uuid);
    await _sesi.Tulis(PenyimpanSesi.kunciNamaTenant, tenant.nama);
    state = state.Salin(tahap: TahapSesi.Masuk, namaTenant: tenant.nama, pesan: () => null);
  }

  void GantiTenant() => state = state.Salin(tahap: TahapSesi.PilihTenant);

  Future<void> Keluar({String? pesan}) async {
    // Token tetap dihapus dari perangkat walau server tidak bisa dihubungi; pencabutannya diulang (OWN-10).
    String? tertunda;
    if (pesan == null) {
      final token = await _sesi.Baca(PenyimpanSesi.kunciToken) ?? '';
      if (token.isNotEmpty && !await _CabutToken(token)) {
        tertunda = '${ref.read(penyediaKlien).alamatDasar} $token';
      }
    }
    await _sesi.HapusSemua();
    if (tertunda != null) {
      await _sesi.Tulis(PenyimpanSesi.kunciCabutTertunda, tertunda);
    }
    state = KeadaanSesi(tahap: TahapSesi.Keluar, pesan: pesan);
  }

  /// Benar bila token sudah tidak berlaku di server (tercabut, atau server memang tidak mengenalnya lagi).
  Future<bool> _CabutToken(String token) async {
    try {
      await ref.read(penyediaKlien).Keluar(token);
      return true;
    } on GalatApi catch (galat) {
      return !galat.CekGalatPerantara();
    } on Object {
      return false;
    }
  }

  /// Mengulang pencabutan token dari keluar saat offline: tanpa ini ponsel tetap menerima push toko. Dipanggil saat
  /// aplikasi dibuka, kembali ke depan, dan setelah masuk. Token hanya dikirim ke server yang menerbitkannya.
  Future<void> CabutTertunda() async {
    final isi = await _sesi.Baca(PenyimpanSesi.kunciCabutTertunda) ?? '';
    final awalan = '${ref.read(penyediaKlien).alamatDasar} ';
    if (isi.startsWith(awalan) && await _CabutToken(isi.substring(awalan.length))) {
      await _sesi.Tulis(PenyimpanSesi.kunciCabutTertunda, '');
    }
  }
}

final penyediaSesi = NotifierProvider<PengaturSesi, KeadaanSesi>(PengaturSesi.new);

/// Filter dasbor & laporan: tanggal bisnis (lokal) dan outlet (null = semua outlet).
class Saringan {
  const Saringan({required this.tanggal, this.outlet});

  final DateTime tanggal;
  final String? outlet;

  String get tanggalIso =>
      '${tanggal.year.toString().padLeft(4, '0')}-${tanggal.month.toString().padLeft(2, '0')}-'
      '${tanggal.day.toString().padLeft(2, '0')}';
}

class PengaturSaringan extends Notifier<Saringan> {
  @override
  Saringan build() {
    final sekarang = ref.read(penyediaJam)();
    return Saringan(tanggal: DateTime(sekarang.year, sekarang.month, sekarang.day));
  }

  void AturTanggal(DateTime tanggal) =>
      state = Saringan(tanggal: DateTime(tanggal.year, tanggal.month, tanggal.day), outlet: state.outlet);

  void AturOutlet(String? outlet) => state = Saringan(tanggal: state.tanggal, outlet: outlet);
}

final penyediaSaringan = NotifierProvider<PengaturSaringan, Saringan>(PengaturSaringan.new);

/// Rentang tanggal layar Laporan (dari s.d. sampai, keduanya termasuk). Bawaan: awal bulan berjalan sampai hari ini.
/// Beranda dan Shift tetap memakai satu tanggal dari [Saringan]. Outlet dipakai bersama lewat [Saringan].
class RentangLaporan {
  const RentangLaporan({required this.dari, required this.sampai});

  final DateTime dari;
  final DateTime sampai;

  static String _Iso(DateTime t) =>
      '${t.year.toString().padLeft(4, '0')}-${t.month.toString().padLeft(2, '0')}-${t.day.toString().padLeft(2, '0')}';

  String get dariIso => _Iso(dari);

  String get sampaiIso => _Iso(sampai);
}

class PengaturRentangLaporan extends Notifier<RentangLaporan> {
  @override
  RentangLaporan build() {
    final sekarang = ref.read(penyediaJam)();
    return RentangLaporan(
      dari: DateTime(sekarang.year, sekarang.month),
      sampai: DateTime(sekarang.year, sekarang.month, sekarang.day),
    );
  }

  void Atur(DateTime dari, DateTime sampai) => state = RentangLaporan(
    dari: DateTime(dari.year, dari.month, dari.day),
    sampai: DateTime(sampai.year, sampai.month, sampai.day),
  );
}

final penyediaRentangLaporan = NotifierProvider<PengaturRentangLaporan, RentangLaporan>(PengaturRentangLaporan.new);

/// Server Payoung selalu menjawab token tidak berlaku dengan badan `Galat` berkode. 401 tanpa badan itu datang dari
/// perantara (proksi, WAF, halaman login wifi) dan tidak boleh mengeluarkan pemilik.
bool _CekSesiBerakhir(GalatApi galat) => galat.statusHttp == 401 && !galat.CekGalatPerantara();

/// Galat 401 dari layar data → sesi berakhir.
Future<T> _Jaga<T>(Ref ref, Future<T> Function() ambil) async {
  try {
    return await ambil();
  } on GalatApi catch (galat) {
    if (_CekSesiBerakhir(galat)) {
      unawaited(ref.read(penyediaSesi.notifier).Keluar(pesan: 'Sesi berakhir. Masuk lagi.'));
    }
    rethrow;
  }
}

final penyediaDasbor = FutureProvider.autoDispose<DasborPemilik>((ref) {
  final s = ref.watch(penyediaSaringan);
  return _Jaga(ref, () => ref.read(penyediaKlien).AmbilDasbor(tanggal: s.tanggalIso, outlet: s.outlet));
});

final penyediaKelompokLaporan = NotifierProvider<PengaturKelompokLaporan, String>(PengaturKelompokLaporan.new);

class PengaturKelompokLaporan extends Notifier<String> {
  static const List<(String, String)> pilihan = [
    ('Produk', 'Produk'),
    ('Kategori', 'Kategori'),
    ('Kasir', 'Kasir'),
    ('Jam', 'Jam'),
    ('Kanal', 'Kanal'),
  ];

  @override
  String build() => 'Produk';

  void Atur(String kelompok) => state = kelompok;
}

final penyediaLaporan = FutureProvider.autoDispose<LaporanPenjualanPemilik>((ref) {
  final outlet = ref.watch(penyediaSaringan.select((s) => s.outlet));
  final r = ref.watch(penyediaRentangLaporan);
  final kelompok = ref.watch(penyediaKelompokLaporan);
  return _Jaga(
    ref,
    () => ref
        .read(penyediaKlien)
        .AmbilLaporanPenjualan(dari: r.dariIso, sampai: r.sampaiIso, kelompok: kelompok, outlet: outlet),
  );
});

/// OWN-05/09: layar Laporan menampilkan Penjualan (per kelompok), Laba rugi, atau Anti-fraud untuk rentang tanggal
/// terpilih, atau Stok (OWN-06: nilai persediaan, kritis, saldo, kartu stok).
enum ModeLaporan { Penjualan, UangKas, LabaRugi, AntiFraud, Stok }

class PengaturModeLaporan extends Notifier<ModeLaporan> {
  @override
  ModeLaporan build() => ModeLaporan.Penjualan;

  void Atur(ModeLaporan mode) => state = mode;
}

final penyediaModeLaporan = NotifierProvider<PengaturModeLaporan, ModeLaporan>(PengaturModeLaporan.new);

/// D-403: tab Stok di Laporan disembunyikan dari Aplikasi Owner (pemilik produk: tidak perlu menu stok). Kode cek stok
/// (OWN-06) dan endpoint tetap ada; ubah ke `true` untuk menampilkannya lagi. Persetujuan penyesuaian stok di tab
/// Persetujuan tidak terpengaruh.
final penyediaCekStokTampil = Provider<bool>((ref) => false);

/// Laba rugi untuk rentang tanggal terpilih (pembanding: periode sebelumnya yang sama panjang, dari server).
final penyediaLabaRugi = FutureProvider.autoDispose<LabaRugiPemilik>((ref) {
  final outlet = ref.watch(penyediaSaringan.select((s) => s.outlet));
  final r = ref.watch(penyediaRentangLaporan);
  return _Jaga(ref, () => ref.read(penyediaKlien).AmbilLabaRugi(dari: r.dariIso, sampai: r.sampaiIso, outlet: outlet));
});

/// D-255: uang masuk dan keluar untuk rentang tanggal laporan terpilih (pembanding yang adil dihitung server).
final penyediaUangKas = FutureProvider.autoDispose<UangKasPemilik>((ref) {
  final outlet = ref.watch(penyediaSaringan.select((s) => s.outlet));
  final r = ref.watch(penyediaRentangLaporan);
  return _Jaga(ref, () => ref.read(penyediaKlien).AmbilUangKas(dari: r.dariIso, sampai: r.sampaiIso, outlet: outlet));
});

/// D-255: kartu Beranda, selalu bulan berjalan sampai hari ini (tidak ikut rentang yang dipilih di Laporan), mengikuti
/// outlet terpilih. Kartu hanya tambahan, jadi galatnya (tanpa izin, di luar paket, offline) tidak ditampilkan.
final penyediaUangKasBulanIni = FutureProvider.autoDispose<UangKasPemilik>((ref) {
  final outlet = ref.watch(penyediaSaringan.select((s) => s.outlet));
  final sekarang = ref.read(penyediaJam)();
  final awal = RentangLaporan(
    dari: DateTime(sekarang.year, sekarang.month),
    sampai: DateTime(sekarang.year, sekarang.month, sekarang.day),
  );
  return _Jaga(
    ref,
    () => ref.read(penyediaKlien).AmbilUangKas(dari: awal.dariIso, sampai: awal.sampaiIso, outlet: outlet),
  );
});

/// Tab Bingkai yang sedang tampil, juga dipindah dari dalam layar (D-255, kartu Beranda membuka Laporan). Di luar widget
/// supaya tidak kembali ke Beranda setelah layar kunci menggantikan Bingkai. Masuk atau ganti usaha mulai dari Beranda.
class PengaturTab extends Notifier<int> {
  @override
  int build() {
    ref.watch(penyediaSesi.select((s) => s.tahap));
    return 0;
  }

  void Pilih(int tab) => state = tab;
}

final penyediaTab = NotifierProvider<PengaturTab, int>(PengaturTab.new);

/// Token push yang sudah diterima server pada sesi & usaha ini (null = belum), supaya membuka kunci tidak mendaftar ulang.
class PengaturTokenPush extends Notifier<String?> {
  @override
  String? build() {
    ref.watch(penyediaSesi.select((s) => s.tahap));
    return null;
  }

  void Catat(String token) => state = token;
}

final penyediaTokenPushTerdaftar = NotifierProvider<PengaturTokenPush, String?>(PengaturTokenPush.new);

final penyediaAntiFraud = FutureProvider.autoDispose<List<RisikoKasirPemilik>>((ref) {
  final outlet = ref.watch(penyediaSaringan.select((s) => s.outlet));
  final r = ref.watch(penyediaRentangLaporan);
  return _Jaga(ref, () => ref.read(penyediaKlien).AmbilAntiFraud(dari: r.dariIso, sampai: r.sampaiIso, outlet: outlet));
});

class PengaturCariStok extends Notifier<String> {
  @override
  String build() => '';

  void Atur(String kata) => state = kata;
}

final penyediaCariStok = NotifierProvider<PengaturCariStok, String>(PengaturCariStok.new);

/// OWN-06: cek stok mengikuti outlet terpilih di bilah saringan dan kata cari.
final penyediaStok = FutureProvider.autoDispose<StokPemilik>((ref) {
  final outlet = ref.watch(penyediaSaringan.select((s) => s.outlet));
  final cari = ref.watch(penyediaCariStok);
  return _Jaga(ref, () => ref.read(penyediaKlien).AmbilStok(outlet: outlet, cari: cari));
});

final penyediaShift = FutureProvider.autoDispose<List<ShiftPemilik>>((ref) {
  final s = ref.watch(penyediaSaringan);
  return _Jaga(ref, () => ref.read(penyediaKlien).AmbilShift(tanggal: s.tanggalIso, outlet: s.outlet));
});

final penyediaPerangkat = FutureProvider.autoDispose<List<PerangkatPemilik>>(
  (ref) => _Jaga(ref, () => ref.read(penyediaKlien).AmbilPerangkat()),
);

/// D-391: pengumuman pemilik yang aktif di layar kasir.
final penyediaPengumumanKasir = FutureProvider.autoDispose<List<PengumumanKasirPemilik>>(
  (ref) => _Jaga(ref, () => ref.read(penyediaKlien).AmbilPengumumanKasir()),
);

/// OWN-11: insight minggu lalu (null = belum ada penjualan untuk dibandingkan).
final penyediaInsight = FutureProvider.autoDispose<InsightMingguanPemilik?>(
  (ref) => _Jaga(ref, () => ref.read(penyediaKlien).AmbilInsight()),
);

/// OWN-10: pantau karyawan (kehadiran hari ini, komisi & target bulan berjalan).
final penyediaKaryawan = FutureProvider.autoDispose<PantauKaryawanPemilik>(
  (ref) => _Jaga(ref, () => ref.read(penyediaKlien).AmbilPantauKaryawan()),
);

/// P-10 PGL-18: versi terbaru/minimal Aplikasi Owner dan flag fitur tenant aktif. Dibaca ulang tiap 15 menit selama
/// sesi masuk (kill switch sampai tanpa menunggu aplikasi dibuka ulang). Gagal/offline/server lama = null: aplikasi
/// tetap jalan penuh (fail-open), karena kunci tanpa kabar dianggap hidup.
final penyediaKonfigurasiAplikasi = FutureProvider<KonfigurasiAplikasi?>((ref) async {
  if (ref.watch(penyediaSesi.select((s) => s.tahap)) != TahapSesi.Masuk) {
    return null;
  }
  final selang = ref.watch(penyediaSelangKonfigurasi);
  if (selang != null) {
    final pewaktu = Timer(selang, ref.invalidateSelf);
    ref.onDispose(pewaktu.cancel);
  }
  try {
    return await ref.read(penyediaKlien).AmbilKonfigurasiAplikasi();
  } on Object {
    return null;
  }
});

/// Selang baca ulang konfigurasi aplikasi. Null = tidak berulang (test: timer tidak boleh tertinggal).
final penyediaSelangKonfigurasi = Provider<Duration?>((ref) => const Duration(minutes: 15));

/// Flag fitur [kunci] (lihat `KunciFlagFitur`); belum ada kabar dari server = hidup.
bool CekFlagFitur(WidgetRef ref, String kunci) => ref.watch(penyediaKonfigurasiAplikasi).value?.CekFlag(kunci) ?? true;

/// P-10 PGL-19: pengumuman & jadwal pemeliharaan platform (dibaca saat Beranda dibuka & ditarik untuk menyegarkan).
final penyediaPengumuman = FutureProvider.autoDispose<List<PengumumanAplikasi>>(
  (ref) => _Jaga(ref, () => ref.read(penyediaKlien).AmbilPengumuman()),
);

/// P-09: tiket bantuan tenant aktif (Aplikasi Owner melihat semua tiket tenantnya) dan percakapan satu tiket.
final penyediaTiketBantuan = FutureProvider.autoDispose<List<TiketBantuan>>(
  (ref) => _Jaga(ref, () => ref.read(penyediaKlien).DaftarTiketBantuan()),
);

final penyediaDetailTiketBantuan = FutureProvider.autoDispose.family<TiketBantuan, String>(
  (ref, uuid) => _Jaga(ref, () => ref.read(penyediaKlien).AmbilTiketBantuan(uuid)),
);

final penyediaNotifikasi = FutureProvider.autoDispose<DaftarNotifikasiPemilik>(
  (ref) => _Jaga(ref, () => ref.read(penyediaKlien).AmbilNotifikasi()),
);

/// OWN-04: PO dan penyesuaian stok yang menunggu persetujuan.
final penyediaDokumenPersetujuan = FutureProvider.autoDispose<List<DokumenMenunggu>>((ref) async {
  // PGL-18: kill switch `pemilik.persetujuan-dokumen` mengosongkan daftar (kartu & lencana mengikuti) tanpa memanggil server.
  final hidup = ref.watch(penyediaKonfigurasiAplikasi).value?.CekFlag(KunciFlagFitur.pemilikPersetujuanDokumen) ?? true;
  if (!hidup) {
    return const <DokumenMenunggu>[];
  }
  return _Jaga(ref, () => ref.read(penyediaKlien).AmbilDokumenPersetujuan());
});

/// OWN-03 / X4: antrean persetujuan jarak jauh.
final penyediaPersetujuan = FutureProvider.autoDispose<List<PermintaanPersetujuanPos>>(
  (ref) => _Jaga(ref, () => ref.read(penyediaKlien).AmbilPersetujuan()),
);

/// Selang pantau antrean persetujuan saat aplikasi terbuka (belum ada push notification). Null = tidak memantau (test).
final penyediaSelangPantauPersetujuan = Provider<Duration?>((ref) => const Duration(seconds: 15));
