import 'package:klien_api/KlienApi.dart';

import '../GalatKasir.dart';

/// D-422: pemasok yang masih berhutang di outlet, dibaca dari server saat kasir membuka kas keluar "Bayar hutang
/// pemasok dari uang laci". Perlu online karena sisa hutangnya milik server (back-office dan kasir lain ikut mengubahnya).
class LayananHutangPemasok {
  LayananHutangPemasok({required this.klien});

  final KlienPos klien;

  Future<List<HutangPemasokPos>> Ambil() async {
    try {
      return await klien.AmbilHutangPemasok();
    } on GalatJaringan {
      throw const GalatKasir(
        'PerluOnline',
        'Daftar hutang pemasok perlu koneksi internet. Coba lagi saat perangkat online.',
      );
    } on GalatApi catch (galat) {
      throw GalatKasir(galat.kode, galat.pesan);
    }
  }
}
