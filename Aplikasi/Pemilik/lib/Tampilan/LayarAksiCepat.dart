import 'dart:async';
import 'dart:math';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:klien_api/KlienApi.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/Penyedia.dart';
import '../Data/AksiCepat.dart';
import '../Data/KlienPemilik.dart';
import 'FormatTampilan.dart';
import 'Komponen/KomponenModern.dart';

/// Aksi cepat Owner (OWN-07): tandai produk habis ("86") dan catat pengeluaran dengan foto nota. Ubah harga dan promo
/// sengaja tidak ada di HP (salah ketik berisiko, D-391): kerjakan di dashboard. Memakai Aksi back-office yang sama.
/// Tujuan aksi cepat yang bisa dibuka langsung dari ubin di tab Lainnya.
enum TujuanAksiCepat { habis, pengeluaran }

/// Membuka layar aksi cepat [tujuan] sebagai halaman turunan.
Future<void> BukaAksiCepat(BuildContext context, TujuanAksiCepat tujuan) => Navigator.of(context).push(
  MaterialPageRoute<void>(
    builder: (_) => switch (tujuan) {
      TujuanAksiCepat.habis => const _LayarTandaiHabis(),
      TujuanAksiCepat.pengeluaran => const _LayarPengeluaran(),
    },
  ),
);

String _PesanGalat(Object galat) => switch (galat) {
  GalatApi() => galat.pesan,
  GalatJaringan() => 'Tidak tersambung ke server. Periksa internet lalu coba lagi.',
  _ => 'Terjadi galat. Coba lagi.',
};

/// Pencarian produk dengan jeda ketik 350 ms, dipakai Tandai habis.
mixin _PencarianProduk<T extends StatefulWidget> on State<T> {
  final TextEditingController kataCari = TextEditingController();
  Timer? _jeda;
  int _urutan = 0;
  List<ProdukAksiCepat>? hasil;
  String? galat;
  bool memuat = false;

  Future<List<ProdukAksiCepat>> Ambil(String kata);

  void CariLagi({bool segera = false}) {
    _jeda?.cancel();
    _jeda = Timer(segera ? Duration.zero : const Duration(milliseconds: 350), () => unawaited(_Muat()));
  }

  Future<void> _Muat() async {
    final urutan = ++_urutan;
    setState(() {
      memuat = true;
      galat = null;
    });
    try {
      final data = await Ambil(kataCari.text);
      if (!mounted || urutan != _urutan) return;
      setState(() {
        hasil = data;
        memuat = false;
      });
    } on Object catch (e) {
      if (!mounted || urutan != _urutan) return;
      setState(() {
        galat = _PesanGalat(e);
        memuat = false;
      });
    }
  }

  @override
  void dispose() {
    _jeda?.cancel();
    kataCari.dispose();
    super.dispose();
  }

  Widget KotakCari(String petunjuk) => Padding(
    padding: const EdgeInsets.all(TokenJarak.jarak16),
    child: TextField(
      controller: kataCari,
      textInputAction: TextInputAction.search,
      decoration: InputDecoration(
        prefixIcon: const Icon(Icons.search),
        labelText: petunjuk,
        border: const OutlineInputBorder(),
      ),
      onChanged: (_) => CariLagi(),
      onSubmitted: (_) => CariLagi(segera: true),
    ),
  );

  Widget KeadaanDaftar({required Widget Function(List<ProdukAksiCepat>) isi}) {
    if (galat != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(TokenJarak.jarak24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(galat!, textAlign: TextAlign.center),
              const SizedBox(height: TokenJarak.jarak12),
              OutlinedButton(onPressed: () => CariLagi(segera: true), child: const Text('Coba lagi')),
            ],
          ),
        ),
      );
    }
    final data = hasil;
    if (data == null) {
      return const Center(child: TandaMuat(ukuran: 48));
    }
    if (data.isEmpty) {
      return const Center(
        child: KosongModern(
          ilustrasi: IlustrasiOwner.KotakStok,
          judul: 'Produk tidak ditemukan.',
          keterangan: 'Coba nama atau SKU lain.',
          lebarIlustrasi: 180,
        ),
      );
    }
    return Stack(
      children: [
        isi(data),
        if (memuat) const Positioned(top: 0, left: 0, right: 0, child: LinearProgressIndicator(minHeight: 2)),
      ],
    );
  }
}

