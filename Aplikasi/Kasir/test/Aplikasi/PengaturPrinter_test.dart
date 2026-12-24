import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:kasir/Aplikasi/Penyedia.dart';
import 'package:kasir/Data/RepositoriKasir.dart';

import '../Pendukung/LingkunganUji.dart';

void main() {
  test('dua cetakan bersamaan: printer tetap Mencetak sampai cetakan terakhir selesai', () async {
    final u = LingkunganUji.Buat();
    addTearDown(u.Tutup);
    await u.SiapkanAktif();
    final wadah = ProviderContainer(
      overrides: [penyediaRepositori.overrideWithValue(u.repositori), penyediaLayananStruk.overrideWithValue(u.struk)],
    );
    addTearDown(wadah.dispose);
    final printer = wadah.read(penyediaPrinter.notifier);
    await u.repositori.AmbilPengaturan(KunciPengaturan.uuidOutlet);

    final (satu, dua) = (Completer<void>(), Completer<void>());
    final cetakSatu = printer.CetakDokumen((_) => satu.future);
    final cetakDua = printer.CetakDokumen((_) => dua.future);
    satu.complete();
    await cetakSatu;
    expect(wadah.read(penyediaPrinter).keadaan, KeadaanPrinter.Mencetak);
    dua.complete();
    await cetakDua;
    expect(wadah.read(penyediaPrinter).keadaan, KeadaanPrinter.BelumDiatur);
  });
}
