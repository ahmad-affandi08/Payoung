import '../Nilai/Uang.dart';

/// Satu notifikasi dari aplikasi bank/merchant yang dipilih pemilik di perangkat kasir (BR-08.9, D-355). Hanya
/// notifikasi aplikasi pilihan yang sampai ke sini; teksnya tidak disimpan dan tidak dikirim ke server.
class NotifikasiBank {
  const NotifikasiBank({required this.paket, required this.judul, required this.teks, required this.waktu});

  /// Nama paket Android aplikasi pengirim (ditetapkan sistem, tidak bisa dipalsukan aplikasi lain).
  final String paket;
  final String judul;
  final String teks;
  final DateTime waktu;

  /// Pengenal satu notifikasi: satu notifikasi hanya boleh mengonfirmasi satu pembayaran.
  String get kunci => '$paket@${waktu.millisecondsSinceEpoch}@${'$judul|$teks'.hashCode}';
}

/// Mengenali "dana masuk" QRIS statis dari notifikasi aplikasi bank (BR-08.9, D-355). Pencocokan hanya berdasarkan
/// nominal persis dan waktu (tanpa angka unik), jadi aman untuk outlet satu kasir. Bila ada lebih dari satu kandidat,
/// kasir memastikan sendiri.
abstract final class PengenalDanaMasuk {
  /// Kata yang menandai uang keluar atau transaksi tidak jadi: notifikasi seperti ini tidak pernah dianggap dana masuk.
  static const List<String> _kataKeluar = [
    'keluar',
    'transfer ke',
    'kirim ke',
    'dikirim',
    'tarik tunai',
    'penarikan',
    'didebet',
    'didebit',
    'tagihan',
    'gagal',
    'ditolak',
    'dibatalkan',
    'batal',
    'refund',
    'pengembalian',
    'top up',
    'topup',
  ];

  /// Notifikasi dana masuk biasanya memuat salah satu kata ini.
  static const List<String> _kataMasuk = [
    'masuk',
    'diterima',
    'menerima',
    'terima',
    'berhasil',
    'sukses',
    'qris',
    'pembayaran',
    'dibayar',
  ];

  static final RegExp _polaNominal = RegExp(r'(?:rp|idr)\.?\s*([0-9][0-9.,]*)', caseSensitive: false);

  /// Nominal dana masuk dari judul + isi notifikasi, atau null bila bukan notifikasi dana masuk atau tanpa nominal.
  static Uang? UraiNominal(String judul, String teks) {
    final gabung = '$judul $teks'.toLowerCase();
    if (_kataKeluar.any(gabung.contains) || !_kataMasuk.any(gabung.contains)) {
      return null;
    }
    final cocok = _polaNominal.firstMatch('$judul $teks');
    if (cocok == null) {
      return null;
    }
    return _UraiAngka(cocok.group(1)!);
  }

  /// "25.000", "25.000,00", "25,000.00", "1.250.500" → rupiah. Pemisah terakhir yang diikuti tepat dua digit = sen.
  static Uang? _UraiAngka(String mentah) {
    final angka = mentah.replaceAll(RegExp(r'[.,]+$'), '');
    final sen = RegExp(r'[.,](\d{2})$').firstMatch(angka);
    final bulat = (sen == null ? angka : angka.substring(0, sen.start)).replaceAll(RegExp('[.,]'), '');
    if (bulat.isEmpty) {
      return null;
    }
    final nilai = Uang.Dari(sen == null ? bulat : '$bulat.${sen.group(1)}');
    return nilai.Bandingkan(Uang.Nol()) > 0 ? nilai : null;
  }

  /// Notifikasi dana masuk bernominal persis [nominal] yang datang sejak [sejak] (saat QRIS ditampilkan) dan belum
  /// dipakai pembayaran lain. Urut dari yang paling baru.
  static List<NotifikasiBank> Cocokkan({
    required Uang nominal,
    required DateTime sejak,
    required Iterable<NotifikasiBank> daftar,
    Set<String> terpakai = const {},
  }) => [
    for (final n in daftar)
      if (!n.waktu.isBefore(sejak) &&
          !terpakai.contains(n.kunci) &&
          UraiNominal(n.judul, n.teks)?.Bandingkan(nominal) == 0)
        n,
  ]..sort((a, b) => b.waktu.compareTo(a.waktu));
}
