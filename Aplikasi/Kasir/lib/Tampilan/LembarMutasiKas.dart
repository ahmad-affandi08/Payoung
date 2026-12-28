import 'dart:async';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:klien_api/KlienApi.dart';
import 'package:mesin_kasir/MesinKasir.dart' show Uang;
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/Penyedia.dart';
import '../Data/BasisData/BasisDataKasir.dart';
import '../Domain/GalatKasir.dart';
import '../Domain/Sesi/LayananPersetujuanJarakJauh.dart';
import '../Domain/Sesi/StafLokal.dart';
import '../Domain/Shift/LayananShift.dart';
import 'BagianBarangBelanjaLaci.dart';
import 'BagianBayarHutangPemasok.dart';
import 'Komponen/MasukanUang.dart';

/// F-06 langkah 4: catat kas masuk/keluar/setoran non-penjualan. Kas keluar di atas batas meminta PIN supervisor
/// (BR-06.4) sebelum disimpan. Kategori dipilih lewat chip (satu-satunya kategori terpilih otomatis) dan isian
/// diperiksa sebelum PIN diminta, supaya supervisor tidak memasukkan PIN untuk formulir yang lalu ditolak. Isi formulir ini ditampilkan bingkai ruang kerja di dalam `PanelTugas` (panel samping
/// atau lembar bawah) yang juga memberi judul; [saatTersimpan] dipanggil setelah mutasi tersimpan.
class LembarMutasiKas extends ConsumerStatefulWidget {
  const LembarMutasiKas({
    super.key,
    required this.shift,
    required this.jenis,
    required this.pencatat,
    required this.saatTersimpan,
  });

  final BarisShift shift;
  final String jenis;
  final StafLokal pencatat;
  final VoidCallback saatTersimpan;

  static String AmbilJudul(String jenis) => switch (jenis) {
    JenisMutasi.masuk => 'Kas masuk',
    JenisMutasi.keluar => 'Kas keluar',
    _ => 'Setoran',
  };

  @override
  ConsumerState<LembarMutasiKas> createState() => _LembarMutasiKasState();
}

class _LembarMutasiKasState extends ConsumerState<LembarMutasiKas> {
  final _jumlah = TextEditingController();
  final _catatan = TextEditingController();
  String? _uuidKategori;
  bool _sibuk = false;
  String? _galat;
  String? _galatKategori;
  Uint8List? _bukti;
  List<BarisBelanjaLaci> _barang = const [];
  List<BiayaBelanjaLaci> _biaya = const [];

  /// D-422: pemasok yang hutangnya dibayar (kategori "Bayar hutang pemasok dari uang laci").
  HutangPemasokPos? _pemasokHutang;

  /// D-387: jumlah kas keluar belanja uang laci mengikuti total barang + biaya sampai kasir mengetik jumlahnya sendiri
  /// (misal ada barang yang baru dicatat nanti di back-office).
  bool _jumlahDiketik = false;

  Future<void> _AmbilBukti() async {
    final foto = await ref.read(penyediaKameraBukti).Ambil();
    if (foto != null && mounted) {
      setState(() => _bukti = foto);
    }
  }

  @override
  void dispose() {
    _jumlah.dispose();
    _catatan.dispose();
    super.dispose();
  }

  /// Kategori yang dipakai: pilihan kasir, atau satu-satunya kategori jenis ini.
  String? _AmbilKategori() {
    if (widget.jenis == JenisMutasi.setoran) {
      return null;
    }
    final daftar = ref.read(penyediaKategori(widget.jenis)).value ?? const <BarisKategoriKas>[];
    return _uuidKategori ?? (daftar.length == 1 ? daftar.single.Uuid : null);
  }

  /// D-381: kategori terpilih adalah kas keluar belanja stok dari uang laci (bagian barang tampil).
  bool _CekBelanjaLaci() {
    final uuid = _AmbilKategori();
    final daftar = widget.jenis == JenisMutasi.setoran
        ? const <BarisKategoriKas>[]
        : (ref.read(penyediaKategori(widget.jenis)).value ?? const <BarisKategoriKas>[]);
    return LayananShift.CekKategoriBelanjaLaci(daftar.where((k) => k.Uuid == uuid).firstOrNull);
  }

