import 'package:mesin_kasir/MesinKasir.dart';
import 'package:test/test.dart';

/// Aturan promo yang parameternya kosong (data server lama atau rusak) dihitung seperti `MesinPromo.php`: nilai kosong =
/// nol, dan tidak pernah menggagalkan hitungan keranjang.
void main() {
  HasilPromo Terapkan(JenisAksiPromo aksi) => const MesinPromo().Terapkan(
    DataKalkulasi(
      hargaTermasukPajak: false,
      baris: [DataBarisKalkulasi(jumlah: Kuantitas.DariBulat(3), hargaSatuan: Uang.DariBulat(10000))],
    ),
    [const BarisPromo(uuidProduk: 'A')],
    [DefinisiPromo(uuid: 'P', kode: 'P', aksi: aksi)],
    KonteksPromo(waktu: DateTime.utc(2026, 12, 25, 3), waktuLokal: DateTime(2026, 12, 25, 10)),
  );

  for (final aksi in JenisAksiPromo.values) {
    test('${aksi.name} tanpa parameter tidak melempar', () => Terapkan(aksi));
  }

  test('persen, jumlah, dan beli/gratis kosong = tanpa potongan', () {
    for (final aksi in [
      JenisAksiPromo.DiskonPersenItem,
      JenisAksiPromo.DiskonTetapItem,
      JenisAksiPromo.BeliXGratisY,
      JenisAksiPromo.DiskonPersenPesanan,
      JenisAksiPromo.DiskonTetapPesanan,
    ]) {
      expect(MesinPromo.HitungTotal(Terapkan(aksi).terpakai), Uang.Nol(), reason: aksi.name);
    }
  });
}
