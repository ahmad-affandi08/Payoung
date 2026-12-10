import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:klien_api/KlienApi.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/Penyedia.dart';
import '../Data/KlienPemilik.dart';
import 'FormatTampilan.dart';
import 'KeadaanData.dart';
import 'Komponen/KomponenModern.dart';

/// D-391: pemilik mengirim pengumuman ke layar kasir semua outlet (banner di atas Ruang Kerja kasir) dan mencabutnya.
/// Kasir menerimanya saat konfigurasi aplikasinya dibaca ulang (sekitar 15 menit), jadi bukan untuk hal yang mendesak
/// detik ini.
class LayarPengumumanKasir extends ConsumerStatefulWidget {
  const LayarPengumumanKasir({super.key});

  @override
  ConsumerState<LayarPengumumanKasir> createState() => _KeadaanLayarPengumumanKasir();
}

class _KeadaanLayarPengumumanKasir extends ConsumerState<LayarPengumumanKasir> {
  final _judul = TextEditingController();
  final _isi = TextEditingController();
  int _lamaHari = 1;
  bool _mengirim = false;

  @override
  void dispose() {
    _judul.dispose();
    _isi.dispose();
    super.dispose();
  }

  void _Pesan(String teks) => ScaffoldMessenger.maybeOf(context)?.showSnackBar(SnackBar(content: Text(teks)));

  Future<void> _Jalankan(Future<void> Function() kerja, String berhasil) async {
    try {
      await kerja();
      ref.invalidate(penyediaPengumumanKasir);
      _Pesan(berhasil);
    } on GalatApi catch (galat) {
      _Pesan(galat.pesan);
    } on GalatJaringan {
      _Pesan('Tidak tersambung ke server. Coba lagi.');
    }
  }

  Future<void> _Kirim() async {
    final judul = _judul.text.trim();
    final isi = _isi.text.trim();
    if (judul.isEmpty || isi.isEmpty || _mengirim) return;
    setState(() => _mengirim = true);
    await _Jalankan(
      () => ref.read(penyediaKlien).KirimPengumumanKasir(judul: judul, isi: isi, lamaHari: _lamaHari),
      'Pengumuman dikirim ke kasir.',
    );
    if (!mounted) return;
    setState(() => _mengirim = false);
    if (!ref.read(penyediaPengumumanKasir).hasError) {
      _judul.clear();
      _isi.clear();
    }
  }

  Future<void> _Cabut(PengumumanKasirPemilik p) async {
    final yakin = await showDialog<bool>(
      context: context,
      builder: (konteks) => AlertDialog(
        title: Text('Cabut "${p.judul}"?'),
        content: const Text('Pengumuman ini hilang dari layar kasir saat kasir memperbarui datanya.'),
        actions: [
          TextButton(onPressed: () => Navigator.of(konteks).pop(false), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.of(konteks).pop(true), child: const Text('Ya, cabut')),
        ],
      ),
    );
    if (yakin != true || !mounted) return;
    await _Jalankan(() => ref.read(penyediaKlien).CabutPengumumanKasir(p.uuid), 'Pengumuman dicabut.');
  }

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    return RefreshIndicator(
      onRefresh: () => ref.refresh(penyediaPengumumanKasir.future),
      child: ListView(
        padding: const EdgeInsets.all(TokenJarak.jarak16),
        physics: const AlwaysScrollableScrollPhysics(),
        children: [
          KartuModern(
            anak: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text('Pengumuman baru', style: teks.titleSmall),
                const SizedBox(height: TokenJarak.jarak12),
                TextField(
                  controller: _judul,
                  maxLength: 80,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(labelText: 'Judul'),
                  onChanged: (_) => setState(() {}),
                ),
                TextField(
                  controller: _isi,
                  maxLength: 500,
                  minLines: 3,
                  maxLines: 6,
                  decoration: const InputDecoration(labelText: 'Isi pesan'),
                  onChanged: (_) => setState(() {}),
                ),
                const SizedBox(height: TokenJarak.jarak8),
                DropdownButtonFormField<int>(
                  initialValue: _lamaHari,
                  decoration: const InputDecoration(labelText: 'Tampil selama'),
                  items: const [
                    DropdownMenuItem(value: 1, child: Text('1 hari')),
                    DropdownMenuItem(value: 3, child: Text('3 hari')),
                    DropdownMenuItem(value: 7, child: Text('7 hari')),
                  ],
                  onChanged: (nilai) => setState(() => _lamaHari = nilai ?? 1),
                ),
                const SizedBox(height: TokenJarak.jarak16),
                FilledButton.icon(
                  onPressed: _mengirim || _judul.text.trim().isEmpty || _isi.text.trim().isEmpty
                      ? null
                      : () => unawaited(_Kirim()),
                  icon: const Icon(Icons.campaign_outlined),
                  label: Text(_mengirim ? 'Mengirim...' : 'Kirim ke semua kasir'),
                ),
              ],
            ),
          ),
          const SizedBox(height: TokenJarak.jarak16),
          Text('Sedang tampil di kasir', style: teks.titleSmall),
          const SizedBox(height: TokenJarak.jarak8),
          KeadaanData(
            nilai: ref.watch(penyediaPengumumanKasir),
            saatCobaLagi: () => ref.invalidate(penyediaPengumumanKasir),
            isi: (daftar) => daftar.isEmpty
                ? const KartuModern(
                    anak: KeadaanKosong(
                      ikon: Icons.campaign_outlined,
                      judul: 'Belum ada pengumuman aktif.',
                      keterangan: 'Pesan yang Anda kirim muncul di sini sampai masa tampilnya habis.',
                      ringkas: true,
                    ),
                  )
                : KartuModern(
                    padding: EdgeInsets.zero,
                    anak: Column(
                      children: [
                        for (final (i, p) in daftar.indexed) ...[
                          if (i > 0) Divider(height: 1, color: warna.garis),
                          ListTile(
                            title: Text(p.judul),
                            subtitle: Text(
                              [
                                p.isi,
                                if (p.tampilSampai != null) 'sampai ${FormatTampilan.TanggalJam(p.tampilSampai!)}',
                              ].join(' | '),
                            ),
                            trailing: IconButton(
                              tooltip: 'Cabut pengumuman',
                              icon: const Icon(Icons.delete_outline),
                              onPressed: () => unawaited(_Cabut(p)),
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
          ),
        ],
      ),
    );
  }
}
