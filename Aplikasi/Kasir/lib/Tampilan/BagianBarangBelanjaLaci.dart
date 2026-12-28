import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:inti/Inti.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/Penyedia.dart';
import '../Data/BasisData/BasisDataKasir.dart';
import '../Domain/Katalog/KatalogLokal.dart';
import '../Domain/Persediaan/LayananBahanTerbuang.dart';
import '../Domain/Shift/LayananShift.dart';
import 'Komponen/MasukanUang.dart';

/// D-381: barang yang dibeli dengan uang laci, dicatat kasir bersama kas keluar "Belanja stok dari uang laci", plus biaya
/// perjalanannya (parkir, bensin) yang masuk biaya, bukan stok. Opsional: kosong = barangnya dicatat belakangan di
/// back-office. Menampilkan total barang, biaya, dan sisa uang (uang keluar − barang − biaya).
class BagianBarangBelanjaLaci extends StatelessWidget {
  const BagianBarangBelanjaLaci({
    super.key,
    required this.barang,
    required this.uangKeluar,
    required this.saatBerubah,
    this.biaya = const [],
    this.kategoriBiaya = const [],
    this.saatBiayaBerubah,
    this.nonaktif = false,
  });

  final List<BarisBelanjaLaci> barang;
  final List<BiayaBelanjaLaci> biaya;

  /// Kategori kas keluar yang boleh dipakai sebagai biaya (bukan kategori uang laci). Kosong = bagian biaya disembunyikan.
  final List<BarisKategoriKas> kategoriBiaya;
  final ValueChanged<List<BiayaBelanjaLaci>>? saatBiayaBerubah;

  /// Jumlah kas keluar yang sedang diisi; null = belum diisi.
  final Uang? uangKeluar;
  final ValueChanged<List<BarisBelanjaLaci>> saatBerubah;
  final bool nonaktif;

  Future<void> _Tambah(BuildContext context) async {
    final baru = await showDialog<BarisBelanjaLaci>(context: context, builder: (_) => const DialogBarangBelanjaLaci());
    if (baru != null) {
      saatBerubah([...barang, baru]);
    }
  }