  /// D-422: kategori terpilih adalah kas keluar bayar hutang pemasok dari uang laci (pilihan pemasok tampil).
  bool _CekBayarHutang() {
    final uuid = _AmbilKategori();
    final daftar = widget.jenis == JenisMutasi.setoran
        ? const <BarisKategoriKas>[]
        : (ref.read(penyediaKategori(widget.jenis)).value ?? const <BarisKategoriKas>[]);
    return LayananShift.CekKategoriBayarHutangLaci(daftar.where((k) => k.Uuid == uuid).firstOrNull);
  }

  /// D-387: kasir sudah mengisi barang (jumlah × harga) dan biaya, jadi uang yang keluar dari laci terisi sendiri.
  void _IsiJumlahDariBarang() {
    if (_jumlahDiketik) {
      return;
    }
    final total = LayananShift.HitungTotalBarang(_barang).Tambah(LayananShift.HitungTotalBiaya(_biaya));
    MasukanUang.Isi(_jumlah, total.Bandingkan(Uang.Nol()) > 0 ? total : null);
  }

  Future<void> _Simpan() async {
    final layanan = ref.read(penyediaLayananShift);
    final jumlah = MasukanUang.AmbilNilai(_jumlah);
    final uuidKategori = _AmbilKategori();
    final kurangKategori = widget.jenis != JenisMutasi.setoran && uuidKategori == null;
    final belanjaLaci = _CekBelanjaLaci();
    final barang = belanjaLaci ? _barang : const <BarisBelanjaLaci>[];
    final biaya = belanjaLaci ? _biaya : const <BiayaBelanjaLaci>[];
    final totalBiaya = LayananShift.HitungTotalBiaya(biaya);
    final totalBarang = LayananShift.HitungTotalBarang(barang).Tambah(totalBiaya);
    final barangLebih = jumlah != null && totalBarang.Bandingkan(jumlah) > 0;
    final bayarHutang = _CekBayarHutang();
    final pemasok = bayarHutang ? _pemasokHutang : null;
    final hutangLebih = pemasok != null && jumlah != null && jumlah.Bandingkan(Uang.Dari(pemasok.sisaHutang)) > 0;
    if (bayarHutang && pemasok == null || hutangLebih) {
      setState(
        () => _galat = pemasok == null
            ? 'Pilih pemasok yang hutangnya dibayar.'
            : 'Hutang ${pemasok.nama} hanya ${Uang.Dari(pemasok.sisaHutang).FormatRupiah()}. Kurangi jumlahnya.',
      );
      return;
    }
    if (jumlah == null || jumlah.Bandingkan(Uang.Nol()) <= 0 || kurangKategori || barangLebih) {
      setState(() {
        _galat = jumlah == null
            ? 'Isi jumlah kas.'
            : jumlah.Bandingkan(Uang.Nol()) <= 0
            ? 'Jumlah kas harus lebih dari Rp 0.'
            : barangLebih
            ? '${biaya.isEmpty ? 'Total barang' : 'Total barang dan biaya'} ${totalBarang.FormatRupiah()} melebihi uang yang keluar.'
            : null;
        _galatKategori = kurangKategori ? 'Pilih kategori kas terlebih dahulu.' : null;
      });
      return;
    }

    StafLokal? penyetuju;
    if (await layanan.CekButuhPersetujuan(widget.jenis, jumlah)) {
      if (!mounted) {
        return;
      }
      penyetuju = await showDialog<StafLokal>(
        context: context,
        builder: (_) => DialogPinSupervisor(
          nilai: jumlah,
          rincian: [(label: 'Catatan', nilai: _catatan.text.trim().isEmpty ? '-' : _catatan.text.trim())],
        ),
      );
      if (penyetuju == null) {
        return;
      }
    }

    setState(() {
      _sibuk = true;
      _galat = null;
      _galatKategori = null;
    });
    try {
      await layanan.CatatMutasi(
        shift: widget.shift,
        jenis: widget.jenis,
        jumlah: jumlah,
        pencatat: widget.pencatat,
        uuidKategori: uuidKategori,
        catatan: _catatan.text,
        penyetuju: penyetuju,
        bukti: _bukti,
        barang: barang,
        biaya: biaya,
        uuidPemasokHutang: pemasok?.uuid,
      );
      final sesi = ref.read(penyediaSesi.notifier);
      if (mounted) {
        // Konteks akar tetap hidup setelah lembar ditutup, jadi notifikasi tidak ikut hilang bersama lembar.
        final akar = Navigator.of(context, rootNavigator: true).context;
        widget.saatTersimpan();
        if (akar.mounted) {
          UmpanAksi.Berhasil(
            akar,
            '${LembarMutasiKas.AmbilJudul(widget.jenis)} ${jumlah.FormatRupiah()} tercatat'
            '${penyetuju == null ? '' : ', disetujui ${penyetuju.nama}'}'
            '${pemasok == null ? '' : ', hutang ${pemasok.nama} dikurangi'}'
            '${barang.isEmpty ? '' : ', ${barang.length} barang dikirim, dicek server'}'
            '${biaya.isEmpty ? '' : ', biaya ${totalBiaya.FormatRupiah()}'}. Dikirim otomatis ke server.',
          );
        }
      }
      await sesi.Sinkronkan();
    } on GalatKasir catch (galat) {
      if (mounted) {
        setState(() => _galat = galat.pesan);
        unawaited(
          UmpanAksi.Gagal(
            context,
            judul: '${LembarMutasiKas.AmbilJudul(widget.jenis)} belum tercatat',
            pesan: galat.pesan,
          ),
        );
      }
    } finally {
      if (mounted) {
        setState(() => _sibuk = false);
      }
    }
  }

