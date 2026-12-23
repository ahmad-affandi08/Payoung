import 'package:flutter/material.dart';
import 'package:mesin_kasir/MesinKasir.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../../Domain/Penjualan/Keranjang.dart';
import '../../Domain/Penjualan/LayananPenjualan.dart';
import '../Komponen/FormatAngka.dart';

/// Isi keranjang layar Jual (PRD §17.2.3, §17.2.7): daftar baris, ringkasan total, dan aksi Diskon | Tahan | BAYAR.
/// Pintasan: F8 bayar, F9 uang pas. Hierarki: TOTAL paling besar, lalu tombol BAYAR, lalu isi keranjang. Hanya tampilan; aksinya lewat callback.
class PanelKeranjang extends StatelessWidget {
  /// Tinggi kepala "Keranjang | n item" dan bilah alat katalog di sebelahnya (D-368).
  static const double tinggiKepala = 56;

  const PanelKeranjang({
    super.key,
    required this.keranjang,
    required this.hitungan,
    required this.saatUbahBaris,
    required this.saatTambah,
    required this.saatKurang,
    required this.saatDiskonPesanan,
    required this.saatTahan,
    required this.saatKosongkan,
    this.saatBayar,
    this.tampilKepala = true,
    this.judul,
    this.statusBaris = const {},
    this.labelTahan = 'Tahan',
    this.labelKosongkan = 'Batalkan transaksi',
    this.saatPelanggan,
    this.saatLaundry,
    this.saatRacikan,
    this.saatKanal,
    this.saatOngkir,
    this.jenisPesanan = const [],
    this.saatJenisPesanan,
    this.saatNamaPemesan,
    this.kursus = const [],
    this.kursusDipilih,
    this.saatKursus,
    this.kursusDitahan = const [],
    this.saatKirimKursus,
    this.uuidSorot,
    this.lencanaProduk = const {},
    this.staf = const [],
    this.stafTerpilih = const [],
    this.saatStaf,
  });

  final Keranjang keranjang;
  final HitunganKeranjang? hitungan;
  final ValueChanged<String> saatUbahBaris;
  final ValueChanged<String> saatTambah;
  final ValueChanged<String> saatKurang;
  final VoidCallback saatDiskonPesanan;

  /// Null = tombol mati (D-385: pesanan meja yang semua itemnya sudah tersimpan).
  final VoidCallback? saatTahan;
  final VoidCallback saatKosongkan;

  /// Null = mode Pelayan (v2.00): tanpa Diskon & Bayar; tombol [labelTahan] menjadi aksi utama.
  final VoidCallback? saatBayar;

  /// Kepala "Keranjang" (disembunyikan saat tampil di dalam lembar yang sudah berjudul).
  final bool tampilKepala;

  /// Judul kepala pengganti "Keranjang" (mode meja: nama meja/pesanan).
  final String? judul;

  /// Mode meja: status baris yang sudah tersimpan di pesanan (Uuid baris → "Dimasak", "Belum dikirim", …). Baris tanpa
  /// status = item baru yang belum disimpan.
  final Map<String, String> statusBaris;

  /// Tombol kedua: "Tahan" (retail) atau "Kirim ke dapur" (mode meja).
  final String labelTahan;
  final String labelKosongkan;

  /// F-16a: buka panel pelanggan (F2). Null = tombol pelanggan tidak ditampilkan.
  final VoidCallback? saatPelanggan;

  /// Laundry (§9.9): buka isian tiket laundry. Null = tidak ditampilkan (laundry belum aktif).
  final VoidCallback? saatLaundry;

  /// Apotek bagian 4: buka penyusun racikan. Null = tidak ditampilkan (bukan apotek).
  final VoidCallback? saatRacikan;

  /// X8: pilih kanal (bawa pulang, GoFood, …). Null = tidak ditampilkan (tidak ada kanal platform/harga berkanal, mode
  /// meja, atau mode Pelayan).
  final VoidCallback? saatKanal;

  /// v3.51: jenis pesanan outlet (Makan di tempat/Bawa pulang/Antar) sebagai tombol segmen di atas keranjang; kurang
  /// dari dua = tidak ditampilkan.
  final List<KanalPenjualan> jenisPesanan;
  final ValueChanged<KanalPenjualan>? saatJenisPesanan;

  /// v3.52: isi nama pemesan (penjualan bayar-dulu FnB). Null = tidak ditampilkan.
  final VoidCallback? saatNamaPemesan;

  /// K-13 (mode meja): pilihan kursus untuk item baru (Pembuka/Utama/Penutup) sebagai tombol segmen; kosong = tidak
  /// ditampilkan. [kursusDipilih] null = tanpa kursus (ketuk segmen terpilih lagi untuk melepas).
  final List<String> kursus;
  final String? kursusDipilih;
  final ValueChanged<String?>? saatKursus;

  /// K-13: kursus yang ditahan di pesanan (urut saji) → tombol "Kirim Utama | 2 item".
  final List<({String kursus, int jumlah})> kursusDitahan;
  final ValueChanged<String>? saatKirimKursus;

  /// K-15: Uuid baris yang baru bertambah lewat pindaian (disorot sebentar).
  final String? uuidSorot;