  Future<void> _TambahBiaya(BuildContext context) async {
    final baru = await showDialog<BiayaBelanjaLaci>(
      context: context,
      builder: (_) => DialogBiayaBelanjaLaci(kategori: kategoriBiaya),
    );
    if (baru != null) {
      saatBiayaBerubah?.call([...biaya, baru]);
    }
  }

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final totalBarang = LayananShift.HitungTotalBarang(barang);
    final totalBiaya = LayananShift.HitungTotalBiaya(biaya);
    final total = totalBarang.Tambah(totalBiaya);
    final sisa = uangKeluar?.Kurangi(total);
    final lebih = sisa != null && sisa.Bandingkan(Uang.Nol()) < 0;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: warna.brandTint,
        borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
        border: Border.all(color: warna.garis, width: TokenJarak.tebalGaris),
      ),
      child: Padding(
        padding: const EdgeInsets.all(TokenJarak.jarak16),
        child: Column(
          key: const ValueKey('BarangBelanjaLaci'),
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('Barang yang dibeli', style: teks.titleSmall),
            const SizedBox(height: TokenJarak.jarak4),
            Text(
              'Boleh dikosongkan. Catat sekarang supaya stoknya langsung bertambah, atau nanti di back-office.',
              style: teks.bodySmall?.copyWith(color: warna.teksSekunder),
            ),
            for (final (i, b) in barang.indexed)
              ListTile(
                minTileHeight: TokenJarak.targetSentuh,
                contentPadding: EdgeInsets.zero,
                title: Text(b.namaProduk, maxLines: 2, overflow: TextOverflow.ellipsis),
                subtitle: Text('${FormatJumlah(b.jumlah)} ${b.namaSatuan}'),
                trailing: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      b.total.FormatRupiah(),
                      style: teks.bodyMedium?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
                    ),
                    IconButton(
                      tooltip: 'Hapus ${b.namaProduk}',
                      onPressed: nonaktif ? null : () => saatBerubah([...barang]..removeAt(i)),
                      icon: const Icon(Icons.delete_outline),
                    ),
                  ],
                ),
              ),
            const SizedBox(height: TokenJarak.jarak8),
            Align(
              alignment: Alignment.centerLeft,
              child: OutlinedButton.icon(
                onPressed: nonaktif || barang.length >= LayananShift.batasBarangBelanja ? null : () => _Tambah(context),
                icon: const Icon(Icons.add),
                label: const Text('Tambah barang'),
              ),
            ),
            if (kategoriBiaya.isNotEmpty && saatBiayaBerubah != null) ...[
              const SizedBox(height: TokenJarak.jarak16),
              Text('Biaya lain, misal parkir atau bensin', style: teks.titleSmall),
              const SizedBox(height: TokenJarak.jarak4),
              Text(
                'Boleh dikosongkan. Dibayar dari uang yang sama, masuk biaya dan bukan stok.',
                style: teks.bodySmall?.copyWith(color: warna.teksSekunder),
              ),
              for (final (i, b) in biaya.indexed)
                ListTile(
                  minTileHeight: TokenJarak.targetSentuh,
                  contentPadding: EdgeInsets.zero,
                  title: Text(
                    LayananShift.AmbilNamaKategoriTampil(b.namaKategori),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        b.jumlah.FormatRupiah(),
                        style: teks.bodyMedium?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
                      ),
                      IconButton(
                        tooltip: 'Hapus biaya ${LayananShift.AmbilNamaKategoriTampil(b.namaKategori)}',
                        onPressed: nonaktif ? null : () => saatBiayaBerubah!([...biaya]..removeAt(i)),
                        icon: const Icon(Icons.delete_outline),
                      ),
                    ],
                  ),
                ),
              const SizedBox(height: TokenJarak.jarak8),
              Align(
                alignment: Alignment.centerLeft,
                child: OutlinedButton.icon(
                  onPressed: nonaktif || biaya.length >= LayananShift.batasBarangBelanja
                      ? null
                      : () => _TambahBiaya(context),
                  icon: const Icon(Icons.add),
                  label: const Text('Tambah biaya'),
                ),
              ),
            ],
            if (barang.isNotEmpty || biaya.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: TokenJarak.jarak8),
                child: Text(
                  [
                    if (barang.isNotEmpty) 'Barang ${totalBarang.FormatRupiah()}',
                    if (biaya.isNotEmpty) 'Biaya ${totalBiaya.FormatRupiah()}',
                    if (sisa != null && !lebih && sisa.Bandingkan(Uang.Nol()) > 0) 'Sisa uang ${sisa.FormatRupiah()}',
                    if (lebih) 'Melebihi uang yang keluar',
                  ].join(' | '),
                  key: const ValueKey('RingkasanBarangBelanja'),
                  style: teks.bodyMedium?.copyWith(color: lebih ? warna.bahaya : warna.teksSekunder),
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// "3" atau "0,5" (koma desimal, tanpa nol berlebih).
  static String FormatJumlah(Kuantitas jumlah) {
    final teks = Decimal.parse(jumlah.KeString()).toString();
    return teks.replaceAll('.', ',');
  }
}

/// Dialog tambah satu barang: cari produk berstok (bukan resep/paket, bukan bernomor batch/seri), lalu satuan, jumlah,
/// dan total harga dari nota.
class DialogBarangBelanjaLaci extends ConsumerStatefulWidget {
  const DialogBarangBelanjaLaci({super.key});

  /// Produk yang bisa dibeli: berstok sendiri (Stok, BahanBaku, Produksi), aktif, tanpa batch/seri.
  static bool CekBolehDibeli(ProdukJual p) =>
      LayananBahanTerbuang.CekBolehDicatat(p) && const {'Stok', 'BahanBaku', 'Produksi'}.contains(p.jenis);

  @override
  ConsumerState<DialogBarangBelanjaLaci> createState() => _DialogBarangBelanjaLaciState();
}

class _DialogBarangBelanjaLaciState extends ConsumerState<DialogBarangBelanjaLaci> {
  final _cari = TextEditingController();
  final _jumlah = TextEditingController(text: '1');
  final _total = TextEditingController();
  ProdukJual? _produk;
  SatuanJual? _satuan;
  String? _galatJumlah;
  String? _galatTotal;

  @override
  void dispose() {
    _cari.dispose();
    _jumlah.dispose();
    _total.dispose();
    super.dispose();
  }

  void _Pilih(ProdukJual p) => setState(() {
    _produk = p;
    _satuan = LayananBahanTerbuang.AmbilSatuanBawaan(p);
  });

