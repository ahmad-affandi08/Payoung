import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mesin_kasir/MesinKasir.dart' show Uang;
import 'package:klien_api/KlienApi.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/Penyedia.dart';
import '../Domain/GalatKasir.dart';

/// D-422: pilihan pemasok pada kas keluar "Bayar hutang pemasok dari uang laci". Daftar dibaca dari server (pemasok yang
/// masih berhutang di outlet, beserta sisanya) karena sisa hutang bisa berubah dari back-office. Kasir memilih pemasok,
/// mengisi jumlah di atas, server melunasi faktur terlamanya.
class BagianBayarHutangPemasok extends ConsumerStatefulWidget {
  const BagianBayarHutangPemasok({super.key, required this.terpilih, required this.saatDipilih, this.nonaktif = false});

  final HutangPemasokPos? terpilih;
  final ValueChanged<HutangPemasokPos> saatDipilih;
  final bool nonaktif;

  @override
  ConsumerState<BagianBayarHutangPemasok> createState() => _BagianBayarHutangPemasokState();
}

class _BagianBayarHutangPemasokState extends ConsumerState<BagianBayarHutangPemasok> {
  late Future<List<HutangPemasokPos>> _daftar = ref.read(penyediaLayananHutangPemasok).Ambil();

  void _Muat() => setState(() => _daftar = ref.read(penyediaLayananHutangPemasok).Ambil());

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;

    return FutureBuilder<List<HutangPemasokPos>>(
      future: _daftar,
      builder: (context, hasil) {
        if (hasil.connectionState != ConnectionState.done) {
          return const LinearProgressIndicator();
        }
        if (hasil.hasError) {
          final pesan = hasil.error is GalatKasir
              ? (hasil.error! as GalatKasir).pesan
              : 'Daftar pemasok belum bisa dimuat.';
          return Row(
            children: [
              Expanded(child: Text(pesan)),
              OutlinedButton.icon(onPressed: _Muat, icon: const Icon(Icons.refresh), label: const Text('Coba lagi')),
            ],
          );
        }
        final daftar = hasil.data ?? const <HutangPemasokPos>[];
        if (daftar.isEmpty) {
          return const Text('Tidak ada pemasok yang masih berhutang di outlet ini.');
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Pemasok yang dibayar', style: teks.titleSmall),
            const SizedBox(height: TokenJarak.jarak8),
            ConstrainedBox(
              constraints: const BoxConstraints(maxHeight: 240),
              child: ListView(
                shrinkWrap: true,
                children: [
                  for (final p in daftar)
                    ListTile(
                      dense: true,
                      selected: widget.terpilih?.uuid == p.uuid,
                      leading: Icon(
                        widget.terpilih?.uuid == p.uuid ? Icons.radio_button_checked : Icons.radio_button_off,
                      ),
                      title: Text(p.nama),
                      subtitle: Text('Hutang ${Uang.Dari(p.sisaHutang).FormatRupiah()}'),
                      onTap: widget.nonaktif ? null : () => widget.saatDipilih(p),
                    ),
                ],
              ),
            ),
          ],
        );
      },
    );
  }
}