  /// Apotek bagian 2: lencana golongan obat per Uuid produk (produk bukan obat tidak ada di peta). Artinya juga tampil
  /// sebagai rincian berteks ("Obat keras, wajib resep").
  final Map<String, LencanaTeks> lencanaProduk;

  /// D-402: staf yang bisa melayani transaksi ini (jasa dan F&B, sektor komisi staf) dan yang sedang dipilih. Dipilih
  /// sekali di atas daftar item dan berlaku untuk semua item. Kosong atau [saatStaf] null = tidak ditampilkan.
  final List<({String uuid, String nama})> staf;
  final List<String> stafTerpilih;
  final ValueChanged<String>? saatStaf;

  /// v3.29: isi ongkir penjualan kanal Antar. Null = tidak ditampilkan (kanal lain, pesanan online, mode Pelayan).
  final VoidCallback? saatOngkir;

  static List<String> AmbilRincian(ItemKeranjang b) => [
    if (b.namaSatuan != null && b.namaSatuan!.isNotEmpty) '@ ${b.hargaSatuan.FormatRupiah()}/${b.namaSatuan}',
    for (final p in b.pilihan) p.harga.BernilaiNol() ? p.nama : '${p.nama} +${p.harga.FormatRupiah()}',
    if (b.diskon != null)
      b.diskon!.persen != null ? b.diskon!.AmbilLabel() : 'Diskon ${b.diskon!.jumlah!.FormatRupiah()}',
    if (b.nomorSeri.isNotEmpty) 'No. seri: ${b.nomorSeri.join(', ')}',
    if (b.racikan case final r?) 'Racikan ${r.nama} | ${r.Ringkasan}',
  ];

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    final hasil = hitungan?.hasil;
    final kosong = keranjang.CekKosong;
    final gayaTombolKecil = OutlinedButton.styleFrom(
      padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak8),
    );
    final kanalKeranjang = LayananPenjualan.AmbilKanal(keranjang);
    final adaJenisPesanan = jenisPesanan.length >= 2 && saatJenisPesanan != null;
    // Jenis pesanan dan pelanggan = dua sel sebaris (strip menyatu); sisanya diringkas satu baris supaya opsi tidak
    // mendorong daftar item keluar layar 800dp.
    final bagianRingkasan = <String>[
      if (saatKanal != null && !(adaJenisPesanan && LayananPenjualan.kanalPlatform.contains(kanalKeranjang)))
        'Kanal: ${LayananPenjualan.AmbilLabelKanal(kanalKeranjang)}',
      if (saatNamaPemesan != null && keranjang.namaPemesan != null) 'Pemesan: ${keranjang.namaPemesan}',
      if (saatOngkir != null && !keranjang.biayaKirim.BernilaiNol()) 'Ongkir ${keranjang.biayaKirim.FormatRupiah()}',
      if (saatLaundry != null && keranjang.laundry != null) 'Laundry ${keranjang.laundry!.jenisLayanan}',
      if (saatRacikan != null) 'Racikan obat',
      if (kursus.isNotEmpty && kursusDipilih != null) 'Kursus: $kursusDipilih',
    ];
    final adaOpsi =
        (kursus.isNotEmpty && saatKursus != null) ||
        saatNamaPemesan != null ||
        saatKanal != null ||
        saatOngkir != null ||
        saatRacikan != null ||
        saatLaundry != null;

    return ColoredBox(
      color: warna.permukaan,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (tampilKepala)
            Container(
              // D-368: tinggi tetap sama dengan bilah alat katalog di sebelahnya sehingga garis bawahnya menyambung.
              height: PanelKeranjang.tinggiKepala,
              padding: const EdgeInsets.only(left: TokenJarak.jarak16, right: TokenJarak.jarak8),
              decoration: BoxDecoration(
                border: Border(
                  bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                ),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: Semantics(
                      header: true,
                      child: Text(
                        kosong
                            ? judul ?? 'Keranjang'
                            : '${judul ?? 'Keranjang'} | ${FormatAngka.FormatJumlah(keranjang.HitungJumlahItem())} item',
                        style: teks.titleMedium,
                      ),
                    ),
                  ),
                  Tooltip(
                    message: labelKosongkan,
                    child: keranjang.pesananMeja != null
                        // D-385: pesanan meja tidak dibatalkan di sini, hanya ditinggal (tetap tersimpan di Meja):
                        // tombol netral kembali, bukan teks merah yang terbaca seperti "batalkan".
                        ? TextButton.icon(
                            key: const ValueKey('KosongkanKeranjang'),
                            onPressed: saatKosongkan,
                            icon: const Icon(Icons.arrow_back),
                            label: const Text('Meja'),
                          )
                        : TextButton(
                            key: const ValueKey('KosongkanKeranjang'),
                            style: TextButton.styleFrom(foregroundColor: warna.bahaya),
                            onPressed: kosong && keranjang.tukar == null ? null : saatKosongkan,
                            // Teks pendek di kepala yang sempit; nama aksi lengkap ada di tooltip & pembaca layar.
                            child: const Text('Kosongkan'),
                          ),
                  ),
                ],
              ),
            ),
          if (adaJenisPesanan || saatPelanggan != null || adaOpsi)
            _PanelOpsi(
              ringkasan: bagianRingkasan.isEmpty ? 'Atur pesanan' : bagianRingkasan.join(' | '),
              adaOpsi: adaOpsi,
              jenisPesanan: adaJenisPesanan ? jenisPesanan : const [],
              kanalSekarang: kanalKeranjang,
              saatJenisPesanan: saatJenisPesanan,
              pelanggan: keranjang.pelanggan,
              saatPelanggan: saatPelanggan,
              children: [
                if (kursus.isNotEmpty && saatKursus != null)
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak16, vertical: TokenJarak.jarak8),
                    decoration: BoxDecoration(
                      border: Border(
                        bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                      ),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Semantics(
                          label: 'Kursus item baru',
                          container: true,
                          child: SegmentedButton<String>(
                            key: const ValueKey('KursusPesanan'),
                            showSelectedIcon: false,
                            emptySelectionAllowed: true,
                            segments: [
                              for (final k in kursus)
                                ButtonSegment(
                                  value: k,
                                  label: Text(k, maxLines: 1, overflow: TextOverflow.ellipsis),
                                ),
                            ],
                            selected: {?kursusDipilih},
                            onSelectionChanged: (pilih) => saatKursus!(pilih.isEmpty ? null : pilih.first),
                          ),
                        ),
                      ],
                    ),
                  ),
                if (saatNamaPemesan != null)
                  Material(
                    color: warna.permukaan,
                    child: InkWell(
                      key: const ValueKey('IsiNamaPemesan'),
                      onTap: saatNamaPemesan,
                      child: Container(
                        constraints: const BoxConstraints(minHeight: TokenJarak.targetSentuh),
                        padding: const EdgeInsets.symmetric(
                          horizontal: TokenJarak.jarak16,
                          vertical: TokenJarak.jarak8,
                        ),
                        decoration: BoxDecoration(
                          border: Border(
                            bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                          ),
                        ),
                        child: Row(
                          children: [
                            Icon(
                              Icons.campaign_outlined,
                              size: TokenJarak.ikonSedang,
                              color: keranjang.namaPemesan == null ? warna.teksSekunder : warna.brand,
                            ),
                            const SizedBox(width: TokenJarak.jarak8),
                            Expanded(
                              child: Text(
                                keranjang.namaPemesan == null
                                    ? 'Nama pemesan | ketuk untuk mengisi'
                                    : 'Pemesan: ${keranjang.namaPemesan} | ketuk untuk mengubah',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: teks.bodyMedium,
                              ),
                            ),
                            Icon(Icons.chevron_right, color: warna.teksSekunder),
                          ],
                        ),
                      ),
                    ),
                  ),
                if (saatKanal != null)
                  Material(
                    color: warna.permukaan,
                    child: InkWell(
                      key: const ValueKey('PilihKanal'),
                      onTap: saatKanal,
                      child: Container(
                        constraints: const BoxConstraints(minHeight: TokenJarak.targetSentuh),
                        padding: const EdgeInsets.symmetric(
                          horizontal: TokenJarak.jarak16,
                          vertical: TokenJarak.jarak8,
                        ),
                        decoration: BoxDecoration(
                          border: Border(
                            bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                          ),
                        ),
                        child: Row(
                          children: [
                            Icon(
                              LayananPenjualan.kanalPlatform.contains(LayananPenjualan.AmbilKanal(keranjang))
                                  ? Icons.delivery_dining
                                  : Icons.storefront_outlined,
                              size: TokenJarak.ikonSedang,
                              color: keranjang.kanal == null ? warna.teksSekunder : warna.brand,
                            ),
                            const SizedBox(width: TokenJarak.jarak8),
                            Expanded(
                              child: Text(
                                'Kanal: ${LayananPenjualan.AmbilLabelKanal(LayananPenjualan.AmbilKanal(keranjang))} | ketuk untuk mengganti',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: teks.bodyMedium,
                              ),
                            ),
                            Icon(Icons.chevron_right, color: warna.teksSekunder),
                          ],
                        ),
                      ),
                    ),
                  ),
                if (saatOngkir != null)
                  Material(
                    color: warna.permukaan,
                    child: InkWell(
                      key: const ValueKey('IsiOngkir'),
                      onTap: saatOngkir,
                      child: Container(
                        constraints: const BoxConstraints(minHeight: TokenJarak.targetSentuh),
                        padding: const EdgeInsets.symmetric(
                          horizontal: TokenJarak.jarak16,
                          vertical: TokenJarak.jarak8,
                        ),
                        decoration: BoxDecoration(
                          border: Border(
                            bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                          ),
                        ),
                        child: Row(
                          children: [
                            Icon(
                              Icons.local_shipping_outlined,
                              size: TokenJarak.ikonSedang,
                              color: keranjang.biayaKirim.BernilaiNol() ? warna.teksSekunder : warna.brand,
                            ),
                            const SizedBox(width: TokenJarak.jarak8),
                            Expanded(
                              child: Text(
                                keranjang.biayaKirim.BernilaiNol()
                                    ? 'Tanpa ongkir | ketuk untuk mengisi'
                                    : 'Ongkir ${keranjang.biayaKirim.FormatRupiah()} | ketuk untuk mengubah',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: teks.bodyMedium,
                              ),
                            ),
                            Icon(Icons.chevron_right, color: warna.teksSekunder),
                          ],
                        ),
                      ),
                    ),
                  ),
                if (saatRacikan != null)
                  Material(
                    color: warna.permukaan,
                    child: InkWell(
                      onTap: saatRacikan,
                      child: Container(
                        constraints: const BoxConstraints(minHeight: TokenJarak.targetSentuh),
                        padding: const EdgeInsets.symmetric(
                          horizontal: TokenJarak.jarak16,
                          vertical: TokenJarak.jarak8,
                        ),
                        decoration: BoxDecoration(
                          border: Border(
                            bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                          ),
                        ),
                        child: Row(
                          children: [
                            Icon(Icons.medication_outlined, size: TokenJarak.ikonSedang, color: warna.teksSekunder),
                            const SizedBox(width: TokenJarak.jarak8),
                            Expanded(
                              child: Text(
                                'Buat racikan obat | ketuk untuk menyusun',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: teks.bodyMedium,
                              ),
                            ),
                            Icon(Icons.chevron_right, color: warna.teksSekunder),
                          ],
                        ),
                      ),
                    ),
                  ),
                if (saatLaundry != null)
                  Material(
                    color: warna.permukaan,
                    child: InkWell(
                      onTap: saatLaundry,
                      child: Container(
                        constraints: const BoxConstraints(minHeight: TokenJarak.targetSentuh),
                        padding: const EdgeInsets.symmetric(
                          horizontal: TokenJarak.jarak16,
                          vertical: TokenJarak.jarak8,
                        ),
                        decoration: BoxDecoration(
                          border: Border(
                            bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                          ),
                        ),
                        child: Row(
                          children: [
                            Icon(
                              Icons.local_laundry_service_outlined,
                              size: TokenJarak.ikonSedang,
                              color: keranjang.laundry == null ? warna.teksSekunder : warna.brand,
                            ),
                            const SizedBox(width: TokenJarak.jarak8),
                            Expanded(
                              child: Text(
                                keranjang.laundry == null
                                    ? 'Tanpa tiket laundry | ketuk untuk mengisi'
                                    : 'Laundry ${keranjang.laundry!.jenisLayanan} | ${keranjang.laundry!.RingkasIsi()}',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: teks.bodyMedium,
                              ),
                            ),
                            Icon(Icons.chevron_right, color: warna.teksSekunder),
                          ],
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          for (final d in kursusDitahan)
            Padding(
              padding: const EdgeInsets.fromLTRB(
                TokenJarak.jarak16,
                TokenJarak.jarak8,
                TokenJarak.jarak16,
                TokenJarak.jarak8,
              ),
              child: SizedBox(
                height: TokenJarak.targetSentuh,
                child: OutlinedButton.icon(
                  key: ValueKey('KirimKursus-${d.kursus}'),
                  onPressed: saatKirimKursus == null ? null : () => saatKirimKursus!(d.kursus),
                  icon: const Icon(Icons.soup_kitchen_outlined),
                  label: Text('Kirim ${d.kursus} | ${d.jumlah} item'),
                ),
              ),
            ),
          if (staf.isNotEmpty && saatStaf != null) _BarisStaf(staf: staf, terpilih: stafTerpilih, saatKetuk: saatStaf!),
          Expanded(
            child: kosong
                ? Center(
                    child: SingleChildScrollView(
                      child: KeadaanKosong(
                        ikon: Icons.shopping_basket_outlined,
                        ilustrasi: keranjang.pesananMeja == null ? IlustrasiKosong.Keranjang : IlustrasiKosong.Dapur,
                        judul: keranjang.pesananMeja == null ? 'Keranjang masih kosong' : 'Pesanan masih kosong',
                        keterangan: keranjang.pesananMeja == null
                            ? 'Ketuk produk atau pindai barcode untuk mulai.'
                            : 'Ketuk produk untuk menambah, lalu Kirim ke dapur.',
                      ),
                    ),
                  )
                : ListView(
                    children: [
                      for (var i = 0; i < keranjang.baris.length; i++)
                        BarisKeranjang(
                          key: ValueKey(keranjang.baris[i].uuid),
                          disorot: keranjang.baris[i].uuid == uuidSorot,
                          lencana: lencanaProduk[keranjang.baris[i].uuidProduk],
                          nama: keranjang.baris[i].nama,
                          jumlah: FormatAngka.FormatJumlah(keranjang.baris[i].jumlah),
                          total: hasil == null
                              ? keranjang.baris[i].hargaSatuan
                              : hasil.baris[i].bruto.Kurangi(hasil.baris[i].diskon),
                          rincian: [
                            if (statusBaris[keranjang.baris[i].uuid] case final status?) 'Status: $status',
                            if (keranjang.pesananMeja != null && !statusBaris.containsKey(keranjang.baris[i].uuid))
                              'Item baru',
                            ?lencanaProduk[keranjang.baris[i].uuidProduk]?.label,
                            ...AmbilRincian(keranjang.baris[i]),
                            for (final p in hitungan?.promoTerpakai ?? const <PromoTerpakai>[])
                              if (p.diskonBaris[i] case final diskon?)
                                'Promo ${hitungan!.AmbilNamaPromo(p)} −${diskon.FormatRupiah()}',
                          ],
                          catatan: keranjang.baris[i].catatan,
                          saatDiketuk: () => saatUbahBaris(keranjang.baris[i].uuid),
                          saatTambah: () => saatTambah(keranjang.baris[i].uuid),
                          saatKurang: () => saatKurang(keranjang.baris[i].uuid),
                        ),
                      for (final peringatan in hitungan?.peringatan ?? const <String>[])
                        Padding(
                          padding: const EdgeInsets.fromLTRB(
                            TokenJarak.jarak16,
                            TokenJarak.jarak8,
                            TokenJarak.jarak16,
                            0,
                          ),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Icon(Icons.warning_amber_outlined, size: TokenJarak.ikonKecil, color: warna.peringatan),
                              const SizedBox(width: TokenJarak.jarak8),
                              Expanded(child: Text(peringatan, style: teks.bodySmall)),
                            ],
                          ),
                        ),
                    ],
                  ),
          ),
          Container(
            padding: const EdgeInsets.fromLTRB(
              TokenJarak.jarak16,
              TokenJarak.jarak8,
              TokenJarak.jarak16,
              TokenJarak.jarak16,
            ),
            decoration: BoxDecoration(
              border: Border(
                top: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
              ),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (hasil != null) ...RingkasanTotal.BangunBaris(context, hitungan!, keranjang),
                const SizedBox(height: TokenJarak.jarak8),
                if (saatBayar == null)
                  SizedBox(
                    height: 56,
                    child: FilledButton(
                      onPressed: kosong ? null : saatTahan,
                      child: Text(labelTahan, style: teks.titleMedium?.copyWith(color: warna.permukaan)),
                    ),
                  )
                else
                  Row(
                    children: [
                      // D-385: di pesanan meja Diskon jadi tombol ikon supaya "Simpan" & "Bayar" terbaca utuh.
                      if (keranjang.pesananMeja != null)
                        SizedBox(
                          width: 56,
                          height: 56,
                          child: Tooltip(
                            message: 'Diskon',
                            child: OutlinedButton(
                              style: gayaTombolKecil.copyWith(padding: const WidgetStatePropertyAll(EdgeInsets.zero)),
                              onPressed: kosong ? null : saatDiskonPesanan,
                              child: Semantics(label: 'Diskon', child: const Icon(Icons.percent)),
                            ),
                          ),
                        )
                      else
                        Expanded(
                          child: SizedBox(
                            height: 56,
                            child: OutlinedButton(
                              style: gayaTombolKecil,
                              onPressed: kosong ? null : saatDiskonPesanan,
                              child: const Text('Diskon', maxLines: 1, overflow: TextOverflow.ellipsis),
                            ),
                          ),
                        ),
                      const SizedBox(width: TokenJarak.jarak8),
                      Expanded(
                        child: SizedBox(
                          height: 56,
                          child: OutlinedButton(
                            style: gayaTombolKecil,
                            onPressed: kosong ? null : saatTahan,
                            child: Text(labelTahan, maxLines: 1, overflow: TextOverflow.ellipsis),
                          ),
                        ),
                      ),
                      const SizedBox(width: TokenJarak.jarak8),
                      Expanded(
                        flex: 2,
                        child: SizedBox(
                          height: 56,
                          child: Tooltip(
                            message: 'Bayar (F8) | uang pas (F9)',
                            child: FilledButton(
                              onPressed: kosong ? null : saatBayar,
                              // D-368: nominal ikut di tombol supaya kasir tidak perlu melirik TOTAL sebelum mengetuk.
                              child: FittedBox(
                                fit: BoxFit.scaleDown,
                                child: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Text('Bayar', style: teks.titleMedium?.copyWith(color: warna.permukaan)),
                                    if (hasil != null && !kosong) ...[
                                      const SizedBox(width: TokenJarak.jarak8),
                                      // RichText: nominal ini pengulang TOTAL di atasnya, bukan teks total kedua yang dicari
                                      // pembaca angka (pencarian teks `find.text` hanya melihat TOTAL).
                                      RichText(
                                        text: TextSpan(
                                          text: hasil.totalAkhir.FormatRupiah(),
                                          style: teks.titleMedium?.copyWith(color: warna.permukaan),
                                        ),
                                      ),
                                    ],
                                  ],
                                ),
                              ),
                            ),
                          ),
                        ),
                      ),
                    ],
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// Baris ringkasan total (subtotal, diskon, biaya layanan, pajak per jenis, pembulatan, TOTAL).
abstract final class RingkasanTotal {
  static List<Widget> BangunBaris(
    BuildContext context,
    HitunganKeranjang hitungan,
    Keranjang keranjang, {
    bool tampilPembulatan = false,
  }) {
    final teks = Theme.of(context).textTheme;
    final hasil = hitungan.hasil;
    // Diskon pesanan manual = total diskon pesanan − tukar poin (F-16b) − promo pesanan (F-16c).
    final diskonManualPesanan = hasil.diskonPesanan
        .Kurangi(hasil.diskonPoin)
        .Kurangi(hitungan.HitungDiskonPromoPesanan());
    Widget Baris(String label, Uang nilai, {TextStyle? gaya}) => Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      // D-345: nilai paling lebar 65% baris dan mengecil bila perlu, supaya kolom Pesanan yang sempit tidak meluap.
      child: LayoutBuilder(
        builder: (context, b) => Row(
          children: [
            Expanded(child: Text(label, style: gaya ?? teks.bodyMedium)),
            ConstrainedBox(
              constraints: BoxConstraints(maxWidth: b.maxWidth * 0.65),
              child: FittedBox(
                fit: BoxFit.scaleDown,
                alignment: Alignment.centerRight,
                child: TeksUang(nilai, gaya: gaya ?? teks.bodyMedium),
              ),
            ),
          ],
        ),
      ),
    );

    return [
      Baris('Subtotal', hasil.subtotal),
      if (!diskonManualPesanan.BernilaiNol())
        Baris(
          keranjang.diskonPesanan?.persen != null
              ? '${keranjang.diskonPesanan!.AmbilLabel()} pesanan'
              : 'Diskon pesanan',
          Uang.Nol().Kurangi(diskonManualPesanan),
        ),
      for (final p in hitungan.promoTerpakai)
        if (!p.diskonPesanan.BernilaiNol())
          Baris('Promo ${hitungan.AmbilNamaPromo(p)}', Uang.Nol().Kurangi(p.diskonPesanan)),
      if (keranjang.tukarPoin != null)
        Baris('Tukar ${keranjang.tukarPoin!.poin} poin', Uang.Nol().Kurangi(hasil.diskonPoin)),
      if (hitungan.AmbilLabelPoinBerlipat() case final String label)
        Padding(
          padding: const EdgeInsets.symmetric(vertical: TokenJarak.jarak4 / 2),
          child: Row(
            children: [
              Icon(Icons.stars_outlined, size: 18, color: TokenWarna.AmbilDari(context).brand),
              const SizedBox(width: TokenJarak.jarak4),
              Expanded(child: Text(label, style: Theme.of(context).textTheme.bodyMedium)),
            ],
          ),
        ),
      if (!hasil.biayaLayanan.BernilaiNol()) Baris('Biaya layanan', hasil.biayaLayanan),
      // F-17 bagian 3: ongkir & diskonnya dua baris terpisah supaya gratis ongkir terbaca sebagai potongan, bukan
      // sebagai ongkir yang tidak pernah ada.
      if (!hasil.biayaKirim.BernilaiNol()) Baris('Ongkir', hasil.biayaKirim),
      if (!hasil.diskonKirim.BernilaiNol())
        Baris(
          hasil.diskonKirim.Bandingkan(hasil.biayaKirim) == 0 ? 'Gratis ongkir' : 'Diskon ongkir',
          Uang.Nol().Kurangi(hasil.diskonKirim),
        ),
      for (final p in hitungan.pajakDokumen)
        if (hasil.pajak[p.kode] != null && !hasil.pajak[p.kode]!.jumlah.BernilaiNol())
          Baris(
            '${hitungan.labelPajak[p.kode] ?? p.kode} ${FormatAngka.FormatPersen(hitungan.tarifDipakai[p.kode]!.tarif)}',
            hasil.pajak[p.kode]!.jumlah,
          ),
      if (tampilPembulatan && !hasil.pembulatan.BernilaiNol()) Baris('Pembulatan tunai', hasil.pembulatan),
      const SizedBox(height: TokenJarak.jarak4),
      Semantics(
        label: 'Total ${hasil.totalAkhir.FormatRupiah()}',
        excludeSemantics: true,
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.baseline,
          textBaseline: TextBaseline.alphabetic,
          children: [
            Expanded(child: Text('TOTAL', style: teks.titleMedium)),
            Flexible(
              child: FittedBox(
                fit: BoxFit.scaleDown,
                alignment: Alignment.centerRight,
                child: TeksUang(hasil.totalAkhir, gaya: teks.displaySmall),
              ),
            ),
          ],
        ),
      ),
    ];
  }
}

/// Opsi pesanan (kanal, pelanggan, pemesan, ongkir, laundry, racikan) diringkas satu baris; rinciannya dibuka lewat
/// "Ubah". Lima baris opsi 48 dp mendorong item keempat ke luar layar 800 dp (mockup desain 03).
/// Jenis pesanan dan pelanggan sebagai dua sel persegi sebaris yang menyatu dengan kepala keranjang (satu garis
/// pemisah, tanpa pil atau kartu). Sel jenis pesanan membuka daftar datar; sel pelanggan membuka panel pelanggan (F2).
class _StripPesanan extends StatelessWidget {
  const _StripPesanan({
    required this.jenisPesanan,
    required this.kanalSekarang,
    required this.saatJenisPesanan,
    required this.pelanggan,
    required this.saatPelanggan,
    required this.ringkasan,
    required this.terbuka,
    required this.saatUbahOpsi,
  });

  /// Opsi lain (pemesan, kanal, ongkir, laundry, racikan, kursus) = sel ikon ketiga; null = tidak ada opsi lain.
  final VoidCallback? saatUbahOpsi;
  final bool terbuka;
  final String ringkasan;
  final List<KanalPenjualan> jenisPesanan;
  final KanalPenjualan kanalSekarang;
  final ValueChanged<KanalPenjualan>? saatJenisPesanan;
  final PelangganTerpilih? pelanggan;
  final VoidCallback? saatPelanggan;

  static IconData _Ikon(KanalPenjualan k) => switch (k) {
    KanalPenjualan.MakanDiTempat => Icons.restaurant_outlined,
    KanalPenjualan.Antar => Icons.delivery_dining_outlined,
    _ => Icons.shopping_bag_outlined,
  };

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    final gayaSel = teks.bodyMedium?.copyWith(fontWeight: FontWeight.w700);

    Widget Sel({required IconData ikon, required String label, bool tebal = true, bool panah = true}) => ConstrainedBox(
      constraints: const BoxConstraints(minHeight: TokenJarak.targetSentuh),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak8 + 2),
        child: Row(
          children: [
            Icon(ikon, size: TokenJarak.ikonSedang, color: warna.brandGelap),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: tebal ? gayaSel : teks.bodyMedium?.copyWith(color: warna.teksSekunder),
              ),
            ),
            if (panah) Icon(Icons.keyboard_arrow_down, size: TokenJarak.ikonSedang, color: warna.teksSekunder),
          ],
        ),
      ),
    );

    final adaSel = (jenisPesanan.isNotEmpty && saatJenisPesanan != null) || saatPelanggan != null;
    final sel = <Widget>[
      if (jenisPesanan.isNotEmpty && saatJenisPesanan != null)
        Expanded(
          flex: 11,
          child: Semantics(
            label: 'Jenis pesanan',
            container: true,
            child: PopupMenuButton<KanalPenjualan>(
              key: const ValueKey('JenisPesanan'),
              tooltip: 'Jenis pesanan',
              padding: EdgeInsets.zero,
              position: PopupMenuPosition.under,
              shape: RoundedRectangleBorder(side: BorderSide(color: warna.garisInput)),
              color: warna.permukaan,
              onSelected: saatJenisPesanan,
              itemBuilder: (_) => [
                for (final j in jenisPesanan)
                  PopupMenuItem(
                    value: j,
                    height: TokenJarak.targetSentuh,
                    child: Row(
                      children: [
                        Icon(_Ikon(j), size: TokenJarak.ikonSedang, color: warna.brandGelap),
                        const SizedBox(width: TokenJarak.jarak12),
                        Expanded(child: Text(LayananPenjualan.AmbilLabelKanal(j))),
                        if (j == kanalSekarang) Icon(Icons.check, size: TokenJarak.ikonSedang, color: warna.brand),
                      ],
                    ),
                  ),
              ],
              child: Sel(ikon: _Ikon(kanalSekarang), label: LayananPenjualan.AmbilLabelKanal(kanalSekarang)),
            ),
          ),
        ),
      if (saatPelanggan != null)
        Expanded(
          flex: 12,
          child: Semantics(
            button: true,
            label: pelanggan == null ? 'Tambah pelanggan' : 'Pelanggan: ${pelanggan!.nama}',
            excludeSemantics: true,
            child: InkWell(
              key: const ValueKey('PilihPelanggan'),
              onTap: saatPelanggan,
              child: Sel(
                ikon: pelanggan == null ? Icons.person_add_alt_outlined : Icons.person,
                label: pelanggan == null
                    ? '+ Pelanggan'
                    : [pelanggan!.nama, if (pelanggan!.namaTier != null) pelanggan!.namaTier!].join(' | '),
                tebal: pelanggan != null,
                panah: false,
              ),
            ),
          ),
        ),
      if (saatUbahOpsi != null)
        // Tanpa dua sel di atas, opsi lain mengisi satu baris penuh dengan ringkasannya; selain itu hanya ikon.
        if (!adaSel)
          Expanded(
            child: Semantics(
              button: true,
              expanded: terbuka,
              label: terbuka ? 'Tutup pengaturan pesanan' : 'Atur pesanan: $ringkasan',
              excludeSemantics: true,
              child: InkWell(
                key: const ValueKey('UbahOpsiKeranjang'),
                onTap: saatUbahOpsi,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak16),
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(minHeight: TokenJarak.targetSentuh),
                    child: Row(
                      children: [
                        Icon(
                          terbuka ? Icons.expand_less : Icons.tune,
                          size: TokenJarak.ikonSedang,
                          color: warna.brandGelap,
                        ),
                        const SizedBox(width: TokenJarak.jarak8),
                        Expanded(
                          child: Text(ringkasan, maxLines: 1, overflow: TextOverflow.ellipsis, style: gayaSel),
                        ),
                        Text(
                          terbuka ? 'Tutup' : 'Ubah',
                          style: teks.labelMedium?.copyWith(color: warna.brand, fontWeight: FontWeight.w700),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          )
        else
          SizedBox(
            width: TokenJarak.targetSentuh,
            child: Semantics(
              button: true,
              expanded: terbuka,
              label: terbuka ? 'Tutup pengaturan pesanan' : 'Atur pesanan: $ringkasan',
              excludeSemantics: true,
              child: Tooltip(
                message: ringkasan,
                child: InkWell(
                  key: const ValueKey('UbahOpsiKeranjang'),
                  onTap: saatUbahOpsi,
                  child: Icon(
                    terbuka ? Icons.expand_less : Icons.tune,
                    size: TokenJarak.ikonSedang,
                    color: warna.brandGelap,
                  ),
                ),
              ),
            ),
          ),
    ];

    return Container(
      decoration: BoxDecoration(
        color: warna.latar,
        border: Border(
          bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
        ),
      ),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (var i = 0; i < sel.length; i++) ...[
              if (i > 0)
                VerticalDivider(width: TokenJarak.tebalGaris, thickness: TokenJarak.tebalGaris, color: warna.garis),
              sel[i],
            ],
          ],
        ),
      ),
    );
  }
}

