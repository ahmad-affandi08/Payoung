import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../../Aplikasi/Penyedia.dart';
import '../../Domain/Perangkat/NotifikasiBank.dart';

/// Pengaturan deteksi dana masuk QRIS statis (BR-08.9, D-355): izin akses notifikasi Android dan aplikasi bank yang
/// dibaca. Aplikasi bank harus terpasang dan masuk di perangkat kasir ini.
class BagianDeteksiQris extends ConsumerStatefulWidget {
  const BagianDeteksiQris({super.key});

  @override
  ConsumerState<BagianDeteksiQris> createState() => _BagianDeteksiQrisState();
}

class _BagianDeteksiQrisState extends ConsumerState<BagianDeteksiQris> with WidgetsBindingObserver {
  bool? _izin;
  List<AplikasiNotifikasi> _terbaru = const [];
  Map<String, AplikasiNotifikasi> _dipilih = const {};

  SumberNotifikasiBank get _sumber => ref.read(penyediaSumberNotifikasiBank);

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    unawaited(_Muat());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  /// Kembali dari layar izin Android: periksa ulang izinnya.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      unawaited(_Muat());
    }
  }

  Future<void> _Muat() async {
    final izin = await _sumber.CekIzin();
    final terbaru = await _sumber.AmbilAplikasiTerbaru();
    final dipilih = await _sumber.AmbilDipilih();
    if (!mounted) {
      return;
    }
    setState(() {
      _izin = izin;
      _terbaru = terbaru;
      _dipilih = {for (final a in dipilih) a.paket: a};
    });
  }

  Future<void> _Ubah(AplikasiNotifikasi aplikasi, bool pilih) async {
    final baru = {..._dipilih};
    pilih ? baru[aplikasi.paket] = aplikasi : baru.remove(aplikasi.paket);
    setState(() => _dipilih = baru);
    await _sumber.AturDipilih(baru.keys.toSet());
  }

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final izin = _izin;
    if (izin == null) {
      return const SizedBox(height: 48, child: Center(child: CircularProgressIndicator()));
    }
    final daftar = {for (final a in _terbaru) a.paket: a, ..._dipilih}.values.toList();
    return Column(
      key: const ValueKey('DeteksiQris'),
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Icon(
              izin ? Icons.check_circle_outline : Icons.error_outline,
              size: 20,
              color: izin ? warna.sukses : warna.peringatan,
            ),
            const SizedBox(width: TokenJarak.jarak8),
            Expanded(child: Text(izin ? 'Akses notifikasi sudah diizinkan.' : 'Akses notifikasi belum diizinkan.')),
            if (!izin)
              OutlinedButton(
                key: const ValueKey('BukaIzinNotifikasi'),
                onPressed: () => unawaited(_sumber.BukaPengaturanIzin()),
                child: const Text('Beri izin'),
              ),
          ],
        ),
        const SizedBox(height: TokenJarak.jarak12),
        Text('Aplikasi bank yang dibaca', style: teks.titleSmall),
        const SizedBox(height: TokenJarak.jarak4),
        if (daftar.isEmpty)
          Text(
            'Belum ada aplikasi. Setelah izin diberikan, lakukan satu pembayaran uji ke QRIS toko supaya aplikasi bank '
            'muncul di sini.',
            style: teks.bodySmall,
          )
        else
          for (final aplikasi in daftar)
            Material(
              type: MaterialType.transparency,
              child: CheckboxListTile(
                key: ValueKey('AplikasiBank-${aplikasi.paket}'),
                contentPadding: EdgeInsets.zero,
                controlAffinity: ListTileControlAffinity.leading,
                value: _dipilih.containsKey(aplikasi.paket),
                onChanged: (v) => unawaited(_Ubah(aplikasi, v ?? false)),
                title: Text(aplikasi.nama),
                subtitle: aplikasi.nama == aplikasi.paket ? null : Text(aplikasi.paket, style: teks.bodySmall),
              ),
            ),
        const SizedBox(height: TokenJarak.jarak8),
        Text(
          'Dicocokkan dari nominal dan waktu saja, jadi aman untuk satu kasir. Bila ada dua dana bernominal sama, '
          'kasir tetap mencentang sendiri. Matikan penghemat baterai untuk aplikasi bank agar notifikasinya tidak telat.',
          style: teks.bodySmall,
        ),
      ],
    );
  }
}