/// Outlet yang dipilih untuk aksi cepat: otomatis bila hanya satu, dropdown bila banyak. Null selama belum dipilih.
class _PemilihOutlet extends ConsumerWidget {
  const _PemilihOutlet({required this.dipilih, required this.saatPilih});

  final String? dipilih;
  final ValueChanged<String?> saatPilih;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final outlet = ref.watch(penyediaDasbor).value?.outlet ?? const <OutletRingkas>[];
    if (outlet.isEmpty) {
      return const SizedBox.shrink();
    }
    if (outlet.length == 1) {
      if (dipilih != outlet.first.uuid) {
        WidgetsBinding.instance.addPostFrameCallback((_) => saatPilih(outlet.first.uuid));
      }
      return ListTile(leading: const Icon(Icons.storefront_outlined), title: Text(outlet.first.nama), dense: true);
    }
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak16),
      child: DropdownButtonFormField<String>(
        initialValue: outlet.any((o) => o.uuid == dipilih) ? dipilih : null,
        isExpanded: true,
        decoration: const InputDecoration(labelText: 'Outlet', border: OutlineInputBorder()),
        items: [for (final o in outlet) DropdownMenuItem(value: o.uuid, child: Text(o.nama))],
        onChanged: saatPilih,
      ),
    );
  }
}

class _LayarTandaiHabis extends ConsumerStatefulWidget {
  const _LayarTandaiHabis();

  @override
  ConsumerState<_LayarTandaiHabis> createState() => _LayarTandaiHabisState();
}

class _LayarTandaiHabisState extends ConsumerState<_LayarTandaiHabis> with _PencarianProduk<_LayarTandaiHabis> {
  String? _outlet;
  final Set<String> _sibuk = {};

  @override
  Future<List<ProdukAksiCepat>> Ambil(String kata) =>
      ref.read(penyediaKlien).CariProdukAksiCepat(cari: kata, outlet: _outlet);

  void _PilihOutlet(String? uuid) {
    if (uuid == _outlet) return;
    setState(() {
      _outlet = uuid;
      hasil = null;
    });
    CariLagi(segera: true);
  }

  Future<void> _Ganti(ProdukAksiCepat produk, bool habis) async {
    final outlet = _outlet;
    if (outlet == null) return;
    final pesan = ScaffoldMessenger.of(context);
    setState(() => _sibuk.add(produk.uuid));
    try {
      final akhir = await ref
          .read(penyediaKlien)
          .TandaiProdukHabis(uuidProduk: produk.uuid, outlet: outlet, habis: habis);
      pesan.showSnackBar(
        SnackBar(content: Text(akhir ? '${produk.nama} ditandai habis.' : '${produk.nama} tersedia lagi.')),
      );
    } on Object catch (e) {
      pesan.showSnackBar(SnackBar(content: Text(_PesanGalat(e))));
    } finally {
      if (mounted) {
        setState(() => _sibuk.remove(produk.uuid));
        CariLagi(segera: true);
      }
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Tandai habis')),
    body: Column(
      children: [
        const SizedBox(height: TokenJarak.jarak12),
        _PemilihOutlet(dipilih: _outlet, saatPilih: _PilihOutlet),
        if (_outlet == null)
          const Expanded(
            child: Center(
              child: KosongModern(
                ilustrasi: IlustrasiOwner.Toko,
                judul: 'Pilih outlet dulu.',
                keterangan: 'Status habis berlaku per outlet.',
              ),
            ),
          )
        else ...[
          KotakCari('Cari produk (nama atau SKU)'),
          Expanded(
            child: KeadaanDaftar(
              isi: (data) => ListView.separated(
                itemCount: data.length,
                separatorBuilder: (_, _) => const Divider(height: 1),
                itemBuilder: (_, i) {
                  final p = data[i];
                  return SwitchListTile(
                    title: Text(p.nama),
                    subtitle: Text(
                      !p.bisaTandaiHabis
                          ? 'Tandai habis per varian di dashboard.'
                          : (p.habis ?? false)
                          ? 'Habis'
                          : 'Tersedia',
                    ),
                    value: p.habis ?? false,
                    onChanged: p.bisaTandaiHabis && !_sibuk.contains(p.uuid)
                        ? (nyala) => unawaited(_Ganti(p, nyala))
                        : null,
                  );
                },
              ),
            ),
          ),
        ],
      ],
    ),
  );
}

class _LayarPengeluaran extends ConsumerStatefulWidget {
  const _LayarPengeluaran();

