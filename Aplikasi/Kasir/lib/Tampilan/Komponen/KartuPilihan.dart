import 'package:flutter/material.dart';
import 'package:sistem_desain/SistemDesain.dart';

/// Kartu satu pilihan menu (D-402): bulat bila hanya satu yang boleh dipilih, kotak bila boleh banyak. Harga tambahan di
/// kanan. Seluruh kartu bisa diketuk (tinggi ≥ 56dp) dan dibacakan sebagai "terpilih" untuk pembaca layar.
class KartuPilihan extends StatelessWidget {
  const KartuPilihan({
    super.key,
    required this.nama,
    required this.terpilih,
    required this.saatKetuk,
    this.harga,
    this.pilihBanyak = false,
  });

  final String nama;

  /// Teks harga tambahan di kanan, misal `+Rp 5.000`. Null = tanpa tambahan harga.
  final String? harga;
  final bool terpilih;
  final bool pilihBanyak;
  final VoidCallback saatKetuk;

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    final bentuk = pilihBanyak ? BoxShape.rectangle : BoxShape.circle;
    return Semantics(
      button: true,
      selected: terpilih,
      label: harga == null ? nama : '$nama, $harga',
      excludeSemantics: true,
      child: Material(
        color: terpilih ? warna.brandTint : warna.permukaan,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
          side: BorderSide(color: terpilih ? warna.brand : warna.garisInput, width: terpilih ? 2 : 1.5),
        ),
        child: InkWell(
          borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
          onTap: saatKetuk,
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 56),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak12, vertical: TokenJarak.jarak8),
              child: Row(
                children: [
                  Container(
                    width: 22,
                    height: 22,
                    decoration: BoxDecoration(
                      shape: bentuk,
                      borderRadius: pilihBanyak ? BorderRadius.circular(5) : null,
                      color: terpilih ? warna.brand : Colors.transparent,
                      border: Border.all(color: terpilih ? warna.brand : warna.garisInput, width: 2),
                    ),
                    child: terpilih
                        ? Icon(Icons.check, size: 14, color: Theme.of(context).colorScheme.onPrimary)
                        : null,
                  ),
                  const SizedBox(width: TokenJarak.jarak8),
                  Expanded(
                    child: Text(
                      nama,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: teks.bodyMedium?.copyWith(fontWeight: FontWeight.w700, color: warna.teksUtama),
                    ),
                  ),
                  if (harga != null) ...[
                    const SizedBox(width: TokenJarak.jarak8),
                    Text(
                      harga!,
                      style: teks.bodyMedium?.copyWith(
                        color: warna.teksUtama,
                        fontFeatures: const [FontFeature.tabularFigures()],
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