class _PanelOpsi extends StatefulWidget {
  const _PanelOpsi({
    required this.ringkasan,
    required this.adaOpsi,
    required this.jenisPesanan,
    required this.kanalSekarang,
    required this.saatJenisPesanan,
    required this.pelanggan,
    required this.saatPelanggan,
    required this.children,
  });

  final String ringkasan;
  final bool adaOpsi;
  final List<KanalPenjualan> jenisPesanan;
  final KanalPenjualan kanalSekarang;
  final ValueChanged<KanalPenjualan>? saatJenisPesanan;
  final PelangganTerpilih? pelanggan;
  final VoidCallback? saatPelanggan;
  final List<Widget> children;

  @override
  State<_PanelOpsi> createState() => _PanelOpsiState();
}

class _PanelOpsiState extends State<_PanelOpsi> {
  bool _terbuka = false;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _StripPesanan(
          jenisPesanan: widget.jenisPesanan,
          kanalSekarang: widget.kanalSekarang,
          saatJenisPesanan: widget.saatJenisPesanan,
          pelanggan: widget.pelanggan,
          saatPelanggan: widget.saatPelanggan,
          ringkasan: widget.ringkasan,
          terbuka: _terbuka,
          saatUbahOpsi: widget.adaOpsi ? () => setState(() => _terbuka = !_terbuka) : null,
        ),
        if (_terbuka && widget.adaOpsi) ...widget.children,
      ],
    );
  }
}

