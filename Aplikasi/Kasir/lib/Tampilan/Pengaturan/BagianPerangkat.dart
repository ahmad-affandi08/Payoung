import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../../Aplikasi/Penyedia.dart';
import '../../Aplikasi/VersiAplikasi.dart';
import '../../Data/RepositoriKasir.dart';
import '../Komponen/FormatWaktu.dart';
import 'BarisPengaturan.dart';

/// Pengaturan › Perangkat ini (D-301, D-367): identitas perangkat yang tercatat (kode, outlet, versi aplikasi, skema data
/// lokal) dan kapan data kasir terakhir diperbarui. Ganti kasir dan kunci layar pindah ke Kunci & PIN. Semua nilai dibaca
/// dari data lokal sehingga tetap tampil saat offline dan berguna saat menghubungi tim dukungan.
class BagianPerangkat extends ConsumerStatefulWidget {
  const BagianPerangkat({super.key});

  @override
  ConsumerState<BagianPerangkat> createState() => _BagianPerangkatState();
}

class _BagianPerangkatState extends ConsumerState<BagianPerangkat> {
  bool _memperbarui = false;
  String? _pesanData;

  Future<void> _PerbaruiData() async {
    setState(() {
      _memperbarui = true;
      _pesanData = null;
    });
    await ref.read(penyediaSesi.notifier).SegarkanData();
    if (!mounted) {
      return;
    }
    final koneksi = ref.read(penyediaKoneksi);
    setState(() {
      _memperbarui = false;
      _pesanData = koneksi == StatusKoneksi.Offline
          ? 'Belum tersambung ke server. Data kasir terakhir tetap dipakai.'
          : 'Data kasir sudah diperbarui.';
    });
  }

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final identitas = ref.watch(penyediaIdentitas).value;
    final pengaturan = ref.watch(penyediaPengaturanSinkron).value ?? const <String, String>{};
    final diperbarui = DateTime.tryParse(pengaturan[KunciPengaturan.dataAwalPada] ?? '')?.toLocal();
    final skema = ref.watch(penyediaBasisData).schemaVersion;
    final platform = ref.watch(penyediaPlatform);

    Widget Nilai(String nilai, {Key? kunci}) => Text(
      nilai,
      key: kunci,
      textAlign: TextAlign.right,
      style: teks.bodyMedium?.copyWith(fontWeight: FontWeight.w700),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        KelompokPengaturan(
          judul: 'Identitas',
          anak: [
            BarisPengaturan(
              judul: 'Kode perangkat',
              kontrol: Nilai(
                (identitas?.perangkat ?? '').isEmpty ? '-' : identitas!.perangkat,
                kunci: const ValueKey('KodePerangkat'),
              ),
            ),
            BarisPengaturan(
              judul: 'Outlet',
              kontrol: Nilai((identitas?.outlet ?? '').isEmpty ? '-' : identitas!.outlet),
            ),
            BarisPengaturan(judul: 'Platform', kontrol: Nilai(platform)),
            BarisPengaturan(
              judul: 'Versi aplikasi',
              kontrol: Nilai(VersiAplikasi.lengkap, kunci: const ValueKey('VersiAplikasi')),
            ),
            BarisPengaturan(judul: 'Skema data lokal', kontrol: Nilai('$skema')),
          ],
        ),
        KelompokPengaturan(
          judul: 'Data kasir',
          anak: [
            BarisPengaturan(
              judul: 'Terakhir diperbarui',
              keterangan: 'Daftar kasir, PIN offline, produk, dan kategori kas dari back-office.',
              kontrol: Nilai(
                diperbarui == null ? 'Belum pernah' : FormatWaktu.FormatTanggalJam(diperbarui),
                kunci: const ValueKey('DataDiperbarui'),
              ),
              bawah: Wrap(
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: TokenJarak.jarak12,
                runSpacing: TokenJarak.jarak8,
                children: [
                  SizedBox(
                    height: TokenJarak.targetSentuh,
                    child: OutlinedButton(
                      onPressed: _memperbarui ? null : _PerbaruiData,
                      child: Text(_memperbarui ? 'Memperbarui…' : 'Perbarui data kasir'),
                    ),
                  ),
                  if (_pesanData != null)
                    Text(_pesanData!, style: teks.bodyMedium?.copyWith(color: warna.teksSekunder)),
                ],
              ),
            ),
          ],
        ),
      ],
    );
  }
}