  /// Jumlah pada satuan terpilih; null = isian salah (pesan di [_galatJumlah]). Server mengecek jumlah dalam satuan dasar,
  /// jadi produk yang satuan dasarnya tidak boleh desimal (butir) menolak jumlah yang hasil konversinya pecahan.
  Kuantitas? _BacaJumlah(ProdukJual produk, SatuanJual satuan) {
    final rapi = _jumlah.text.trim().replaceAll(' ', '').replaceAll(',', '.');
    final nilai = RegExp(r'^\d+(\.\d+)?$').hasMatch(rapi) ? Decimal.tryParse(rapi) : null;
    _galatJumlah = switch (nilai) {
      _ when Kuantitas.CekTitikAmbigu(_jumlah.text) => Kuantitas.pesanTitikAmbigu,
      null => 'Isi jumlah dengan angka, misal 2 atau 0,5.',
      final n when n <= Decimal.zero => 'Jumlah harus lebih dari 0.',
      final n when n.scale > Kuantitas.skala => 'Jumlah maksimal 4 angka di belakang koma.',
      final n when !satuan.bolehDesimal && n.scale > 0 => 'Satuan ${satuan.nama} harus bilangan bulat.',
      final n when _CekPecahanDiDasar(produk, satuan, n) => _PesanPecahanDiDasar(produk, satuan, n),
      _ => null,
    };
    return _galatJumlah == null ? Kuantitas.DariDesimal(nilai!) : null;
  }

  static Decimal _JumlahDiDasar(SatuanJual satuan, Decimal jumlah) =>
      jumlah * (Decimal.tryParse(satuan.konversiKeDasar) ?? Decimal.one);

  static bool _CekPecahanDiDasar(ProdukJual produk, SatuanJual satuan, Decimal jumlah) {
    final dasar = produk.satuanDasar;
    return dasar != null && !dasar.bolehDesimal && !_JumlahDiDasar(satuan, jumlah).isInteger;
  }

  static String _PesanPecahanDiDasar(ProdukJual produk, SatuanJual satuan, Decimal jumlah) {
    String Teks(Decimal d) => d.toString().replaceAll('.', ',');
    return '${Teks(jumlah)} ${satuan.nama} = ${Teks(_JumlahDiDasar(satuan, jumlah))} ${produk.satuanDasar!.nama}, '
        'padahal ${produk.nama} harus bilangan bulat. Isi dalam ${produk.satuanDasar!.nama} atau ubah jumlahnya.';
  }

  void _Tambahkan() {
    final produk = _produk;
    final satuan = _satuan;
    if (produk == null || satuan == null) {
      return;
    }
    final jumlah = _BacaJumlah(produk, satuan);
    final total = MasukanUang.AmbilNilai(_total);
    setState(
      () => _galatTotal = total == null || total.Bandingkan(Uang.Nol()) <= 0 ? 'Isi total harga dari nota.' : null,
    );
    if (jumlah == null || total == null || _galatTotal != null) {
      return;
    }
    Navigator.of(context).pop(
      BarisBelanjaLaci(
        uuidProduk: produk.uuid,
        namaProduk: produk.nama,
        // Satuan dasar tidak punya `ProdukSatuan` sendiri di server: null = satuan dasar.
        uuidProdukSatuan: produk.satuan.any((s) => s.uuid == satuan.uuid) ? satuan.uuid : null,
        namaSatuan: satuan.nama,
        jumlah: jumlah,
        total: total,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final produk = _produk;
    return AlertDialog(
      title: Text(produk == null ? 'Pilih barang' : produk.nama),
      content: SizedBox(
        width: 420,
        child: SingleChildScrollView(child: produk == null ? _DaftarProduk() : _Isian(produk)),
      ),
      actions: [
        TextButton(
          onPressed: produk == null ? () => Navigator.of(context).pop() : () => setState(() => _produk = null),
          child: Text(produk == null ? 'Batal' : 'Ganti barang'),
        ),
        if (produk != null) FilledButton(onPressed: _Tambahkan, child: const Text('Tambahkan')),
      ],
    );
  }

  Widget _DaftarProduk() {
    final teks = Theme.of(context).textTheme;
    final katalog = ref.watch(penyediaKatalog).value ?? KatalogLokal.kosong;
    final hasil = LayananBahanTerbuang.CariProduk(
      katalog,
      _cari.text,
    ).where(DialogBarangBelanjaLaci.CekBolehDibeli).toList();
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TextField(
          key: const ValueKey('CariBarangBelanja'),
          controller: _cari,
          autofocus: true,
          onChanged: (_) => setState(() {}),
          onSubmitted: (_) {
            if (hasil.length == 1) {
              _Pilih(hasil.single);
            }
          },
          decoration: const InputDecoration(
            labelText: 'Cari barang',
            hintText: 'Nama, SKU, atau pindai barcode',
            prefixIcon: Icon(Icons.search),
            border: OutlineInputBorder(),
          ),
        ),
        const SizedBox(height: TokenJarak.jarak8),
        if (hasil.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: TokenJarak.jarak12),
            child: Text('Barang tidak ditemukan, atau bukan barang berstok.', style: teks.bodyMedium),
          ),
        for (final p in hasil)
          ListTile(
            minTileHeight: TokenJarak.targetSentuh,
            contentPadding: EdgeInsets.zero,
            title: Text(p.nama, maxLines: 2, overflow: TextOverflow.ellipsis),
            subtitle: p.sku == null ? null : Text(p.sku!),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => _Pilih(p),
          ),
      ],
    );
  }

  Widget _Isian(ProdukJual produk) {
    final pilihan = LayananBahanTerbuang.AmbilPilihanSatuan(produk);
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (pilihan.length > 1) ...[
          DropdownButtonFormField<String>(
            initialValue: _satuan?.uuid,
            decoration: const InputDecoration(labelText: 'Satuan', border: OutlineInputBorder()),
            items: [for (final s in pilihan) DropdownMenuItem(value: s.uuid, child: Text(s.nama))],
            onChanged: (uuid) => setState(() => _satuan = pilihan.where((s) => s.uuid == uuid).firstOrNull),
          ),
          const SizedBox(height: TokenJarak.jarak12),
        ],
        TextField(
          key: const ValueKey('JumlahBarangBelanja'),
          controller: _jumlah,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          decoration: InputDecoration(
            labelText: 'Jumlah${_satuan == null ? '' : ' (${_satuan!.nama})'}',
            errorText: _galatJumlah,
            border: const OutlineInputBorder(),
          ),
        ),
        const SizedBox(height: TokenJarak.jarak12),
        MasukanUang(pengendali: _total, label: 'Total harga di nota', galat: _galatTotal, autofocus: true),
      ],
    );
  }
}