  @override
  ConsumerState<_LayarPengeluaran> createState() => _LayarPengeluaranState();
}

class _LayarPengeluaranState extends ConsumerState<_LayarPengeluaran> {
  OpsiPengeluaran? _opsi;
  String? _galatMuat;
  String? _kategori;
  String? _sumber;
  String? _outlet;
  Uint8List? _foto;
  bool _mengirim = false;
  final _jumlah = TextEditingController();
  final _keterangan = TextEditingController();
  // Satu kunci per formulir: ketuk ganda atau kirim ulang karena sinyal putus tetap menjadi satu pengeluaran.
  late final String _kunci = '${DateTime.now().microsecondsSinceEpoch}-${Random().nextInt(1 << 32)}';

  @override
  void initState() {
    super.initState();
    unawaited(_Muat());
  }

  @override
  void dispose() {
    _jumlah.dispose();
    _keterangan.dispose();
    super.dispose();
  }

  Future<void> _Muat() async {
    setState(() => _galatMuat = null);
    try {
      final opsi = await ref.read(penyediaKlien).AmbilOpsiPengeluaran();
      if (!mounted) return;
      setState(() {
        _opsi = opsi;
        _sumber ??= opsi.sumber.length == 1 ? opsi.sumber.first.uuid : null;
      });
    } on Object catch (e) {
      if (mounted) setState(() => _galatMuat = _PesanGalat(e));
    }
  }

  bool get _outletWajib => _opsi?.outletWajib ?? false;

  bool get _bisaKirim =>
      !_mengirim &&
      _kategori != null &&
      _sumber != null &&
      (!_outletWajib || _outlet != null) &&
      (int.tryParse(_jumlah.text) ?? 0) > 0;

  Future<void> _Foto() async {
    final bytes = await ref.read(penyediaKameraNota).Ambil();
    if (bytes != null && mounted) setState(() => _foto = bytes);
  }