/// D-402: "Dilayani oleh" sebagai satu baris avatar di atas daftar item. Ketuk avatar untuk memilih atau melepas
/// (maks. 5, komisi dibagi rata, sama dengan server). Berlaku untuk semua item di keranjang.
class _BarisStaf extends StatelessWidget {
  const _BarisStaf({required this.staf, required this.terpilih, required this.saatKetuk});

  final List<({String uuid, String nama})> staf;
  final List<String> terpilih;
  final ValueChanged<String> saatKetuk;

  static String AmbilInisial(String nama) {
    final bagian = nama.trim().split(RegExp(r'\s+')).where((b) => b.isNotEmpty).toList();
    if (bagian.isEmpty) {
      return '?';
    }
    return bagian.first.substring(0, 1).toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    return Container(
      key: const ValueKey('BarisStaf'),
      padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak16, vertical: TokenJarak.jarak8),
      decoration: BoxDecoration(
        color: warna.brandTint,
        border: Border(
          bottom: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
        ),
      ),
      child: Row(
        children: [
          Text('Dilayani oleh', style: teks.labelLarge),
          const SizedBox(width: TokenJarak.jarak12),
          Expanded(
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (final s in staf)
                    Padding(
                      padding: const EdgeInsets.only(right: TokenJarak.jarak12),
                      child: _AvatarStaf(
                        nama: s.nama,
                        inisial: AmbilInisial(s.nama),
                        terpilih: terpilih.contains(s.uuid),
                        saatKetuk: () => saatKetuk(s.uuid),
                      ),
                    ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _AvatarStaf extends StatelessWidget {
  const _AvatarStaf({required this.nama, required this.inisial, required this.terpilih, required this.saatKetuk});

  final String nama;
  final String inisial;
  final bool terpilih;
  final VoidCallback saatKetuk;

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    final namaDepan = nama.trim().split(RegExp(r'\s+')).first;
    return Semantics(
      button: true,
      selected: terpilih,
      label: 'Dilayani oleh $nama',
      excludeSemantics: true,
      child: InkWell(
        key: ValueKey('Staf-$nama'),
        borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
        onTap: saatKetuk,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minWidth: 56, minHeight: TokenJarak.targetSentuh),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 36,
                height: 36,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: terpilih ? warna.brand : warna.permukaan,
                  border: Border.all(color: terpilih ? warna.aksen : warna.garisInput, width: terpilih ? 2.5 : 1.5),
                ),
                child: Text(
                  inisial,
                  style: teks.titleSmall?.copyWith(
                    color: terpilih ? Theme.of(context).colorScheme.onPrimary : warna.brand,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              Text(
                namaDepan,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: teks.bodySmall?.copyWith(
                  fontWeight: terpilih ? FontWeight.w700 : FontWeight.w400,
                  color: terpilih ? warna.teksUtama : warna.teksSekunder,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
