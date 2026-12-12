import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../../Aplikasi/Penyedia.dart';
import '../../Domain/Dapur/LayananTiketDapur.dart';
import '../../Domain/Katalog/KatalogLokal.dart';

/// D-405: cetak ulang tiket dapur, bar, dan checker dari detail transaksi di Riwayat. Dinamis: tombol sebuah stasiun
/// hanya muncul bila ada menu di transaksi itu yang diarahkan ke sana dan printernya sudah disimpan di Pengaturan;
/// checker hanya bila printernya tersimpan dan ada menu yang diarahkan ke stasiun mana pun. Tanpa satu pun tujuan
/// (atau transaksi dibatalkan) seluruh bagian ini tidak tampil. Tiket bertanda "CETAK ULANG".
class BagianCetakUlangTiket extends ConsumerStatefulWidget {
  const BagianCetakUlangTiket({super.key, required this.uuidPenjualan});

  final String uuidPenjualan;

  @override
  ConsumerState<BagianCetakUlangTiket> createState() => _BagianCetakUlangTiketState();
}

class _BagianCetakUlangTiketState extends ConsumerState<BagianCetakUlangTiket> {
  static const String _kunciSemua = '#semua';

  late Future<List<TujuanTiketDapur>> _tujuan = _Muat();
  String? _mencetak;

  @override
  void didUpdateWidget(BagianCetakUlangTiket lama) {
    super.didUpdateWidget(lama);
    if (lama.uuidPenjualan != widget.uuidPenjualan) {
      _tujuan = _Muat();
    }
  }

  Future<List<TujuanTiketDapur>> _Muat() async {
    final katalog = await ref.read(penyediaKatalog.future);
    return ref.read(penyediaLayananTiketDapur).HitungTujuanPenjualan(widget.uuidPenjualan, katalog: katalog);
  }

  Future<void> _Cetak(Set<String>? hanya, String kunci) async {
    setState(() => _mencetak = kunci);
    String pesan;
    try {
      final hasil = await ref
          .read(penyediaLayananTiketDapur)
          .CetakPenjualan(
            widget.uuidPenjualan,
            katalog: ref.read(penyediaKatalog).value ?? KatalogLokal.kosong,
            cetakUlang: true,
            hanya: hanya,
          );
      final gagal = hasil.where((h) => h.galat != null).toList();
      pesan = hasil.isEmpty
          ? 'Tidak ada tiket yang bisa dicetak. Cek printer dan stasiun di Pengaturan.'
          : gagal.isNotEmpty
          ? 'Tiket ${gagal.map((g) => g.stasiun.nama).join(', ')} gagal dicetak: ${gagal.first.galat}'
          : 'Tiket ${hasil.map((h) => h.stasiun.nama).join(', ')} dicetak ulang.';
    } on Object catch (galat) {
      pesan = 'Tiket gagal dicetak: $galat';
    }
    if (!mounted) {
      return;
    }
    setState(() => _mencetak = null);
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(pesan)));
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<List<TujuanTiketDapur>>(
    future: _tujuan,
    builder: (context, snapshot) {
      final tujuan = snapshot.data ?? const <TujuanTiketDapur>[];
      if (tujuan.isEmpty) {
        return const SizedBox.shrink();
      }
      final teks = Theme.of(context).textTheme;
      final sibuk = _mencetak != null;
      return Padding(
        key: const ValueKey('CetakUlangTiket'),
        padding: const EdgeInsets.only(top: TokenJarak.jarak12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('Tiket pesanan', style: teks.titleSmall),
            const SizedBox(height: TokenJarak.jarak8),
            Wrap(
              spacing: TokenJarak.jarak8,
              runSpacing: TokenJarak.jarak8,
              children: [
                for (final t in tujuan)
                  SizedBox(
                    height: TokenJarak.targetSentuh,
                    child: OutlinedButton.icon(
                      key: ValueKey('CetakTiket-${t.stasiun.nama}'),
                      onPressed: sibuk ? null : () => _Cetak({t.stasiun.uuid}, t.stasiun.uuid),
                      icon: Icon(t.stasiun.salinan ? Icons.fact_check_outlined : Icons.soup_kitchen_outlined),
                      label: Text(
                        _mencetak == t.stasiun.uuid ? 'Mencetak…' : '${t.stasiun.nama} | ${t.jumlahBaris} menu',
                      ),
                    ),
                  ),
              ],
            ),
            if (tujuan.length > 1) ...[
              const SizedBox(height: TokenJarak.jarak8),
              SizedBox(
                height: TokenJarak.targetSentuh,
                child: OutlinedButton.icon(
                  key: const ValueKey('CetakSemuaTiket'),
                  onPressed: sibuk ? null : () => _Cetak(null, _kunciSemua),
                  icon: const Icon(Icons.print_outlined),
                  label: Text(_mencetak == _kunciSemua ? 'Mencetak…' : 'Cetak ulang semua tiket'),
                ),
              ),
            ],
          ],
        ),
      );
    },
  );
}