  Future<void> _Kirim() async {
    final pesan = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    setState(() => _mengirim = true);
    try {
      final hasil = await ref
          .read(penyediaKlien)
          .CatatPengeluaran(
            uuidKategori: _kategori!,
            uuidAkunSumber: _sumber!,
            jumlah: _jumlah.text,
            keterangan: _keterangan.text,
            outlet: _outlet,
            foto: _foto,
            kunciIdempotensi: _kunci,
          );
      pesan.showSnackBar(
        SnackBar(content: Text('Pengeluaran ${FormatTampilan.Rupiah(hasil.jumlah)} tercatat (${hasil.nomor}).')),
      );
      navigator.pop();
    } on Object catch (e) {
      pesan.showSnackBar(SnackBar(content: Text(_PesanGalat(e))));
      if (mounted) setState(() => _mengirim = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final opsi = _opsi;
    final outlet = ref.watch(penyediaDasbor).value?.outlet ?? const <OutletRingkas>[];
    final kamera = ref.watch(penyediaKameraNota);
    final warna = TokenWarna.AmbilDari(context);
    return Scaffold(
      appBar: AppBar(title: const Text('Catat pengeluaran')),
      body: _galatMuat != null
          ? Center(
              child: Padding(
                padding: const EdgeInsets.all(TokenJarak.jarak24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(_galatMuat!, textAlign: TextAlign.center),
                    const SizedBox(height: TokenJarak.jarak12),
                    OutlinedButton(onPressed: _Muat, child: const Text('Coba lagi')),
                  ],
                ),
              ),
            )
          : opsi == null
          ? const Center(child: TandaMuat(ukuran: 48))
          : opsi.kategori.isEmpty || opsi.sumber.isEmpty
          ? const Center(
              child: KosongModern(
                ilustrasi: IlustrasiOwner.IkonPengeluaran,
                judul: 'Pengeluaran belum bisa dicatat.',
                keterangan: 'Siapkan kategori biaya dan akun kas di dashboard dulu.',
              ),
            )
          : ListView(
              padding: const EdgeInsets.all(TokenJarak.jarak16),
              children: [
                DropdownButtonFormField<String>(
                  initialValue: _kategori,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Untuk apa', border: OutlineInputBorder()),
                  items: [for (final k in opsi.kategori) DropdownMenuItem(value: k.uuid, child: Text(k.nama))],
                  onChanged: (v) => setState(() => _kategori = v),
                ),
                const SizedBox(height: TokenJarak.jarak12),
                TextField(
                  controller: _jumlah,
                  keyboardType: TextInputType.number,
                  inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(12)],
                  decoration: InputDecoration(
                    labelText: 'Jumlah (Rp)',
                    helperText: (int.tryParse(_jumlah.text) ?? 0) > 0 ? FormatTampilan.Rupiah(_jumlah.text) : null,
                    border: const OutlineInputBorder(),
                  ),
                  onChanged: (_) => setState(() {}),
                ),
                const SizedBox(height: TokenJarak.jarak12),
                DropdownButtonFormField<String>(
                  initialValue: _sumber,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Dibayar dari', border: OutlineInputBorder()),
                  items: [for (final s in opsi.sumber) DropdownMenuItem(value: s.uuid, child: Text(s.nama))],
                  onChanged: (v) => setState(() => _sumber = v),
                ),
                if (outlet.length > 1 || _outletWajib) ...[
                  const SizedBox(height: TokenJarak.jarak12),
                  DropdownButtonFormField<String?>(
                    initialValue: _outlet,
                    isExpanded: true,
                    decoration: InputDecoration(
                      labelText: _outletWajib ? 'Outlet' : 'Outlet (boleh dikosongkan)',
                      border: const OutlineInputBorder(),
                    ),
                    items: [
                      if (!_outletWajib) const DropdownMenuItem<String?>(child: Text('Seluruh usaha')),
                      for (final o in outlet) DropdownMenuItem<String?>(value: o.uuid, child: Text(o.nama)),
                    ],
                    onChanged: (v) => setState(() => _outlet = v),
                  ),
                ],
                const SizedBox(height: TokenJarak.jarak12),
                TextField(
                  controller: _keterangan,
                  maxLength: 200,
                  decoration: const InputDecoration(
                    labelText: 'Catatan (boleh dikosongkan)',
                    border: OutlineInputBorder(),
                  ),
                ),
                if (kamera.Tersedia()) ...[
                  const SizedBox(height: TokenJarak.jarak4),
                  if (_foto != null)
                    Row(
                      children: [
                        ClipRRect(
                          borderRadius: BorderRadius.circular(TokenJarak.radiusKontrol),
                          child: Image.memory(
                            _foto!,
                            width: 72,
                            height: 72,
                            fit: BoxFit.cover,
                            semanticLabel: 'Foto nota',
                            errorBuilder: (_, _, _) =>
                                const SizedBox(width: 72, height: 72, child: Icon(Icons.broken_image_outlined)),
                          ),
                        ),
                        const SizedBox(width: TokenJarak.jarak12),
                        Expanded(
                          child: Text('Foto nota terlampir.', style: TextStyle(color: warna.teksSekunder)),
                        ),
                        TextButton(onPressed: () => setState(() => _foto = null), child: const Text('Hapus foto')),
                      ],
                    )
                  else
                    OutlinedButton.icon(
                      onPressed: _mengirim ? null : () => unawaited(_Foto()),
                      icon: const Icon(Icons.photo_camera_outlined),
                      label: const Text('Foto nota'),
                    ),
                ],
                const SizedBox(height: TokenJarak.jarak16),
                FilledButton(
                  onPressed: _bisaKirim ? () => unawaited(_Kirim()) : null,
                  child: Text(_mengirim ? 'Menyimpan…' : 'Simpan pengeluaran'),
                ),
              ],
            ),
    );
  }
}