  /// Tambah [nilai] ke jumlah yang sedang diketik (pintasan +10 rb, +20 rb, ...).
  void _TambahJumlah(int nilai) {
    final sekarang = MasukanUang.AmbilNilai(_jumlah) ?? Uang.Nol();
    MasukanUang.Isi(_jumlah, sekarang.Tambah(Uang.DariBulat(nilai)));
    setState(() {
      _jumlahDiketik = true;
      _galat = null;
    });
  }

  static const List<(String, int)> _pintasanNominal = [
    ('+10 rb', 10000),
    ('+20 rb', 20000),
    ('+50 rb', 50000),
    ('+100 rb', 100000),
  ];

  /// D-402: jendela di tengah layar (tablet) atau layar penuh (HP), bukan panel samping. Isi digulir, tombol Simpan dan
  /// jumlahnya menempel di kaki supaya selalu terlihat.
  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final kategori = widget.jenis == JenisMutasi.setoran ? null : ref.watch(penyediaKategori(widget.jenis));
    final bisaFoto = widget.jenis != JenisMutasi.setoran && ref.watch(penyediaKameraBukti).CekTersedia();
    final belanjaLaci = widget.jenis == JenisMutasi.keluar && _CekBelanjaLaci();
    final pertanyaan = switch (widget.jenis) {
      JenisMutasi.keluar => 'Berapa uang yang keluar?',
      JenisMutasi.masuk => 'Berapa uang yang masuk?',
      _ => 'Berapa uang yang disetor?',
    };
    final namaJenis = LembarMutasiKas.AmbilJudul(widget.jenis);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Expanded(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(TokenJarak.jarak24),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(pertanyaan, style: teks.labelLarge),
                const SizedBox(height: TokenJarak.jarak8),
                MasukanUang(
                  pengendali: _jumlah,
                  label: belanjaLaci ? 'Uang keluar dari laci' : 'Jumlah',
                  galat: _galat,
                  autofocus: true,
                  besar: true,
                  keterangan: belanjaLaci && !_jumlahDiketik && (_barang.isNotEmpty || _biaya.isNotEmpty)
                      ? 'Terisi otomatis dari total barang dan biaya. Ubah bila uang yang keluar lebih besar.'
                      : null,
                  saatBerubah: (teks) => setState(() => _jumlahDiketik = teks.trim().isNotEmpty),
                ),
                if (!belanjaLaci) ...[
                  const SizedBox(height: TokenJarak.jarak8),
                  Wrap(
                    spacing: TokenJarak.jarak8,
                    runSpacing: TokenJarak.jarak8,
                    children: [
                      for (final (label, nilai) in _pintasanNominal)
                        ActionChip(label: Text(label), onPressed: _sibuk ? null : () => _TambahJumlah(nilai)),
                    ],
                  ),
                ],
                if (kategori != null) ...[
                  const SizedBox(height: TokenJarak.jarak16),
                  kategori.when(
                    loading: () => const LinearProgressIndicator(),
                    error: (galat, _) => Text('$galat'),
                    data: (daftar) => daftar.isEmpty
                        ? const Text('Belum ada kategori. Minta admin menambahkannya di back-office menu Shift & kas.')
                        : _PilihanKategori(
                            daftar: daftar,
                            terpilih: _uuidKategori ?? (daftar.length == 1 ? daftar.single.Uuid : null),
                            galat: _galatKategori,
                            saatDipilih: (uuid) => setState(() {
                              _uuidKategori = uuid;
                              _galatKategori = null;
                            }),
                          ),
                  ),
                ],
                if (_CekBayarHutang()) ...[
                  const SizedBox(height: TokenJarak.jarak16),
                  BagianBayarHutangPemasok(
                    terpilih: _pemasokHutang,
                    nonaktif: _sibuk,
                    saatDipilih: (p) => setState(() {
                      _pemasokHutang = p;
                      _galat = null;
                      if (!_jumlahDiketik) {
                        MasukanUang.Isi(_jumlah, Uang.Dari(p.sisaHutang));
                      }
                    }),
                  ),
                ],
                if (belanjaLaci) ...[
                  const SizedBox(height: TokenJarak.jarak16),
                  ListenableBuilder(
                    listenable: _jumlah,
                    builder: (_, _) => BagianBarangBelanjaLaci(
                      barang: _barang,
                      biaya: _biaya,
                      kategoriBiaya: [
                        for (final k in ref.watch(penyediaKategori(widget.jenis)).value ?? const <BarisKategoriKas>[])
                          if (!LayananShift.namaKategoriBelanjaLaci.contains(k.Nama)) k,
                      ],
                      uangKeluar: MasukanUang.AmbilNilai(_jumlah),
                      nonaktif: _sibuk,
                      saatBerubah: (daftar) => setState(() {
                        _barang = daftar;
                        _galat = null;
                        _IsiJumlahDariBarang();
                      }),
                      saatBiayaBerubah: (daftar) => setState(() {
                        _biaya = daftar;
                        _galat = null;
                        _IsiJumlahDariBarang();
                      }),
                    ),
                  ),
                ],
                const SizedBox(height: TokenJarak.jarak16),
                TextField(
                  controller: _catatan,
                  maxLength: 255,
                  decoration: const InputDecoration(labelText: 'Catatan (opsional)', border: OutlineInputBorder()),
                ),
                if (bisaFoto)
                  if (_bukti case final foto?)
                    Row(
                      children: [
                        ClipRRect(
                          borderRadius: BorderRadius.circular(TokenJarak.radiusKontrol),
                          child: Image.memory(foto, width: 56, height: 56, fit: BoxFit.cover),
                        ),
                        const SizedBox(width: 12),
                        const Expanded(child: Text('Foto bukti terlampir')),
                        TextButton(
                          onPressed: _sibuk ? null : () => setState(() => _bukti = null),
                          child: const Text('Hapus'),
                        ),
                      ],
                    )
                  else
                    Align(
                      alignment: Alignment.centerLeft,
                      child: OutlinedButton.icon(
                        onPressed: _sibuk ? null : _AmbilBukti,
                        icon: const Icon(Icons.photo_camera_outlined),
                        label: const Text('Foto bukti / nota (opsional)'),
                      ),
                    ),
              ],
            ),
          ),
        ),
        KakiPanelTugas(
          anak: Row(
            children: [
              ListenableBuilder(
                listenable: _jumlah,
                builder: (_, _) {
                  final nilai = MasukanUang.AmbilNilai(_jumlah);
                  if (nilai == null || nilai.Bandingkan(Uang.Nol()) <= 0) {
                    return const SizedBox.shrink();
                  }
                  return Padding(
                    padding: const EdgeInsets.only(right: TokenJarak.jarak16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          widget.jenis == JenisMutasi.masuk ? 'Uang masuk' : 'Uang keluar',
                          style: teks.bodySmall?.copyWith(color: warna.teksSekunder),
                        ),
                        Text(
                          nilai.FormatRupiah(),
                          style: teks.titleLarge?.copyWith(
                            fontWeight: FontWeight.w700,
                            fontFeatures: const [FontFeature.tabularFigures()],
                          ),
                        ),
                      ],
                    ),
                  );
                },
              ),
              Expanded(
                child: SizedBox(
                  height: 56,
                  child: FilledButton(
                    onPressed: _sibuk ? null : _Simpan,
                    child: Text(_sibuk ? 'Menyimpan…' : 'Simpan ${namaJenis.toLowerCase()}'),
                  ),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Kategori kas sebagai ubin besar berikon (D-402): satu ketukan, semua terlihat tanpa membuka dropdown. Tetap
/// `ChoiceChip` supaya terbaca sebagai pilihan tunggal oleh pembaca layar.
class _PilihanKategori extends StatelessWidget {
  const _PilihanKategori({
    required this.daftar,
    required this.terpilih,
    required this.galat,
    required this.saatDipilih,
  });

  final List<BarisKategoriKas> daftar;
  final String? terpilih;
  final String? galat;
  final ValueChanged<String> saatDipilih;

  /// Ikon menurut kata di nama kategori; kategori buatan sendiri memakai ikon umum.
  static IconData AmbilIkon(String nama) {
    final n = nama.toLowerCase();
    if (n.contains('belanja') || n.contains('stok') || n.contains('bahan')) {
      return Icons.shopping_bag_outlined;
    }
    if (n.contains('parkir') || n.contains('bensin') || n.contains('transport') || n.contains('kirim')) {
      return Icons.local_shipping_outlined;
    }
    if (n.contains('bersih') || n.contains('sampah')) {
      return Icons.cleaning_services_outlined;
    }
    if (n.contains('upah') || n.contains('gaji') || n.contains('kasbon')) {
      return Icons.person_outline;
    }
    if (n.contains('listrik') || n.contains('air') || n.contains('pulsa') || n.contains('internet')) {
      return Icons.bolt_outlined;
    }
    if (n.contains('setor') || n.contains('modal')) {
      return Icons.account_balance_wallet_outlined;
    }
    return Icons.receipt_long_outlined;
  }

  @override
  Widget build(BuildContext context) {
    final warna = TokenWarna.AmbilDari(context);
    final teks = Theme.of(context).textTheme;
    return Semantics(
      container: true,
      label: 'Kategori',
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Untuk apa?', style: teks.labelLarge),
          const SizedBox(height: TokenJarak.jarak8),
          LayoutBuilder(
            builder: (context, batas) {
              const jarak = TokenJarak.jarak8;
              final kolom = batas.maxWidth >= 520 ? 3 : 2;
              final lebar = (batas.maxWidth - jarak * (kolom - 1)) / kolom;
              return Wrap(
                spacing: jarak,
                runSpacing: jarak,
                children: [
                  for (final k in daftar)
                    SizedBox(
                      width: lebar,
                      height: 84,
                      child: ChoiceChip(
                        showCheckmark: false,
                        selected: k.Uuid == terpilih,
                        onSelected: (_) => saatDipilih(k.Uuid),
                        selectedColor: warna.brand,
                        backgroundColor: warna.permukaan,
                        side: BorderSide(color: k.Uuid == terpilih ? warna.brand : warna.garisInput, width: 1.5),
                        padding: const EdgeInsets.all(TokenJarak.jarak8),
                        labelPadding: EdgeInsets.zero,
                        label: SizedBox(
                          width: lebar - TokenJarak.jarak16 - 3,
                          child: Column(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: [
                              Icon(
                                AmbilIkon(k.Nama),
                                size: 26,
                                color: k.Uuid == terpilih ? Theme.of(context).colorScheme.onPrimary : warna.brand,
                              ),
                              const SizedBox(height: TokenJarak.jarak4),
                              Text(
                                LayananShift.AmbilNamaKategoriTampil(k.Nama),
                                maxLines: 2,
                                textAlign: TextAlign.center,
                                overflow: TextOverflow.ellipsis,
                                style: teks.bodyMedium?.copyWith(
                                  fontWeight: FontWeight.w700,
                                  color: k.Uuid == terpilih ? Theme.of(context).colorScheme.onPrimary : warna.teksUtama,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                ],
              );
            },
          ),
          if (galat != null) ...[const SizedBox(height: 4), Text(galat!, style: TextStyle(color: warna.bahaya))],
        ],
      ),
    );
  }
}

/// Audit kemudahan pakai #25 (D-38): minta penyetuju dengan persetujuan berlaku sementara. Bila penyetuju yang sama
/// sudah memasukkan PIN untuk izin ini dalam [PersetujuanSementara.berlaku] terakhir (kasir sama, penyetuju masih
/// ber-izin), langsung dipakai tanpa dialog. Hanya untuk diskon & tempo; void/retur/kas/laci tetap [showDialog] biasa.
Future<StafLokal?> MintaPenyetujuSementara(BuildContext context, DialogPinSupervisor dialog) async {
  final wadah = ProviderScope.containerOf(context, listen: false);
  final kasir = wadah.read(penyediaSesi).kasir;
  final kunci = dialog.hanyaPemilik ? 'Pemilik' : dialog.izin;
  final sementara = wadah.read(penyediaPersetujuanSementara.notifier);
  if (kasir != null) {
    final tersimpan = sementara.Ambil(kunci, kasir.uuid);
    final masihBerizin = (wadah.read(penyediaStaf).value ?? const <StafLokal>[]).any(
      (s) => s.uuid == tersimpan?.uuid && (dialog.hanyaPemilik ? s.pemilik : s.PunyaIzin(dialog.izin)),
    );
    if (tersimpan != null && masihBerizin) {
      return tersimpan;
    }
  }
  return showDialog<StafLokal>(
    context: context,
    builder: (_) => DialogPinSupervisor(
      izin: dialog.izin,
      pesan: dialog.pesan,
      hanyaPemilik: dialog.hanyaPemilik,
      judul: dialog.judul,
      nilai: dialog.nilai,
      rincian: dialog.rincian,
      judulDialog: dialog.judulDialog,
      pesanKosong: dialog.pesanKosong,
      bolehJarakJauh: dialog.bolehJarakJauh,
      saatPinBerhasil: kasir == null ? null : (staf) => sementara.Catat(kunci, staf, kasir.uuid),
    ),
  );
}

/// Pilih penyetuju lalu masukkan PIN-nya. Hasil = staf yang lolos PIN. Bawaan untuk kas keluar (BR-06.4, izin
/// `kas.keluar.setujui`); dipakai juga untuk diskon di atas batas (BR-07.3, izin `penjualan.diskon.setujui`, atau hanya
/// Pemilik lewat [hanyaPemilik]).
///
/// X4: bila fitur persetujuan jarak jauh aktif, kasir bisa memilih "Minta persetujuan jarak jauh": permintaan
/// ([judul], [pesan], [nilai], [rincian]) dikirim ke Aplikasi Owner lalu dialog menunggu keputusan; disetujui = hasil
/// dialog adalah penyetuju itu, ditolak/kedaluwarsa = alasan tampil dan kasir bisa kembali memilih PIN.
///
/// Audit kemudahan pakai #25: bila hanya satu staf yang berhak, ia langsung terpilih (papan PIN tampil seketika).
class DialogPinSupervisor extends ConsumerStatefulWidget {
  const DialogPinSupervisor({
    super.key,
    this.izin = IzinKasir.kasKeluarSetujui,
    this.pesan = 'Kas keluar ini di atas batas. Pilih supervisor yang menyetujui.',
    this.hanyaPemilik = false,
    this.judul,
    this.nilai,
    this.rincian = const [],
    this.judulDialog = 'Persetujuan supervisor',
    this.pesanKosong,
    this.bolehJarakJauh = true,
    this.saatPinBerhasil,
  });

  final String izin;
  final String pesan;
  final bool hanyaPemilik;

  /// Judul permintaan jarak jauh (null = judul bawaan per izin).
  final String? judul;

  /// Nilai uang yang dimintakan persetujuannya (ditampilkan di Aplikasi Owner).
  final Uang? nilai;
  final List<({String label, String nilai})> rincian;

  /// Judul dialog (misal "PIN apoteker" untuk penyerahan obat keras, Apotek §9.5).
  final String judulDialog;

  /// Pesan bila tidak ada staf ber-[izin] di perangkat ini (null = pesan bawaan supervisor/pemilik).
  final String? pesanKosong;

  /// False = tombol persetujuan jarak jauh (X4) tidak ditawarkan, misal penyerahan obat keras yang wajib dilakukan
  /// apoteker di tempat.
  final bool bolehJarakJauh;

  /// Dipanggil setelah PIN penyetuju benar (bukan persetujuan jarak jauh), misalnya untuk [MintaPenyetujuSementara].
  final ValueChanged<StafLokal>? saatPinBerhasil;

  @override
  ConsumerState<DialogPinSupervisor> createState() => _DialogPinSupervisorState();
}

class _DialogPinSupervisorState extends ConsumerState<DialogPinSupervisor> {
  StafLokal? _dipilih;
  bool _sibuk = false;
  String? _galat;

  /// X4: fitur aktif (dari keadaan lokal, lalu disegarkan dari server saat dialog dibuka).
  bool _jarakJauhTersedia = false;

  /// Permintaan jarak jauh yang sedang ditunggu (null = tidak menunggu).
  PermintaanPersetujuanPos? _menunggu;
  StreamSubscription<PermintaanPersetujuanPos>? _pantau;

  LayananPersetujuanJarakJauh get _jarakJauh => ref.read(penyediaLayananPersetujuanJarakJauh);

  @override
  void initState() {
    super.initState();
    // Tampil dari keadaan lokal dulu (cepat, juga saat offline), lalu tanya server sekali: fitur yang baru diaktifkan di
    // konsol langsung muncul tanpa kasir menekan "Perbarui data kasir".
    final layanan = _jarakJauh;
    // P2: PIN/izin penyetuju yang baru diubah di back-office ikut berlaku (data staf disegarkan sekali, bila online).
    unawaited(ref.read(penyediaSesi.notifier).SegarkanStafUntukPin());
    unawaited(
      layanan.CekTersedia().then((ada) async {
        if (mounted) {
          setState(() => _jarakJauhTersedia = ada);
        }
        final terbaru = await layanan.SegarkanTersedia();
        if (mounted && terbaru != _jarakJauhTersedia) {
          setState(() => _jarakJauhTersedia = terbaru);
        }
      }),
    );
  }

  @override
  void dispose() {
    unawaited(_pantau?.cancel());
    final menunggu = _menunggu;
    if (menunggu != null && !menunggu.selesai) {
      unawaited(_jarakJauh.Batalkan(menunggu.uuid));
    }
    super.dispose();
  }

  Future<void> _Periksa(StafLokal staf, String pin) async {
    setState(() {
      _sibuk = true;
      _galat = null;
    });
    try {
      final hasil = await ref.read(penyediaLayananMasuk).Masuk(staf, pin);
      widget.saatPinBerhasil?.call(hasil);
      if (mounted) {
        Navigator.of(context).pop(hasil);
      }
    } on GalatKasir catch (galat) {
      if (mounted) {
        setState(() => _galat = galat.pesan);
      }
    } finally {
      if (mounted) {
        setState(() => _sibuk = false);
      }
    }
  }

  Future<void> _MintaJarakJauh() async {
    final pemohon = ref.read(penyediaSesi).kasir;
    if (pemohon == null) {
      return;
    }
    setState(() {
      _sibuk = true;
      _galat = null;
    });
    try {
      final permintaan = await _jarakJauh.Ajukan(
        pemohon: pemohon,
        izin: widget.izin,
        hanyaPemilik: widget.hanyaPemilik,
        judul: widget.judul ?? LayananPersetujuanJarakJauh.AmbilJudulBawaan(widget.hanyaPemilik ? null : widget.izin),
        nilai: widget.nilai,
        rincian: [(label: 'Keterangan', nilai: widget.pesan), ...widget.rincian],
      );
      if (!mounted) {
        return;
      }
      setState(() => _menunggu = permintaan);
      _pantau = _jarakJauh.Pantau(permintaan.uuid).listen(
        _SaatStatus,
        onError: (Object galat) {
          if (mounted) {
            setState(() {
              _galat = galat is GalatKasir ? galat.pesan : 'Status persetujuan tidak bisa dibaca. Coba lagi.';
              _menunggu = null;
            });
          }
        },
      );
    } on GalatKasir catch (galat) {
      if (mounted) {
        setState(() => _galat = galat.pesan);
      }
    } finally {
      if (mounted) {
        setState(() => _sibuk = false);
      }
    }
  }

  void _SaatStatus(PermintaanPersetujuanPos status) {
    if (!mounted) {
      return;
    }
    if (status.status == PermintaanPersetujuanPos.disetujui && status.penyetuju != null) {
      _menunggu = status;
      Navigator.of(context).pop(LayananPersetujuanJarakJauh.KeStaf(status.penyetuju!));
      return;
    }
    setState(() {
      if (status.selesai) {
        _menunggu = null;
        _galat = switch (status.status) {
          PermintaanPersetujuanPos.ditolak =>
            'Ditolak ${status.namaPemutus ?? ''}: ${status.alasanTolak ?? 'tanpa alasan'}',
          _ => 'Permintaan ${status.labelStatus.toLowerCase()}. Minta lagi atau pakai PIN penyetuju.',
        };
      } else {
        _menunggu = status;
      }
    });
  }

  Future<void> _BerhentiMenunggu() async {
    final menunggu = _menunggu;
    await _pantau?.cancel();
    _pantau = null;
    setState(() => _menunggu = null);
    if (menunggu != null) {
      await _jarakJauh.Batalkan(menunggu.uuid);
    }
  }

  @override
  Widget build(BuildContext context) {
    final supervisor = (ref.watch(penyediaStaf).value ?? const <StafLokal>[])
        .where((s) => widget.hanyaPemilik ? s.pemilik : s.PunyaIzin(widget.izin))
        .toList();
    final warna = TokenWarna.AmbilDari(context);
    final menunggu = _menunggu;
    // Data staf bisa disegarkan saat dialog terbuka: pakai versi terbaru staf yang dipilih, dan bila ia tidak lagi
    // berhak, kembali ke pilihan penyetuju.
    final dipilihTerbaru = _dipilih == null ? null : supervisor.where((s) => s.uuid == _dipilih!.uuid).firstOrNull;
    final dipilih = dipilihTerbaru ?? (supervisor.length == 1 ? supervisor.single : null);
    final tombolJarakJauh = _jarakJauhTersedia && widget.bolehJarakJauh
        ? FilledButton.tonalIcon(
            onPressed: _sibuk ? null : () => unawaited(_MintaJarakJauh()),
            icon: const Icon(Icons.phone_iphone),
            label: const Text('Minta persetujuan jarak jauh'),
          )
        : null;
    // Tepi dialog diperkecil agar papan PIN (3 × 96dp) muat di layar 360dp tanpa terpotong.
    return AlertDialog(
      insetPadding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak16, vertical: TokenJarak.jarak24),
      contentPadding: const EdgeInsets.fromLTRB(
        TokenJarak.jarak16,
        TokenJarak.jarak16,
        TokenJarak.jarak16,
        TokenJarak.jarak24,
      ),
      title: Text(menunggu == null ? widget.judulDialog : 'Menunggu persetujuan'),
      content: SingleChildScrollView(
        child: menunggu != null
            ? Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const LinearProgressIndicator(),
                  const SizedBox(height: 12),
                  Text(
                    'Permintaan "${menunggu.judul}" sudah dikirim ke Aplikasi Owner. Tunggu keputusan pemilik atau '
                    'supervisor. Berlaku 10 menit.',
                  ),
                ],
              )
            : dipilih == null
            ? Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(widget.pesan),
                  const SizedBox(height: 12),
                  if (supervisor.isEmpty)
                    Text(
                      widget.pesanKosong ??
                          (widget.hanyaPemilik
                              ? 'Pemilik belum terdaftar di perangkat ini.'
                              : 'Tidak ada supervisor di outlet ini.'),
                      style: TextStyle(color: warna.bahaya),
                    ),
                  for (final s in supervisor)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 4),
                      child: OutlinedButton(onPressed: () => setState(() => _dipilih = s), child: Text(s.nama)),
                    ),
                  if (tombolJarakJauh != null) ...[const SizedBox(height: 8), tombolJarakJauh],
                  if (_galat != null) ...[
                    const SizedBox(height: 8),
                    Text(_galat!, style: TextStyle(color: warna.bahaya)),
                  ],
                ],
              )
            : Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text('PIN ${dipilih.nama}'),
                  const SizedBox(height: 8),
                  PapanPin(saatSelesai: (pin) => _Periksa(dipilih, pin), sibuk: _sibuk, pesanGalat: _galat),
                  // Terpilih otomatis: alasan persetujuan di bawah papan PIN supaya tombol angka tetap muat di 360dp.
                  if (_dipilih == null) ...[
                    const SizedBox(height: 8),
                    Text(
                      widget.pesan,
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(color: warna.teksSekunder),
                    ),
                  ],
                  if (_dipilih == null && tombolJarakJauh != null) ...[const SizedBox(height: 8), tombolJarakJauh],
                  if (_dipilih != null && supervisor.length > 1)
                    TextButton(
                      onPressed: _sibuk ? null : () => setState(() => _dipilih = null),
                      child: const Text('Pilih penyetuju lain'),
                    ),
                ],
              ),
      ),
      actions: [
        if (menunggu != null)
          TextButton(onPressed: () => unawaited(_BerhentiMenunggu()), child: const Text('Berhenti menunggu'))
        else
          TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Batal')),
      ],
    );
  }
}
