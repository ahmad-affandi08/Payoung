import 'package:flutter/material.dart';
import 'package:sistem_desain/SistemDesain.dart';

import 'BarisPengaturan.dart';
import 'KategoriPengaturan.dart';

/// Lencana status singkat di baris kategori (misal "Siap", "Cek"). Teks selalu tampil, warna hanya penegas.
typedef LencanaKategori = ({String teks, NadaStatus nada});

/// Daftar kategori Pengaturan (D-367, gaya Majoo): kotak "N hal perlu dicek" di atas (hanya bila ada), lalu kategori
/// dikelompokkan Saat berjualan, Kasir, Perangkat dalam kartu bergaris. Di layar lebar menjadi kolom kiri dengan
/// kategori aktif bernada merek; di HP menjadi daftar penuh. Baris kategori memakai [ValueKey] `Kategori-{nama}`.
class DaftarKategoriPengaturan extends StatelessWidget {
  const DaftarKategoriPengaturan({
    super.key,
    required this.aktif,
    required this.saatPilih,
    required this.tersedia,
    this.lencana = const {},
    this.nilai = const {},
    this.perluDicek = const [],
    this.saatBukaPerluDicek,
  });

  /// Kategori yang sedang dibuka (null di HP saat daftar belum memilih apa pun).
  final KategoriPengaturan? aktif;
  final ValueChanged<KategoriPengaturan> saatPilih;

  /// Kategori yang tampil di perangkat ini (misal Pembayaran QRIS hanya di Android).
  final List<KategoriPengaturan> tersedia;
  final Map<KategoriPengaturan, LencanaKategori> lencana;

  /// Nilai singkat di kanan baris (misal Mode latihan "Mati").
  final Map<KategoriPengaturan, String> nilai;

  /// Judul hal yang perlu dicek (dari kesiapan perangkat). Kosong = kotak tidak tampil.
  final List<String> perluDicek;
  final VoidCallback? saatBukaPerluDicek;

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (perluDicek.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(bottom: TokenJarak.jarak16),
            child: Material(
              color: warna.peringatan.withValues(alpha: 0.08),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
                side: BorderSide(color: warna.peringatan.withValues(alpha: 0.35)),
              ),
              child: InkWell(
                key: const ValueKey('PerluDicek'),
                borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
                onTap: saatBukaPerluDicek,
                child: Padding(
                  padding: const EdgeInsets.all(TokenJarak.jarak12),
                  child: Row(
                    children: [
                      Icon(Icons.error_outline, color: warna.peringatan),
                      const SizedBox(width: TokenJarak.jarak12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${perluDicek.length} hal perlu dicek',
                              style: teks.titleSmall?.copyWith(fontWeight: FontWeight.w700),
                            ),
                            Text(
                              perluDicek.join(' | '),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: teks.bodySmall?.copyWith(color: warna.teksSekunder),
                            ),
                          ],
                        ),
                      ),
                      Icon(Icons.chevron_right, color: warna.teksSekunder),
                    ],
                  ),
                ),
              ),
            ),
          ),
        for (final grup in GrupPengaturan.values)
          if (tersedia.any((k) => k.grup == grup))
            KelompokPengaturan(
              judul: grup.label,
              anak: [for (final kategori in tersedia.where((k) => k.grup == grup)) _Baris(kategori, warna, teks)],
            ),
      ],
    );
  }

  Widget _Baris(KategoriPengaturan kategori, TokenWarna warna, TextTheme teks) {
    final dipilih = kategori == aktif;
    return Semantics(
      button: true,
      selected: dipilih,
      label: kategori.label,
      child: Material(
        color: dipilih ? warna.brandTint : warna.permukaan,
        child: InkWell(
          key: ValueKey('Kategori-${kategori.name}'),
          onTap: () => saatPilih(kategori),
          child: Container(
            constraints: const BoxConstraints(minHeight: 56),
            padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak12, vertical: TokenJarak.jarak8),
            decoration: dipilih
                ? BoxDecoration(
                    border: Border(left: BorderSide(color: warna.brand, width: 3)),
                  )
                : null,
            child: Row(
              children: [
                Container(
                  width: 36,
                  height: 36,
                  decoration: BoxDecoration(
                    color: dipilih ? warna.permukaan : warna.ubin,
                    borderRadius: BorderRadius.circular(TokenJarak.radiusKontrol),
                  ),
                  child: Icon(kategori.ikon, size: TokenJarak.ikonSedang, color: warna.brand),
                ),
                const SizedBox(width: TokenJarak.jarak12),
                Expanded(
                  child: Text(
                    kategori.label,
                    style: teks.titleSmall?.copyWith(
                      fontWeight: FontWeight.w700,
                      color: dipilih ? warna.brand : warna.teksUtama,
                    ),
                  ),
                ),
                if (lencana[kategori] case final l?)
                  LencanaTeks(teks: l.teks, label: '${kategori.label}: ${l.teks}', nada: l.nada)
                else if (nilai[kategori] case final n?)
                  Text(n, style: teks.bodyMedium?.copyWith(color: warna.teksSekunder)),
                const SizedBox(width: TokenJarak.jarak4),
                Icon(Icons.chevron_right, color: warna.teksSekunder),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
