import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../Token/TokenJarak.dart';
import '../Token/TokenWarna.dart';

/// Cara panel tugas ditampilkan: panel samping (layar lebar), lembar dari bawah (layar sempit), jendela di tengah
/// layar (tablet dan desktop, D-402), atau layar penuh (HP, D-402).
///
/// [Dialog] dan [Layar] tidak menggulir isinya sendiri: isi mengatur gulirnya dan kaki tombolnya (tombol Simpan tetap
/// terlihat), jadi isi harus siap diberi tinggi terbatas.
enum TataLetakPanel { Samping, Lembar, Dialog, Layar }

/// Panel tugas rutin di atas area kerja (PRD §17.2.7): kas masuk/keluar, cari pelanggan, catatan item, diskon.
/// Dibuka di dalam ruang kerja, bukan halaman baru, sehingga layar di bawahnya (keranjang) tidak hilang.
///
/// Panel ini hanya menggambar dirinya; penempatan (kanan penuh tinggi atau bawah) diatur oleh bingkai pemakainya.
/// Tombol Esc dan tombol tutup memanggil [saatTutup].
class PanelTugas extends StatelessWidget {
  const PanelTugas({
    super.key,
    required this.judul,
    required this.anak,
    required this.saatTutup,
    this.tataLetak = TataLetakPanel.Samping,
  });

  /// Lebar panel samping.
  static const double lebarSamping = 400;

  /// Ukuran jendela di tengah layar (tablet dan desktop).
  static const double lebarDialog = 720;
  static const double tinggiDialogMaks = 760;

  final String judul;
  final Widget anak;
  final VoidCallback saatTutup;
  final TataLetakPanel tataLetak;

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    final samping = tataLetak == TataLetakPanel.Samping;
    final dialog = tataLetak == TataLetakPanel.Dialog;
    final layar = tataLetak == TataLetakPanel.Layar;
    final kelolaSendiri = dialog || layar;
    final garis = BorderSide(color: warna.garis, width: TokenJarak.tebalGaris);

    final isi = Column(
      mainAxisSize: samping || kelolaSendiri ? MainAxisSize.max : MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(TokenJarak.jarak24, TokenJarak.jarak8, TokenJarak.jarak8, 0),
          child: Row(
            children: [
              Expanded(
                child: Semantics(header: true, child: Text(judul, style: teks.titleMedium)),
              ),
              IconButton(tooltip: 'Tutup', onPressed: saatTutup, icon: const Icon(Icons.close)),
            ],
          ),
        ),
        Divider(height: TokenJarak.tebalGaris, thickness: TokenJarak.tebalGaris, color: warna.garis),
        if (kelolaSendiri) Expanded(child: anak) else Flexible(child: SingleChildScrollView(child: anak)),
      ],
    );

    final bentuk = switch (tataLetak) {
      TataLetakPanel.Samping => Border(left: garis),
      TataLetakPanel.Lembar => RoundedRectangleBorder(
        side: garis,
        borderRadius: const BorderRadius.vertical(top: Radius.circular(TokenJarak.radiusPanel)),
      ),
      TataLetakPanel.Dialog => RoundedRectangleBorder(
        side: garis,
        borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
      ),
      TataLetakPanel.Layar => const Border(),
    };

    return CallbackShortcuts(
      bindings: {const SingleActivator(LogicalKeyboardKey.escape): saatTutup},
      child: FocusScope(
        child: Semantics(
          container: true,
          explicitChildNodes: true,
          label: judul,
          child: Material(
            color: warna.permukaan,
            elevation: 0,
            shape: bentuk,
            clipBehavior: Clip.antiAlias,
            child: dialog
                ? LayoutBuilder(
                    builder: (_, batas) => SizedBox(
                      width: math.min(lebarDialog, batas.maxWidth - 2 * TokenJarak.jarak24),
                      height: math.min(tinggiDialogMaks, batas.maxHeight - 2 * TokenJarak.jarak24),
                      child: isi,
                    ),
                  )
                : layar
                ? SizedBox.expand(child: isi)
                : SizedBox(width: samping ? lebarSamping : double.infinity, child: isi),
          ),
        ),
      ),
    );
  }
}

/// Kaki jendela tugas (D-402): garis di atas, tombol aksi utama selalu terlihat walau isinya digulir. Dipakai di dalam
/// isi [TataLetakPanel.Dialog] dan [TataLetakPanel.Layar].
class KakiPanelTugas extends StatelessWidget {
  const KakiPanelTugas({super.key, required this.anak});

  final Widget anak;

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    return DecoratedBox(
      decoration: BoxDecoration(
        color: warna.permukaan,
        border: Border(
          top: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
        ),
      ),
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak16, vertical: TokenJarak.jarak12),
          child: anak,
        ),
      ),
    );
  }
}
