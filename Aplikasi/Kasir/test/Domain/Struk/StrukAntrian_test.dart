import 'package:adaptor_perangkat/AdaptorPerangkat.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Data/BasisData/BasisDataKasir.dart';
import 'package:kasir/Domain/Struk/IdentitasStruk.dart';
import 'package:kasir/Domain/Struk/PenyusunStrukPenjualan.dart';
import 'package:klien_api/KlienApi.dart';

/// D-362: blok nama pemesan | nomor antrian di struk bayar-dulu, bergaris tengah dan tinggi ganda, bisa dimatikan di
/// pengaturan struk back-office (per outlet).
void main() {
  BarisPenjualan Jual({String? antrian, String? nama, String kanal = 'MakanDiTempat'}) => BarisPenjualan(
    Uuid: '01KC8Z3V7Q2M4N6P8R0T2V4X6Z',
    Nomor: 'KS01-20261207-0042',
    UuidShift: 'S',
    UuidPengguna: 'P',
    NamaKasir: 'Rina Wulandari',
    Kanal: kanal,
    DibuatPada: DateTime(2026, 12, 7, 12, 35),
    TanggalBisnis: '2026-12-07',
    Status: 'Lunas',
    Subtotal: '46000.00',
    TotalDiskon: '0.00',
    BiayaLayanan: '0.00',
    BiayaKirim: '0.00',
    DiskonKirim: '0.00',
    TotalPajak: '0.00',
    Pembulatan: '0.00',
    TotalAkhir: '46000.00',
    TotalDibayar: '50000.00',
    Kembalian: '4000.00',
    NomorAntrian: antrian,
    NamaPemesan: nama,
  );

  List<BarisCetak> Susun({
    String? antrian = 'A-042',
    String? nama = 'Budi',
    bool tampil = true,
    String kanal = 'MakanDiTempat',
    bool fnb = true,
  }) {
    final identitas = IdentitasStruk(
      pengaturan: StrukPos(namaUsaha: 'Kopi Senja', tampilkanAntrian: tampil),
      namaUsaha: 'Kopi Senja',
      adaJenisPesanan: fnb,
    );
    final data = DataStrukPenjualan(
      penjualan: Jual(antrian: antrian, nama: nama, kanal: kanal),
      detail: const [],
      pembayaran: const [],
    );
    return TataLetakStruk.Susun(PenyusunStrukPenjualan.Susun(identitas, data), LebarKertas.Mm58);
  }

  List<BarisCetakTeks> Blok(List<BarisCetak> baris) =>
      baris.whereType<BarisCetakTeks>().where((b) => b.teks.contains('|')).toList();

  test('nama kiri | nomor kanan, tebal tinggi ganda, didahului garis, tanpa ANTRIAN besar lama', () {
    final baris = Susun();
    final blok = Blok(baris);
    expect(blok.map((b) => b.teks), [' BUDI          |     A-042']);
    expect(blok.single.tinggi && blok.single.tebal && !blok.single.besar, isTrue);
    final i = baris.indexOf(blok.single);
    expect((baris[i - 1] as BarisCetakTeks).teks, '-' * 32);
    expect(baris.whereType<BarisCetakTeks>().any((b) => b.teks.contains('ANTRIAN')), isFalse);
  });

  test('tanpa nama pemesan: kolom kiri kosong, nomor tetap', () {
    expect(Blok(Susun(nama: null)).single.teks, '${' ' * 15}|     A-042');
  });

  test('saklar dimatikan atau penjualan tanpa nomor antrian: blok tidak dicetak', () {
    expect(Blok(Susun(tampil: false)), isEmpty);
    expect(Blok(Susun(antrian: null)), isEmpty);
  });

  test('bawa pulang tercetak di struk outlet berjenis pesanan, juga tanpa nomor antrian. Toko tidak', () {
    Iterable<String> Teks(List<BarisCetak> baris) => baris.whereType<BarisCetakTeks>().map((b) => b.teks.trim());
    expect(Teks(Susun(kanal: 'BawaPulang')), contains('Bawa pulang'));
    expect(Teks(Susun(kanal: 'BawaPulang', antrian: null)), contains('Bawa pulang'));
    expect(Teks(Susun(kanal: 'BawaPulang', fnb: false)), isNot(contains('Bawa pulang')));
    expect(Teks(Susun()), contains('Makan di tempat'));
  });

  test('server lama tanpa TampilkanAntrian: tetap tercetak (kompatibel mundur)', () {
    expect(StrukPos.DariJson(const {'NamaUsaha': 'Kopi Senja'})!.tampilkanAntrian, isTrue);
    expect(StrukPos.DariJson(const {'TampilkanAntrian': false})!.tampilkanAntrian, isFalse);
  });
}
