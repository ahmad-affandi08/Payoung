import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:klien_api/KlienApi.dart' show KunciFlagFitur;
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/Penyedia.dart';
import 'FormatTampilan.dart';
import 'Komponen/KomponenModern.dart';

/// OWN-11: kartu "Minggu lalu" di Beranda (D-391): penjualan bersih dibanding minggu sebelumnya, transaksi, hari
/// teramai, dan tiga produk terlaris. Rincian naik/turun dan saran restock lengkap tetap di pesan WhatsApp Senin dan
/// dashboard. Tersembunyi bila flag mati, belum termuat, atau belum ada penjualan untuk dibandingkan.
class KartuInsight extends ConsumerWidget {
  const KartuInsight({super.key});

  /// Persen perubahan dari server ("12.5") ke tampilan "+12,5%"; null bila minggu sebelumnya nol.
  static String? Persen(String? nilai) {
    if (nilai == null) return null;
    final teks = nilai.replaceAll('.', ',');
    return nilai.startsWith('-') ? '$teks%' : '+$teks%';
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!CekFlagFitur(ref, KunciFlagFitur.pemilikInsight)) return const SizedBox.shrink();
    final d = ref.watch(penyediaInsight).value;
    if (d == null) return const SizedBox.shrink();
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final persen = Persen(d.persenPerubahan);
    final naik = d.persenPerubahan != null && !d.persenPerubahan!.startsWith('-');
    String Tanggal(String iso) => FormatTampilan.Tanggal(DateTime.parse(iso));
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const SizedBox(height: TokenJarak.jarak16),
        Text('Minggu lalu', style: teks.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
        const SizedBox(height: TokenJarak.jarak8),
        KartuModern(
          anak: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                '${Tanggal(d.dari)} – ${Tanggal(d.sampai)}',
                style: teks.bodySmall?.copyWith(color: warna.teksSekunder),
              ),
              Text(FormatTampilan.Rupiah(d.bersih), style: teks.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
              Row(
                children: [
                  if (persen != null)
                    Icon(
                      naik ? Icons.trending_up : Icons.trending_down,
                      size: 18,
                      color: naik ? warna.sukses : warna.bahaya,
                    ),
                  const SizedBox(width: TokenJarak.jarak4),
                  Expanded(
                    child: Text(
                      persen == null
                          ? 'Minggu sebelumnya ${FormatTampilan.Rupiah(d.bersihSebelumnya)}'
                          : '$persen dari minggu sebelumnya (${FormatTampilan.Rupiah(d.bersihSebelumnya)})',
                      style: teks.bodyMedium?.copyWith(color: warna.teksSekunder),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: TokenJarak.jarak8),
              Text(
                [
                  '${d.jumlahTransaksi} transaksi, rata-rata ${FormatTampilan.Rupiah(d.rataTransaksi)}',
                  if (d.hariTeramai != null)
                    'teramai ${Tanggal(d.hariTeramai!.tanggal)} (${FormatTampilan.Rupiah(d.hariTeramai!.bersih)})',
                ].join(' | '),
                style: teks.bodyMedium,
              ),
              if (d.terlaris.isNotEmpty) ...[
                const SizedBox(height: TokenJarak.jarak12),
                Text('Terlaris', style: teks.titleSmall),
                for (final p in d.terlaris.take(3))
                  Padding(
                    padding: const EdgeInsets.only(top: TokenJarak.jarak4),
                    child: Row(
                      children: [
                        Expanded(child: Text('${p.nama} | ${FormatTampilan.Jumlah(p.qty)} terjual')),
                        Text(FormatTampilan.Rupiah(p.bersih), style: teks.titleSmall),
                      ],
                    ),
                  ),
              ],
              if (d.restock.isNotEmpty) ...[
                const SizedBox(height: TokenJarak.jarak12),
                Row(
                  children: [
                    Icon(Icons.inventory_2_outlined, size: 18, color: warna.peringatan),
                    const SizedBox(width: TokenJarak.jarak8),
                    Expanded(child: Text('${d.restock.length} produk perlu segera di-restock')),
                  ],
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }
}
