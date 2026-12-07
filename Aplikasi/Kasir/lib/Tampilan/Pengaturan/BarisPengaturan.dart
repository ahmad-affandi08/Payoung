import 'package:flutter/material.dart';
import 'package:sistem_desain/SistemDesain.dart';

/// Kelompok pengaturan (D-367, gaya Majoo): label kecil berhuruf kapital di atas satu kartu putih berisi baris-baris
/// yang dipisah garis tipis. Dipakai semua kategori Pengaturan kasir supaya satu pengaturan selalu tampil sebagai satu
/// baris, bukan kartu berparagraf.
class KelompokPengaturan extends StatelessWidget {
  const KelompokPengaturan({super.key, this.judul, required this.anak});

  final String? judul;
  final List<Widget> anak;

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    return Padding(
      padding: const EdgeInsets.only(bottom: TokenJarak.jarak16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (judul != null)
            Padding(
              padding: const EdgeInsets.only(left: TokenJarak.jarak4, bottom: TokenJarak.jarak8),
              child: Semantics(
                header: true,
                child: Text(
                  judul!.toUpperCase(),
                  style: teks.labelMedium?.copyWith(
                    color: warna.teksSekunder,
                    fontWeight: FontWeight.w700,
                    letterSpacing: 0.8,
                  ),
                ),
              ),
            ),
          // Material (bukan DecoratedBox) supaya efek ketuk ListTile dan InkWell di dalam kartu tetap terlihat.
          Material(
            color: warna.permukaan,
            clipBehavior: Clip.antiAlias,
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
              side: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (var i = 0; i < anak.length; i++) ...[
                  if (i > 0) Divider(height: 1, thickness: 1, color: warna.garis),
                  anak[i],
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Satu pengaturan = satu baris (D-367): judul tebal, paling banyak satu kalimat keterangan, kontrol di kanan. Kontrol
/// lebar (pilihan bersegmen panjang) pindah ke bawah teks saat baris sempit (HP). [bawah] untuk isi tambahan selebar
/// baris (pesan hasil, tombol sekunder).
class BarisPengaturan extends StatelessWidget {
  const BarisPengaturan({
    super.key,
    required this.judul,
    this.keterangan,
    this.ikon,
    this.kontrol,
    this.kontrolLebar = false,
    this.bawah,
    this.saatKetuk,
  });

  final String judul;
  final String? keterangan;
  final IconData? ikon;
  final Widget? kontrol;

  /// Kontrol yang butuh ruang (pilihan bersegmen): selalu di bawah teks, rata kiri, supaya tidak meluap di HP.
  final bool kontrolLebar;
  final Widget? bawah;
  final VoidCallback? saatKetuk;

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    final teksJudul = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(judul, style: teks.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
        if (keterangan != null && keterangan!.isNotEmpty) ...[
          const SizedBox(height: 2),
          Text(keterangan!, style: teks.bodySmall?.copyWith(color: warna.teksSekunder)),
        ],
      ],
    );
    final isi = LayoutBuilder(
      builder: (context, batas) {
        final kontrolDiBawah = kontrol != null && kontrolLebar;
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              children: [
                if (ikon != null) ...[
                  Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: warna.ubin,
                      borderRadius: BorderRadius.circular(TokenJarak.radiusKontrol),
                    ),
                    child: Icon(ikon, size: TokenJarak.ikonSedang, color: warna.brand),
                  ),
                  const SizedBox(width: TokenJarak.jarak12),
                ],
                Expanded(child: teksJudul),
                if (kontrol != null && !kontrolDiBawah) ...[
                  const SizedBox(width: TokenJarak.jarak12),
                  Flexible(flex: 0, child: kontrol!),
                ],
                if (saatKetuk != null && kontrol == null) Icon(Icons.chevron_right, color: warna.teksSekunder),
              ],
            ),
            if (kontrolDiBawah) ...[
              const SizedBox(height: TokenJarak.jarak8),
              Align(alignment: Alignment.centerLeft, child: kontrol),
            ],
            if (bawah != null) ...[const SizedBox(height: TokenJarak.jarak8), bawah!],
          ],
        );
      },
    );
    final baris = ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 60),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak16, vertical: TokenJarak.jarak12),
        child: Align(alignment: Alignment.centerLeft, child: isi),
      ),
    );
    return saatKetuk == null ? baris : InkWell(onTap: saatKetuk, child: baris);
  }
}

/// Isi kelompok yang bukan baris (penyunting, daftar pilihan): diberi padding baris agar sejajar dengan baris lain.
class IsiKelompok extends StatelessWidget {
  const IsiKelompok({super.key, required this.anak});

  final Widget anak;

  @override
  Widget build(BuildContext context) => Padding(padding: const EdgeInsets.all(TokenJarak.jarak16), child: anak);
}
