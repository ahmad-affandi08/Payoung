import 'package:flutter/widgets.dart';

/// D-365: mengecilkan seluruh tampilan aplikasi. Anak digambar pada kanvas yang lebih luas (`ukuran / skala`) lalu
/// diperkecil sehingga pas di layar, jadi semua keputusan tata letak berbasis lebar (misalnya tiga kolom di layar Bayar)
/// melihat layar yang lebih lebar. Sentuhan tetap tepat karena `FittedBox` meneruskan transformasinya. Skala 1 tidak
/// membungkus apa pun.
class PembungkusSkalaTata extends StatelessWidget {
  const PembungkusSkalaTata({super.key, required this.skala, required this.child});

  final double skala;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    if (skala == 1) {
      return child;
    }
    final media = MediaQuery.of(context);
    final ukuran = Size(media.size.width / skala, media.size.height / skala);
    return FittedBox(
      fit: BoxFit.fill,
      child: SizedBox.fromSize(
        size: ukuran,
        child: MediaQuery(
          data: media.copyWith(
            size: ukuran,
            padding: media.padding / skala,
            viewPadding: media.viewPadding / skala,
            viewInsets: media.viewInsets / skala,
          ),
          child: child,
        ),
      ),
    );
  }
}