/// Dialog tambah satu biaya belanja: kategori kas keluar biaya (Parkir, Transport & bensin, ...) dan jumlahnya.
class DialogBiayaBelanjaLaci extends StatefulWidget {
  const DialogBiayaBelanjaLaci({super.key, required this.kategori});

  final List<BarisKategoriKas> kategori;

  @override
  State<DialogBiayaBelanjaLaci> createState() => _DialogBiayaBelanjaLaciState();
}

class _DialogBiayaBelanjaLaciState extends State<DialogBiayaBelanjaLaci> {
  final _jumlah = TextEditingController();
  late String? _uuidKategori = widget.kategori.length == 1 ? widget.kategori.single.Uuid : null;
  String? _galatKategori;
  String? _galatJumlah;

  @override
  void dispose() {
    _jumlah.dispose();
    super.dispose();
  }

  void _Tambahkan() {
    final kategori = widget.kategori.where((k) => k.Uuid == _uuidKategori).firstOrNull;
    final jumlah = MasukanUang.AmbilNilai(_jumlah);
    setState(() {
      _galatKategori = kategori == null ? 'Pilih jenis biaya.' : null;
      _galatJumlah = jumlah == null || jumlah.Bandingkan(Uang.Nol()) <= 0 ? 'Isi jumlah biaya.' : null;
    });
    if (kategori == null || jumlah == null || _galatJumlah != null) {
      return;
    }
    Navigator.of(context)
        .pop(BiayaBelanjaLaci(uuidKategori: kategori.Uuid, namaKategori: kategori.Nama, jumlah: jumlah));
  }

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    return AlertDialog(
      title: const Text('Tambah biaya'),
      content: SizedBox(
        width: 420,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Wrap(
                spacing: TokenJarak.jarak8,
                runSpacing: TokenJarak.jarak8,
                children: [
                  for (final k in widget.kategori)
                    ChoiceChip(
                      label: Text(LayananShift.AmbilNamaKategoriTampil(k.Nama)),
                      selected: _uuidKategori == k.Uuid,
                      onSelected: (_) => setState(() {
                        _uuidKategori = k.Uuid;
                        _galatKategori = null;
                      }),
                    ),
                ],
              ),
              if (_galatKategori != null)
                Padding(
                  padding: const EdgeInsets.only(top: TokenJarak.jarak4),
                  child: Text(_galatKategori!, style: teks.bodySmall?.copyWith(color: warna.bahaya)),
                ),
              const SizedBox(height: TokenJarak.jarak12),
              MasukanUang(pengendali: _jumlah, label: 'Jumlah biaya', galat: _galatJumlah, autofocus: true),
            ],
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
        FilledButton(onPressed: _Tambahkan, child: const Text('Tambahkan')),
      ],
    );
  }
}
