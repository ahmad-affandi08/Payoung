import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:klien_api/KlienApi.dart';
import 'package:mesin_kasir/MesinKasir.dart';
import 'package:sistem_desain/SistemDesain.dart';

import '../Aplikasi/Penyedia.dart';
import '../Data/BasisData/BasisDataKasir.dart';
import '../Data/RepositoriPenjualan.dart';
import '../Domain/GalatKasir.dart';
import '../Domain/Penjualan/KonteksPenjualan.dart';
import '../Domain/Penjualan/LayananVoidPenjualan.dart';
import 'Komponen/FormatAngka.dart';
import 'Komponen/FormatWaktu.dart';
import 'RuangKerja/BagianKerja.dart';
import 'RuangKerja/IsiAreaKerja.dart';
import 'Struk/BagianCetakUlangTiket.dart';
import 'Struk/TombolKirimStruk.dart';
import 'Struk/TombolStrukTamu.dart';

/// Pesan tetap bila riwayat gagal dimuat; detail galat hanya ke log (tidak menampilkan teks exception ke kasir).
const String pesanGagalMuat = 'Riwayat transaksi tidak bisa dimuat. Coba lagi.';

void CatatGalat(String konteks, Object galat, StackTrace? jejak) =>
    debugPrint('LayarRiwayat: gagal memuat $konteks: $galat${jejak == null ? '' : '\n$jejak'}');

/// Detail baris & pembayaran satu penjualan lokal.
final penyediaDetailPenjualan =
    FutureProvider.family<({List<BarisPenjualanDetail> detail, List<BarisPenjualanPembayaran> pembayaran}), String>((
      ref,
      uuid,
    ) async {
      final repo = ref.watch(penyediaRepositoriPenjualan);
      return (detail: await repo.AmbilDetail(uuid), pembayaran: await repo.AmbilPembayaran(uuid));
    });

/// Riwayat transaksi perangkat hari ini (Rincian F-07c) dengan status sinkron per transaksi: Terkirim, Belum terkirim
/// (masih di outbox), atau Perlu tindakan (ditolak server; kirim ulang dari layar Sinkron). Status selalu berteks.
/// F-09 fase 1: "Void transaksi" untuk transaksi `Lunas` shift yang masih terbuka ([saatVoid]), "Retur dari struk"
/// ([saatRetur]), dan daftar retur hari ini. Void & retur dibuka sebagai panel tugas oleh bingkai ruang kerja.
///
/// D-382 (rancangan A + C): kartu angka hari ini (penjualan, tunai, nontunai, void & retur), cari nomor/nominal/menu,
/// filter cara bayar dan status bercacah, daftar dikelompokkan per jam dengan ikon cara bayar dan ringkasan isi, dan
/// rincian berupa struk. Layar lebar: rincian di panel kanan. HP: rincian dibuka sebagai lembar bawah. Pintasan
/// pesanan (pre-order, toko online, reservasi, servis, cucian) dilipat ke satu tombol "Pesanan lain".
class LayarRiwayat extends ConsumerStatefulWidget {
  const LayarRiwayat({
    super.key,
    this.saatVoid,
    this.saatRetur,
    this.saatReturStruk,
    this.saatAmbilPreOrder,
    this.saatPesananOnline,
    this.saatReservasi,
    this.saatReservasiMeja,
    this.saatServis,
    this.saatCucian,
  });

  /// Buka lembar void untuk Uuid penjualan.
  final ValueChanged<String>? saatVoid;

  /// Buka lembar retur dari struk.
  final VoidCallback? saatRetur;

  /// Audit kemudahan pakai #10: buka lembar retur/tukar langsung untuk nomor struk baris riwayat (tanpa mengetik).
  final ValueChanged<String>? saatReturStruk;

  /// F-12 bagian 2: buka lembar cari & ambil pre-order.
  final VoidCallback? saatAmbilPreOrder;

  /// F-17: pesanan toko online yang menunggu ditagihkan.
  final VoidCallback? saatPesananOnline;

  /// F-07 mode service: buka lembar antrian reservasi hari ini.
  final VoidCallback? saatReservasi;

  /// FnB reservasi meja + uang muka (D-145): buka lembar antrian reservasi meja hari ini.
  final VoidCallback? saatReservasiMeja;

  /// Bengkel bagian 2: buka lembar perintah kerja siap tagih.
  final VoidCallback? saatServis;

  /// Laundry: buka lembar daftar cucian (null = laundry belum aktif).
  final VoidCallback? saatCucian;

  /// Label status dokumen penjualan selain `Lunas` (selalu berteks, bukan hanya warna).
  static String? AmbilLabelStatusDokumen(String status) => switch (status) {
    StatusPenjualanLokal.divoid => 'Void',
    StatusPenjualanLokal.direturSebagian => 'Diretur sebagian',
    StatusPenjualanLokal.diretur => 'Diretur',
    _ => null,
  };

  static ({IconData ikon, String teks, NadaStatus nada}) AmbilStatus(StatusSinkronPenjualan status) => switch (status) {
    StatusSinkronPenjualan.Terkirim => (ikon: Icons.cloud_done_outlined, teks: 'Terkirim', nada: NadaStatus.Sukses),
    StatusSinkronPenjualan.BelumTerkirim => (
      ikon: Icons.cloud_upload_outlined,
      teks: 'Belum terkirim',
      nada: NadaStatus.Peringatan,
    ),
    StatusSinkronPenjualan.PerluTindakan => (
      ikon: Icons.error_outline,
      teks: 'Perlu tindakan',
      nada: NadaStatus.Bahaya,
    ),
  };

  /// Penjualan yang masih bisa diretur dari riwayat: bukan void dan belum diretur seluruhnya.
  static bool CekBisaDiretur(BarisPenjualan p) =>
      p.Status != StatusPenjualanLokal.divoid && p.Status != StatusPenjualanLokal.diretur;

  /// Audit kemudahan pakai #10 + D-382: cocokkan kata cari (tanpa beda huruf besar/kecil) dengan sebagian nomor struk,
  /// nomor antrian, nama pemesan, nama menu, atau nominal total (angka saja, titik ribuan diabaikan, misal "45.000").
  static bool CekCocokCari(RiwayatPenjualan r, String kata) {
    final cari = kata.trim().toLowerCase();
    if (cari.isEmpty) {
      return true;
    }
    final p = r.penjualan;
    if (p.Nomor.toLowerCase().contains(cari) ||
        (p.NomorAntrian?.toLowerCase().contains(cari) ?? false) ||
        (p.NamaPemesan?.toLowerCase().contains(cari) ?? false) ||
        r.isi.any((b) => b.nama.toLowerCase().contains(cari))) {
      return true;
    }
    final angka = cari.replaceAll('.', '').replaceAll(' ', '');
    if (angka.isEmpty || !RegExp(r'^\d+$').hasMatch(angka)) {
      return false;
    }
    return Uang.Dari(p.TotalAkhir).FormatRupiah().replaceAll(RegExp(r'[^0-9,]'), '').split(',').first.contains(angka);
  }

  /// D-382: ikon cara bayar di baris riwayat; lebih dari satu jenis = bayar campuran.
  static IconData AmbilIkonMetode(List<String> jenis) {
    final unik = jenis.toSet();
    if (unik.length > 1) {
      return Icons.call_split;
    }
    return switch (unik.firstOrNull) {
      JenisMetodeBayar.tunai => Icons.payments_outlined,
      JenisMetodeBayar.qrisStatis || JenisMetodeBayar.qrisDinamis || JenisMetodeBayar.qrisEdc => Icons.qr_code_2,
      JenisMetodeBayar.edc => Icons.credit_card,
      JenisMetodeBayar.transfer => Icons.account_balance_outlined,
      JenisMetodeBayar.ewallet => Icons.account_balance_wallet_outlined,
      JenisMetodeBayar.tempo => Icons.schedule,
      JenisMetodeBayar.deposit => Icons.savings_outlined,
      JenisMetodeBayar.giftCard => Icons.card_giftcard,
      _ => Icons.receipt_long_outlined,
    };
  }

  /// D-382: ringkasan isi satu baris ("Kopi Susu ×2, Croissant"); jumlah 1 tidak ditulis.
  static String RingkasIsi(List<({String nama, Kuantitas jumlah})> isi) => isi
      .map((b) {
        final jumlah = FormatAngka.FormatJumlah(b.jumlah);
        return jumlah == '1' ? b.nama : '${b.nama} ×$jumlah';
      })
      .join(', ');

  /// D-382: kelompokkan daftar (urut terbaru dulu) per jam lokal pembuatan, urutan dipertahankan.
  static List<({int jam, List<RiwayatPenjualan> anggota})> KelompokkanPerJam(List<RiwayatPenjualan> daftar) {
    final hasil = <({int jam, List<RiwayatPenjualan> anggota})>[];
    for (final r in daftar) {
      final jam = r.penjualan.DibuatPada.toLocal().hour;
      if (hasil.isEmpty || hasil.last.jam != jam) {
        hasil.add((jam: jam, anggota: [r]));
      } else {
        hasil.last.anggota.add(r);
      }
    }
    return hasil;
  }

  @override
  ConsumerState<LayarRiwayat> createState() => _LayarRiwayatState();
}

/// Kunci filter status; filter cara bayar memakai nama metode apa adanya.
const String _saringVoidRetur = '#void-retur';
const String _saringBelumTerkirim = '#belum-terkirim';

class _LayarRiwayatState extends ConsumerState<LayarRiwayat> {
  final _cari = TextEditingController();

  /// D-40: transaksi yang rinciannya tampil di panel kanan (layar lebar). Null = transaksi teratas.
  String? _uuidTerpilih;

  /// D-382: filter aktif (null = semua).
  String? _saring;

  @override
  void dispose() {
    _cari.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final saatVoid = widget.saatVoid;
    final saatReturStruk = widget.saatReturStruk;
    final riwayat = ref.watch(penyediaRiwayatHariIni);
    final semua = riwayat.value ?? const <RiwayatPenjualan>[];
    final retur = ref.watch(penyediaReturHariIni).value ?? const <RiwayatRetur>[];
    final shiftAktif = ref.watch(penyediaShiftAktif).value;
    final konteks = ref.watch(penyediaKonteksPenjualan).value;
    final hariIni = konteks?.HitungTanggalBisnis(ref.read(penyediaJam)());
    final dipilih = ref.watch(penyediaTanggalRiwayat);
    final tanggal = dipilih ?? hariIni;
    final lampau = dipilih != null && dipilih != hariIni;

    // Cacah filter dari semua transaksi tanggal ini (bukan hasil cari) supaya angkanya tidak melompat saat mengetik.
    final perMetode = <String, int>{};
    for (final r in semua) {
      for (final nama in r.metode.toSet()) {
        perMetode[nama] = (perMetode[nama] ?? 0) + 1;
      }
    }
    final jumlahMasalah = semua.where((r) => LayarRiwayat.AmbilLabelStatusDokumen(r.penjualan.Status) != null).length;
    final jumlahBelum = semua.where((r) => r.status != StatusSinkronPenjualan.Terkirim).length;
    final saring = switch (_saring) {
      _saringVoidRetur when jumlahMasalah > 0 => _saringVoidRetur,
      _saringBelumTerkirim when jumlahBelum > 0 => _saringBelumTerkirim,
      final nama? when perMetode.containsKey(nama) => nama,
      _ => null,
    };
    bool CekSaring(RiwayatPenjualan r) => switch (saring) {
      null => true,
      _saringVoidRetur => LayarRiwayat.AmbilLabelStatusDokumen(r.penjualan.Status) != null,
      _saringBelumTerkirim => r.status != StatusSinkronPenjualan.Terkirim,
      final nama => r.metode.contains(nama),
    };
    final daftar = semua.where((r) => LayarRiwayat.CekCocokCari(r, _cari.text) && CekSaring(r)).toList();
    final filter = <({String? kunci, String label, int jumlah})>[
      (kunci: null, label: 'Semua', jumlah: semua.length),
      for (final e in perMetode.entries.toList()..sort((a, b) => b.value.compareTo(a.value)))
        (kunci: e.key, label: e.key, jumlah: e.value),
      if (jumlahMasalah > 0) (kunci: _saringVoidRetur, label: 'Void & retur', jumlah: jumlahMasalah),
      if (jumlahBelum > 0) (kunci: _saringBelumTerkirim, label: 'Belum terkirim', jumlah: jumlahBelum),
    ];

    VoidCallback? AmbilSaatVoid(RiwayatPenjualan r) =>
        saatVoid != null && LayananVoidPenjualan.CekBisaDivoid(r.penjualan, shiftAktif)
        ? () => saatVoid(r.penjualan.Uuid)
        : null;
    VoidCallback? AmbilSaatRetur(RiwayatPenjualan r) =>
        saatReturStruk != null && LayarRiwayat.CekBisaDiretur(r.penjualan)
        ? () => saatReturStruk(r.penjualan.Nomor)
        : null;

    return LayoutBuilder(
      builder: (context, batas) {
        // D-40: di area kerja lebar, daftar di kiri dan rincian transaksi terpilih di panel kanan (master-detail);
        // D-382: di layar sempit rincian dibuka sebagai lembar bawah.
        final berdampingan = batas.maxWidth >= IsiAreaKerja.lebarMinimumPanelSamping;
        final terpilih = daftar.where((r) => r.penjualan.Uuid == _uuidTerpilih).firstOrNull ?? daftar.firstOrNull;
        final teks = Theme.of(context).textTheme;
        final warna = TokenWarna.AmbilDari(context);
        return IsiAreaKerja(
          judul: lampau ? 'Riwayat transaksi' : 'Riwayat transaksi hari ini',
          aksi: [
            if (widget.saatRetur case final saatRetur?)
              OutlinedButton.icon(
                onPressed: saatRetur,
                icon: const Icon(Icons.assignment_return_outlined),
                label: const Text('Retur dari struk'),
              ),
            ..._SusunPesananLain(),
          ],
          anak: [
            // K-24: riwayat perangkat per tanggal (data lokal, offline) & ringkasan akhir hari outlet (server).
            Wrap(
              spacing: TokenJarak.jarak16,
              runSpacing: TokenJarak.jarak4,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                if (tanggal != null && hariIni != null) _NavigasiTanggal(tanggal: tanggal, hariIni: hariIni),
                if (semua.isEmpty)
                  Text(
                    lampau
                        ? 'Tidak ada transaksi pada tanggal ini di perangkat ini.'
                        : 'Belum ada transaksi hari ini di perangkat ini.',
                    style: teks.titleSmall,
                  ),
              ],
            ),
            if (riwayat.isLoading && riwayat.value == null) const LinearProgressIndicator(),
            if (riwayat.hasError)
              Builder(
                builder: (_) {
                  CatatGalat('riwayat hari ini', riwayat.error!, riwayat.stackTrace);
                  return Text(pesanGagalMuat, style: TextStyle(color: warna.bahaya));
                },
              ),
            if (semua.isNotEmpty) ...[
              const SizedBox(height: TokenJarak.jarak8),
              _KartuAngkaHariIni(semua: semua, retur: retur, ringkas: batas.maxWidth < 600),
              const SizedBox(height: TokenJarak.jarak12),
              TextField(
                controller: _cari,
                onChanged: (_) => setState(() {}),
                decoration: InputDecoration(
                  labelText: 'Cari nomor struk, nominal, atau menu',
                  prefixIcon: const Icon(Icons.search),
                  border: const OutlineInputBorder(),
                  isDense: true,
                  suffixIcon: _cari.text.isEmpty
                      ? null
                      : IconButton(
                          tooltip: 'Hapus pencarian',
                          onPressed: () => setState(_cari.clear),
                          icon: const Icon(Icons.close),
                        ),
                ),
              ),
              const SizedBox(height: TokenJarak.jarak8),
              SingleChildScrollView(
                key: const ValueKey('FilterRiwayat'),
                scrollDirection: Axis.horizontal,
                child: Row(
                  children: [
                    for (final f in filter)
                      Padding(
                        padding: const EdgeInsets.only(right: TokenJarak.jarak8),
                        child: ChoiceChip(
                          selected: saring == f.kunci,
                          showCheckmark: false,
                          onSelected: (_) => setState(() => _saring = f.kunci),
                          label: Text.rich(
                            TextSpan(
                              children: [
                                TextSpan(text: f.label),
                                TextSpan(
                                  text: ' ${f.jumlah}',
                                  style: const TextStyle(fontWeight: FontWeight.w400),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
              ),
              if (daftar.isEmpty)
                KeadaanKosong(
                  ikon: Icons.search_off,
                  ilustrasi: IlustrasiKosong.Cari,
                  ringkas: true,
                  judul: 'Tidak ada transaksi yang cocok',
                  keterangan: _cari.text.trim().isEmpty
                      ? 'Tidak ada transaksi untuk filter ini.'
                      : 'Tidak ada hasil untuk "${_cari.text.trim()}". Periksa nomor struk, nominal, atau nama menunya.',
                ),
            ],
            const SizedBox(height: TokenJarak.jarak8),
            if (semua.isEmpty && riwayat.hasValue)
              KotakPanel(
                anak: KeadaanKosong(
                  ilustrasi: IlustrasiKosong.Penjualan,
                  ikon: Icons.receipt_long_outlined,
                  judul: lampau ? 'Tidak ada struk di tanggal ini' : 'Struk pertama hari ini akan muncul di sini',
                  keterangan:
                      'Setiap transaksi yang selesai di kasir ini tampil lengkap dengan isi, cara bayar, dan status '
                      'kirimnya. Dari sini Anda bisa cetak ulang, kirim struk, retur, atau membatalkan transaksi.',
                ),
              ),
            if (daftar.isNotEmpty)
              Material(
                color: warna.permukaan,
                shape: RoundedRectangleBorder(
                  side: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                  borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
                ),
                clipBehavior: Clip.antiAlias,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final (i, kelompok) in LayarRiwayat.KelompokkanPerJam(daftar).indexed) ...[
                      if (i > 0) Divider(height: TokenJarak.tebalGaris, color: warna.garis),
                      _KepalaJam(jam: kelompok.jam, anggota: kelompok.anggota),
                      for (final r in kelompok.anggota) ...[
                        Divider(height: TokenJarak.tebalGaris, color: warna.garis),
                        _BarisRiwayat(
                          riwayat: r,
                          terpilih: berdampingan && r.penjualan.Uuid == terpilih?.penjualan.Uuid,
                          saatTekan: berdampingan
                              ? () => setState(() => _uuidTerpilih = r.penjualan.Uuid)
                              : () => _BukaLembarRincian(
                                  context,
                                  riwayat: r,
                                  saatVoid: AmbilSaatVoid(r),
                                  saatRetur: AmbilSaatRetur(r),
                                ),
                        ),
                      ],
                    ],
                  ],
                ),
              ),
            if (retur.isNotEmpty) ...[
              const SizedBox(height: TokenJarak.jarak16),
              Text(lampau ? 'Retur' : 'Retur hari ini', style: teks.titleSmall),
              const SizedBox(height: TokenJarak.jarak4),
              Material(
                color: warna.permukaan,
                shape: RoundedRectangleBorder(
                  side: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                  borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
                ),
                clipBehavior: Clip.antiAlias,
                child: Column(
                  children: [
                    for (var i = 0; i < retur.length; i++) ...[
                      if (i > 0) Divider(height: TokenJarak.tebalGaris, color: warna.garis),
                      _BarisRetur(riwayat: retur[i]),
                    ],
                  ],
                ),
              ),
            ],
          ],
          panelSamping: !berdampingan
              ? const []
              : [
                  const JudulPanelSamping('Rincian transaksi'),
                  if (terpilih == null)
                    const KeadaanKosong(
                      ringkas: true,
                      ilustrasi: IlustrasiKosong.Penjualan,
                      ikon: Icons.receipt_long_outlined,
                      judul: 'Belum ada transaksi dipilih',
                      keterangan:
                          'Ketuk transaksi di daftar untuk melihat isi struk, cetak ulang, kirim, retur, atau batal.',
                    )
                  else
                    _RincianStruk(
                      key: ValueKey(terpilih.penjualan.Uuid),
                      riwayat: terpilih,
                      saatVoid: AmbilSaatVoid(terpilih),
                      saatRetur: AmbilSaatRetur(terpilih),
                    ),
                ],
        );
      },
    );
  }

  /// D-382: pintasan pesanan dilipat ke satu menu "Pesanan lain"; bila hanya satu yang tersedia, tombolnya langsung.
  List<Widget> _SusunPesananLain() {
    final pilihan = <({IconData ikon, String label, VoidCallback? saat})>[
      (ikon: Icons.event_available_outlined, label: 'Ambil pre-order', saat: widget.saatAmbilPreOrder),
      (ikon: Icons.shopping_bag_outlined, label: 'Pesanan toko online', saat: widget.saatPesananOnline),
      (ikon: Icons.event_note_outlined, label: 'Reservasi hari ini', saat: widget.saatReservasi),
      (ikon: Icons.table_restaurant_outlined, label: 'Reservasi meja', saat: widget.saatReservasiMeja),
      (ikon: Icons.build_outlined, label: 'Servis siap tagih', saat: widget.saatServis),
      (ikon: Icons.local_laundry_service_outlined, label: 'Cucian', saat: widget.saatCucian),
    ].where((p) => p.saat != null).toList();
    if (pilihan.isEmpty) {
      return const [];
    }
    if (pilihan.length == 1) {
      final p = pilihan.single;
      return [OutlinedButton.icon(onPressed: p.saat, icon: Icon(p.ikon), label: Text(p.label))];
    }
    return [
      MenuAnchor(
        menuChildren: [
          for (final p in pilihan)
            MenuItemButton(
              onPressed: p.saat,
              leadingIcon: Icon(p.ikon),
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: TokenJarak.jarak8),
                child: Text(p.label),
              ),
            ),
        ],
        builder: (context, kontrol, _) => OutlinedButton.icon(
          key: const ValueKey('TombolPesananLain'),
          onPressed: () => kontrol.isOpen ? kontrol.close() : kontrol.open(),
          icon: const Icon(Icons.inventory_2_outlined),
          label: const Text('Pesanan lain'),
        ),
      ),
    ];
  }
}

/// D-382 versi HP: rincian satu transaksi sebagai lembar bawah dengan tombol aksi menempel di bawah. Retur & batal
/// menutup lembar dulu supaya panel tugasnya tampil di area kerja.
void _BukaLembarRincian(
  BuildContext context, {
  required RiwayatPenjualan riwayat,
  VoidCallback? saatVoid,
  VoidCallback? saatRetur,
}) {
  final warna = TokenWarna.AmbilDari(context);
  unawaited(
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      backgroundColor: warna.permukaan,
      builder: (konteks) {
        VoidCallback? Tutup(VoidCallback? aksi) => aksi == null
            ? null
            : () {
                Navigator.of(konteks).pop();
                aksi();
              };
        return FractionallySizedBox(
          heightFactor: 0.9,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Expanded(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(TokenJarak.jarak16, 0, TokenJarak.jarak16, TokenJarak.jarak16),
                  child: _RincianStruk(riwayat: riwayat, tanpaTombol: true),
                ),
              ),
              DecoratedBox(
                decoration: BoxDecoration(
                  border: Border(
                    top: BorderSide(color: warna.garis, width: TokenJarak.tebalGaris),
                  ),
                ),
                child: Padding(
                  padding: const EdgeInsets.all(TokenJarak.jarak12),
                  child: _TombolRincian(riwayat: riwayat, saatVoid: Tutup(saatVoid), saatRetur: Tutup(saatRetur)),
                ),
              ),
            ],
          ),
        );
      },
    ),
  );
}

/// D-382: empat angka hari ini di perangkat ini. Penjualan tanpa void; tunai = uang tunai bersih yang masuk laci.
class _KartuAngkaHariIni extends StatelessWidget {
  const _KartuAngkaHariIni({required this.semua, required this.retur, this.ringkas = false});

  final List<RiwayatPenjualan> semua;

  /// Lebar HP: satu kartu ringkas.
  final bool ringkas;
  final List<RiwayatRetur> retur;

  @override
  Widget build(BuildContext context) {
    final dihitung = semua.where((r) => r.penjualan.Status != StatusPenjualanLokal.divoid).toList();
    final divoid = semua.where((r) => r.penjualan.Status == StatusPenjualanLokal.divoid).toList();
    final total = dihitung.fold(Uang.Nol(), (t, r) => t.Tambah(Uang.Dari(r.penjualan.TotalAkhir)));
    final tunai = dihitung.fold(Uang.Nol(), (t, r) => t.Tambah(r.tunai));
    final batal = retur.fold(
      divoid.fold(Uang.Nol(), (t, r) => t.Tambah(Uang.Dari(r.penjualan.TotalAkhir))),
      (t, r) => t.Tambah(Uang.Dari(r.retur.TotalRefund)),
    );
    final penjualan = KartuAngka(
      label: 'Penjualan di kasir ini',
      nilai: TeksUang(total),
      keterangan: '${dihitung.length} transaksi',
      tebal: true,
    );
    if (ringkas) {
      // HP (rancangan C): satu kartu supaya daftar struk tetap terlihat tanpa menggulir.
      return KartuAngka(
        label: 'Penjualan di kasir ini',
        nilai: TeksUang(total),
        keterangan: '${dihitung.length} transaksi | ${divoid.length + retur.length} void & retur',
        tebal: true,
      );
    }
    final jumlahTunai = dihitung.where((r) => !r.tunai.BernilaiNol()).length;
    final jumlahNontunai = dihitung.where((r) => r.jenisMetode.any((j) => j != JenisMetodeBayar.tunai)).length;
    return DeretKartuAngka(
      lebarMinimum: 150,
      kartu: [
        penjualan,
        KartuAngka(
          label: 'Tunai',
          ikon: Icons.payments_outlined,
          nilai: TeksUang(tunai),
          keterangan: '$jumlahTunai transaksi',
        ),
        KartuAngka(
          label: 'Nontunai',
          ikon: Icons.qr_code_2,
          nilai: TeksUang(total.Kurangi(tunai)),
          keterangan: '$jumlahNontunai transaksi',
        ),
        KartuAngka(
          label: 'Void & retur',
          ikon: Icons.assignment_return_outlined,
          nilai: TeksUang(Uang.Nol().Kurangi(batal)),
          keterangan: '${divoid.length} void | ${retur.length} retur',
          nada: batal.BernilaiNol() ? NadaStatus.Netral : NadaStatus.Bahaya,
        ),
      ],
    );
  }
}

/// D-382: kepala kelompok per jam: rentang jam, jumlah struk, dan total (tanpa void).
class _KepalaJam extends StatelessWidget {
  const _KepalaJam({required this.jam, required this.anggota});

  final int jam;
  final List<RiwayatPenjualan> anggota;

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final gaya = teks.labelMedium?.copyWith(color: warna.teksSekunder, fontWeight: FontWeight.w700);
    final total = anggota
        .where((r) => r.penjualan.Status != StatusPenjualanLokal.divoid)
        .fold(Uang.Nol(), (t, r) => t.Tambah(Uang.Dari(r.penjualan.TotalAkhir)));
    String Jam(int j) => '${j.toString().padLeft(2, '0')}.00';
    return Container(
      color: warna.latar,
      padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak12, vertical: TokenJarak.jarak8),
      child: Row(
        children: [
          Expanded(child: Text('${Jam(jam)} – ${Jam(jam + 1)} | ${anggota.length} struk', style: gaya)),
          TeksUang(total, gaya: gaya),
        ],
      ),
    );
  }
}

class _BarisRetur extends StatelessWidget {
  const _BarisRetur({required this.riwayat});

  final RiwayatRetur riwayat;

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final r = riwayat.retur;
    final status = LayarRiwayat.AmbilStatus(riwayat.status);
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak12, vertical: TokenJarak.jarak8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: TeksKode(r.Nomor, gaya: teks.labelLarge)),
              TeksUang(Uang.Nol().Kurangi(Uang.Dari(r.TotalRefund)), gaya: teks.labelLarge),
            ],
          ),
          Row(
            children: [
              Expanded(
                child: Text(
                  '${FormatWaktu.FormatJam(r.DibuatPada)} | ${r.NamaKasir} | ${r.NomorPenjualanAsal.isEmpty ? 'tanpa struk' : 'dari ${r.NomorPenjualanAsal}'}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: teks.bodySmall,
                ),
              ),
              Icon(status.ikon, size: TokenJarak.ikonKecil, color: BilahStatus.AmbilWarnaNada(warna, status.nada)),
              const SizedBox(width: TokenJarak.jarak4),
              Text(status.teks, style: teks.bodySmall?.copyWith(color: warna.teksUtama)),
            ],
          ),
          if (riwayat.status == StatusSinkronPenjualan.PerluTindakan && riwayat.pesanGalat != null)
            Text(riwayat.pesanGalat!, style: teks.bodySmall?.copyWith(color: warna.bahaya)),
        ],
      ),
    );
  }
}

/// D-382: satu transaksi di daftar: ikon cara bayar, total + lencana (hanya status yang perlu diperhatikan: void,
/// retur, belum terkirim), nomor | antrian | pemesan | cara bayar, ringkasan isi, dan jam.
class _BarisRiwayat extends StatelessWidget {
  const _BarisRiwayat({required this.riwayat, this.terpilih = false, this.saatTekan});

  final RiwayatPenjualan riwayat;
  final bool terpilih;
  final VoidCallback? saatTekan;

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final p = riwayat.penjualan;
    final status = LayarRiwayat.AmbilStatus(riwayat.status);
    final labelDokumen = LayarRiwayat.AmbilLabelStatusDokumen(p.Status);
    final divoid = p.Status == StatusPenjualanLokal.divoid;
    final pemesan = p.NamaPemesan?.trim() ?? '';
    final keterangan = [
      if (p.NomorAntrian case final antrian? when antrian.isNotEmpty) antrian,
      if (pemesan.isNotEmpty) pemesan,
      if (riwayat.metode.isNotEmpty) riwayat.metode.join(' + '),
    ].join(' | ');
    final isi = LayarRiwayat.RingkasIsi(riwayat.isi);
    return Semantics(
      selected: terpilih,
      button: true,
      child: InkWell(
        onTap: saatTekan,
        child: Container(
          constraints: const BoxConstraints(minHeight: TokenJarak.targetSentuh + TokenJarak.jarak16),
          padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak12, vertical: TokenJarak.jarak8),
          decoration: BoxDecoration(
            color: terpilih ? warna.brand.withValues(alpha: 0.06) : null,
            border: Border(left: BorderSide(color: terpilih ? warna.brand : Colors.transparent, width: 3)),
          ),
          child: Row(
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: warna.brandTint,
                  borderRadius: BorderRadius.circular(TokenJarak.radiusKontrol),
                ),
                child: Icon(LayarRiwayat.AmbilIkonMetode(riwayat.jenisMetode), color: warna.brand),
              ),
              const SizedBox(width: TokenJarak.jarak12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Wrap(
                      spacing: TokenJarak.jarak8,
                      runSpacing: TokenJarak.jarak4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        TeksUang(
                          Uang.Dari(p.TotalAkhir),
                          gaya: teks.titleSmall?.copyWith(
                            fontWeight: FontWeight.w700,
                            decoration: divoid ? TextDecoration.lineThrough : null,
                            color: divoid ? warna.teksSekunder : null,
                          ),
                        ),
                        if (labelDokumen != null)
                          LencanaTeks(
                            teks: labelDokumen,
                            label: 'Status transaksi: $labelDokumen',
                            nada: divoid ? NadaStatus.Bahaya : NadaStatus.Netral,
                          ),
                        if (riwayat.status != StatusSinkronPenjualan.Terkirim)
                          LencanaTeks(teks: status.teks, label: 'Pengiriman data: ${status.teks}', nada: status.nada),
                      ],
                    ),
                    const SizedBox(height: 2),
                    Row(
                      children: [
                        Flexible(
                          child: DefaultTextStyle.merge(
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            softWrap: false,
                            child: TeksKode(p.Nomor, gaya: teks.bodySmall),
                          ),
                        ),
                        if (keterangan.isNotEmpty)
                          Flexible(
                            child: Text(
                              ' | $keterangan',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: teks.bodySmall,
                            ),
                          ),
                      ],
                    ),
                    if (isi.isNotEmpty)
                      Text(
                        isi,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: teks.bodySmall?.copyWith(color: warna.teksUtama),
                      ),
                  ],
                ),
              ),
              const SizedBox(width: TokenJarak.jarak12),
              Text(
                FormatWaktu.FormatJam(p.DibuatPada),
                style: teks.labelLarge?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// D-382: rincian satu penjualan sebagai struk: total besar, nomor & info, lalu isi struk (barang, subtotal, diskon,
/// biaya, pajak, pembulatan, total, pembayaran, kembalian) seperti struk cetak, lalu tombol aksi. Dipakai di panel
/// kanan (layar lebar) dan lembar bawah (HP, [tanpaTombol] karena tombolnya menempel di dasar lembar).
class _RincianStruk extends ConsumerWidget {
  const _RincianStruk({super.key, required this.riwayat, this.saatVoid, this.saatRetur, this.tanpaTombol = false});

  final RiwayatPenjualan riwayat;
  final VoidCallback? saatVoid;
  final VoidCallback? saatRetur;
  final bool tanpaTombol;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final p = riwayat.penjualan;
    final status = LayarRiwayat.AmbilStatus(riwayat.status);
    final divoid = p.Status == StatusPenjualanLokal.divoid;
    // Teks nomor & status sengaja berbeda bentuk dengan baris daftar ("No. …", "Menunggu dikirim") supaya satu
    // informasi tidak tampil dua kali dengan kata yang sama.
    final teksKirim = switch (riwayat.status) {
      StatusSinkronPenjualan.Terkirim => 'Sudah di server',
      StatusSinkronPenjualan.BelumTerkirim => 'Menunggu dikirim',
      StatusSinkronPenjualan.PerluTindakan => 'Ditolak server',
    };
    final teksDokumen = switch (p.Status) {
      StatusPenjualanLokal.divoid => 'Dibatalkan (void)',
      StatusPenjualanLokal.direturSebagian => 'Sebagian barang diretur',
      StatusPenjualanLokal.diretur => 'Seluruh barang diretur',
      _ => 'Lunas',
    };
    final pemesan = [
      if (p.NomorAntrian case final antrian? when antrian.isNotEmpty) antrian,
      if (p.NamaPemesan case final nama? when nama.trim().isNotEmpty) nama.trim(),
    ].join(' | ');
    Widget Baris(String label, Uang nilai, {bool tebal = false, bool kurangi = false}) => Padding(
      padding: const EdgeInsets.symmetric(vertical: 2),
      child: Row(
        children: [
          Expanded(
            child: Text(label, style: tebal ? teks.titleSmall : teks.bodyMedium?.copyWith(color: warna.teksSekunder)),
          ),
          TeksUang(kurangi ? Uang.Nol().Kurangi(nilai) : nilai, gaya: tebal ? teks.titleMedium : teks.bodyMedium),
        ],
      ),
    );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(
          alignment: Alignment.centerLeft,
          child: TeksUang(
            Uang.Dari(p.TotalAkhir),
            gaya: teks.headlineSmall?.copyWith(
              fontWeight: FontWeight.w700,
              decoration: divoid ? TextDecoration.lineThrough : null,
            ),
          ),
        ),
        Text.rich(
          TextSpan(
            children: [
              const TextSpan(text: 'No. '),
              TextSpan(
                text: p.Nomor,
                style: const TextStyle(fontFamily: fontMono, package: paketFont),
              ),
            ],
          ),
          style: teks.bodySmall,
        ),
        const SizedBox(height: TokenJarak.jarak8),
        BarisInfo(label: 'Waktu', nilai: Text(FormatWaktu.FormatTanggalJam(p.DibuatPada))),
        BarisInfo(label: 'Dilayani', nilai: Text(p.NamaKasir)),
        if (pemesan.isNotEmpty) BarisInfo(label: 'Pemesan', nilai: Text(pemesan)),
        BarisInfo(label: 'Dokumen', nilai: Text(teksDokumen)),
        BarisInfo(
          label: 'Pengiriman data',
          nilai: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(status.ikon, size: TokenJarak.ikonKecil, color: BilahStatus.AmbilWarnaNada(warna, status.nada)),
              const SizedBox(width: TokenJarak.jarak4),
              Flexible(child: Text(teksKirim)),
            ],
          ),
        ),
        if (riwayat.status == StatusSinkronPenjualan.PerluTindakan && riwayat.pesanGalat != null)
          Padding(
            padding: const EdgeInsets.only(top: TokenJarak.jarak8),
            child: Text(riwayat.pesanGalat!, style: TextStyle(color: warna.bahaya)),
          ),
        const SizedBox(height: TokenJarak.jarak12),
        ref
            .watch(penyediaDetailPenjualan(p.Uuid))
            .when(
              loading: () => const LinearProgressIndicator(),
              error: (galat, jejak) {
                CatatGalat('detail penjualan ${p.Uuid}', galat, jejak);
                return Text(pesanGagalMuat, style: TextStyle(color: warna.bahaya));
              },
              data: (isi) {
                Uang Jumlahkan(String Function(BarisPenjualanDetail) ambil) =>
                    isi.detail.fold(Uang.Nol(), (t, d) => t.Tambah(Uang.Dari(ambil(d))));
                final diskon = Jumlahkan((d) => d.DiskonPesanan);
                final pajakEksklusif = Jumlahkan((d) => d.PajakEksklusif);
                final pajakTermasuk = Uang.Dari(p.TotalPajak).Kurangi(pajakEksklusif);
                final layanan = Uang.Dari(p.BiayaLayanan);
                final ongkir = Uang.Dari(p.BiayaKirim);
                final diskonOngkir = Uang.Dari(p.DiskonKirim);
                final pembulatan = Uang.Dari(p.Pembulatan);
                final kembalian = Uang.Dari(p.Kembalian);
                return DecoratedBox(
                  key: const ValueKey('IsiStrukRiwayat'),
                  decoration: BoxDecoration(
                    color: warna.latar,
                    border: Border.all(color: warna.garis, width: TokenJarak.tebalGaris),
                    borderRadius: BorderRadius.circular(TokenJarak.radiusPanel),
                  ),
                  child: Padding(
                    padding: const EdgeInsets.all(TokenJarak.jarak12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        for (final d in isi.detail)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 3),
                            child: Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Expanded(
                                  child: Text.rich(
                                    TextSpan(
                                      children: [
                                        TextSpan(
                                          text: '${FormatAngka.FormatJumlah(Kuantitas.Dari(d.Jumlah))}× ',
                                          style: const TextStyle(fontWeight: FontWeight.w700),
                                        ),
                                        TextSpan(text: d.NamaProduk),
                                        if (d.Catatan case final catatan? when catatan.trim().isNotEmpty)
                                          TextSpan(
                                            text: '\n${catatan.trim()}',
                                            style: teks.bodySmall?.copyWith(color: warna.teksSekunder),
                                          ),
                                      ],
                                    ),
                                    style: teks.bodyMedium,
                                  ),
                                ),
                                const SizedBox(width: TokenJarak.jarak8),
                                TeksUang(Uang.Dari(d.TotalBaris)),
                              ],
                            ),
                          ),
                        Divider(color: warna.garis, height: TokenJarak.jarak16),
                        Baris('Subtotal', Uang.Dari(p.Subtotal)),
                        if (!diskon.BernilaiNol()) Baris('Diskon', diskon, kurangi: true),
                        if (!layanan.BernilaiNol()) Baris('Biaya layanan', layanan),
                        if (!ongkir.BernilaiNol()) Baris('Ongkir', ongkir),
                        if (!diskonOngkir.BernilaiNol()) Baris('Diskon ongkir', diskonOngkir, kurangi: true),
                        if (!pajakEksklusif.BernilaiNol()) Baris('Pajak', pajakEksklusif),
                        if (!pembulatan.BernilaiNol()) Baris('Pembulatan', pembulatan),
                        Divider(color: warna.garis, height: TokenJarak.jarak16),
                        Baris('Total dibayar', Uang.Dari(p.TotalAkhir), tebal: true),
                        for (final b in isi.pembayaran)
                          Baris(
                            '${b.NamaMetode}${b.Referensi == null ? '' : ' | ${b.Referensi}'}',
                            Uang.Dari(b.Jumlah),
                          ),
                        if (!kembalian.BernilaiNol()) Baris('Kembalian', kembalian),
                        if (!pajakTermasuk.BernilaiNol() && !pajakTermasuk.BernilaiNegatif())
                          Padding(
                            padding: const EdgeInsets.only(top: TokenJarak.jarak4),
                            child: Text(
                              'Harga termasuk pajak ${pajakTermasuk.FormatRupiah()}',
                              style: teks.bodySmall?.copyWith(color: warna.teksSekunder),
                            ),
                          ),
                      ],
                    ),
                  ),
                );
              },
            ),
        if (!tanpaTombol) ...[
          const SizedBox(height: TokenJarak.jarak16),
          _TombolRincian(riwayat: riwayat, saatVoid: saatVoid, saatRetur: saatRetur),
        ],
      ],
    );
  }
}

/// D-382: Cetak ulang (utama, selebar penuh), lalu Kirim struk + Retur / tukar berdampingan, lalu Batalkan transaksi
/// (merah, selebar penuh), lalu Struk per tamu bila tagihan dibagi. Tombol yang tidak berlaku tidak ditampilkan.
class _TombolRincian extends ConsumerWidget {
  const _TombolRincian({required this.riwayat, this.saatVoid, this.saatRetur});

  final RiwayatPenjualan riwayat;
  final VoidCallback? saatVoid;
  final VoidCallback? saatRetur;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final warna = TokenWarna.AmbilDari(context);
    final uuid = riwayat.penjualan.Uuid;
    final tengah = <Widget>[
      // D-299: Kirim struk (WhatsApp) hanya bila layanan WhatsApp tersedia.
      if (ref.watch(penyediaKonteksPenjualan.select((k) => k.value?.whatsappTersedia ?? false)))
        TombolKirimStruk(uuidPenjualan: uuid),
      if (saatRetur != null)
        SizedBox(
          height: TokenJarak.targetSentuh,
          child: OutlinedButton.icon(
            onPressed: saatRetur,
            icon: const Icon(Icons.assignment_return_outlined),
            label: const Text('Retur / tukar'),
          ),
        ),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _TombolCetakUlang(uuidPenjualan: uuid),
        // D-405: tiket dapur, bar, dan checker, hanya untuk stasiun yang aktif dan dituju menu transaksi ini.
        BagianCetakUlangTiket(uuidPenjualan: uuid),
        if (tengah.isNotEmpty) ...[
          const SizedBox(height: TokenJarak.jarak8),
          Row(
            children: [
              for (final (i, t) in tengah.indexed) ...[
                if (i > 0) const SizedBox(width: TokenJarak.jarak8),
                Expanded(child: t),
              ],
            ],
          ),
        ],
        // Batal dipisah selebar penuh di bawah supaya tidak tertekan bersama aksi biasa.
        if (saatVoid != null) ...[
          const SizedBox(height: TokenJarak.jarak8),
          SizedBox(
            height: TokenJarak.targetSentuh,
            child: OutlinedButton.icon(
              onPressed: saatVoid,
              style: OutlinedButton.styleFrom(
                foregroundColor: warna.bahaya,
                side: BorderSide(color: warna.bahaya, width: TokenJarak.tebalGarisTombol),
              ),
              icon: const Icon(Icons.block),
              label: const Text('Batalkan transaksi'),
            ),
          ),
        ],
        // Struk per tamu (K-14) hanya muncul bila tagihan dibagi; tanpa bagian, widgetnya kosong.
        TombolStrukTamu(uuidPenjualan: uuid, cetakUlang: true),
      ],
    );
  }
}

/// Cetak ulang struk dari riwayat (bertanda "CETAK ULANG"). Hasil ditampilkan lewat snackbar; printer belum diatur
/// = tombol tetap ada dan menjelaskan cara mengaturnya.
class _TombolCetakUlang extends ConsumerStatefulWidget {
  const _TombolCetakUlang({required this.uuidPenjualan});

  final String uuidPenjualan;

  @override
  ConsumerState<_TombolCetakUlang> createState() => _TombolCetakUlangState();
}

class _TombolCetakUlangState extends ConsumerState<_TombolCetakUlang> {
  var _mencetak = false;

  Future<void> _Cetak() async {
    setState(() => _mencetak = true);
    final galat = await ref.read(penyediaPrinter.notifier).CetakPenjualan(widget.uuidPenjualan, cetakUlang: true);
    if (!mounted) {
      return;
    }
    setState(() => _mencetak = false);
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(galat ?? 'Struk dicetak ulang.')));
  }

  @override
  Widget build(BuildContext context) => SizedBox(
    height: TokenJarak.targetSentuh,
    child: FilledButton.icon(
      onPressed: _mencetak ? null : _Cetak,
      icon: const Icon(Icons.print_outlined),
      label: Text(_mencetak ? 'Mencetak…' : 'Cetak ulang struk'),
    ),
  );
}

/// K-24: geser tanggal riwayat (sampai 31 hari ke belakang, tidak ke masa depan) dan buka ringkasan akhir hari outlet.
class _NavigasiTanggal extends ConsumerWidget {
  const _NavigasiTanggal({required this.tanggal, required this.hariIni});

  final String tanggal;
  final String hariIni;

  static const int batasHari = 31;
  static const List<String> _bulan = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
  ];

  static String Geser(String tanggal, int hari) {
    final t = DateTime.utc(
      int.parse(tanggal.substring(0, 4)),
      int.parse(tanggal.substring(5, 7)),
      int.parse(tanggal.substring(8, 10)),
    ).add(Duration(days: hari));
    return '${t.year}-${t.month.toString().padLeft(2, '0')}-${t.day.toString().padLeft(2, '0')}';
  }

  static String Label(String tanggal) =>
      '${int.parse(tanggal.substring(8, 10))} ${_bulan[int.parse(tanggal.substring(5, 7)) - 1]} ${tanggal.substring(0, 4)}';

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    final notifier = ref.read(penyediaTanggalRiwayat.notifier);
    final paling = Geser(hariIni, -batasHari);
    void Atur(String baru) => notifier.Atur(baru == hariIni ? null : baru);
    final garis = BorderSide(color: warna.garisInput, width: TokenJarak.tebalGaris);
    // D-383: navigasi tanggal = satu kontrol putih bersekat, bukan teks polos di atas latar abu.
    return Wrap(
      spacing: TokenJarak.jarak8,
      runSpacing: TokenJarak.jarak8,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        Material(
          color: warna.permukaan,
          shape: RoundedRectangleBorder(side: garis, borderRadius: BorderRadius.circular(TokenJarak.radiusKontrol)),
          clipBehavior: Clip.antiAlias,
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              IconButton(
                tooltip: 'Hari sebelumnya',
                onPressed: tanggal.compareTo(paling) <= 0 ? null : () => Atur(Geser(tanggal, -1)),
                icon: const Icon(Icons.chevron_left),
              ),
              Flexible(
                child: Container(
                  height: TokenJarak.targetSentuh,
                  padding: const EdgeInsets.symmetric(horizontal: TokenJarak.jarak12),
                  decoration: BoxDecoration(
                    border: Border(left: garis, right: garis),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.calendar_today_outlined, size: TokenJarak.ikonKecil, color: warna.brand),
                      const SizedBox(width: TokenJarak.jarak8),
                      Flexible(
                        child: Text(
                          tanggal == hariIni ? '${Label(tanggal)} (hari ini)' : Label(tanggal),
                          key: const ValueKey('TanggalRiwayat'),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: teks.titleSmall,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              IconButton(
                tooltip: 'Hari berikutnya',
                onPressed: tanggal.compareTo(hariIni) >= 0 ? null : () => Atur(Geser(tanggal, 1)),
                icon: const Icon(Icons.chevron_right),
              ),
            ],
          ),
        ),
        // Tersier: putih bergaris abu, lebih tenang dari tombol sekunder bergaris merek.
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(foregroundColor: warna.teksUtama, side: garis),
          onPressed: () => showDialog<void>(
            context: context,
            builder: (_) => _DialogRingkasanHarian(tanggal: tanggal),
          ),
          icon: const Icon(Icons.summarize_outlined),
          label: const Text('Ringkasan outlet'),
        ),
      ],
    );
  }
}

/// K-24: ringkasan akhir hari outlet (semua perangkat) dari server.
class _DialogRingkasanHarian extends ConsumerStatefulWidget {
  const _DialogRingkasanHarian({required this.tanggal});

  final String tanggal;

  @override
  ConsumerState<_DialogRingkasanHarian> createState() => _DialogRingkasanHarianState();
}

class _DialogRingkasanHarianState extends ConsumerState<_DialogRingkasanHarian> {
  late final Future<RingkasanHarianPos> _ringkasan = ref
      .read(penyediaLayananRingkasanHarian)
      .Ambil(tanggal: widget.tanggal);

  @override
  Widget build(BuildContext context) {
    final teks = Theme.of(context).textTheme;
    final warna = TokenWarna.AmbilDari(context);
    Widget Baris(String label, Widget nilai, {TextStyle? gaya}) => Padding(
      padding: const EdgeInsets.symmetric(vertical: TokenJarak.jarak4),
      child: Row(
        children: [
          Expanded(child: Text(label, style: gaya ?? teks.bodyMedium)),
          const SizedBox(width: TokenJarak.jarak8),
          Flexible(
            child: FittedBox(fit: BoxFit.scaleDown, alignment: Alignment.centerRight, child: nilai),
          ),
        ],
      ),
    );
    return AlertDialog(
      title: Text('Ringkasan outlet | ${_NavigasiTanggal.Label(widget.tanggal)}'),
      content: SizedBox(
        width: 480,
        child: FutureBuilder<RingkasanHarianPos>(
          future: _ringkasan,
          builder: (context, hasil) {
            if (hasil.connectionState != ConnectionState.done) {
              return const LinearProgressIndicator();
            }
            final r = hasil.data;
            if (r == null) {
              final galat = hasil.error;
              return Text(
                galat is GalatKasir ? galat.pesan : 'Ringkasan belum bisa dimuat. Coba lagi.',
                style: TextStyle(color: warna.bahaya),
              );
            }
            return SingleChildScrollView(
              child: Column(
                key: const ValueKey('RingkasanOutlet'),
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    'Semua perangkat kasir di outlet ini, dihitung server dari transaksi yang sudah terkirim.',
                    style: teks.bodySmall,
                  ),
                  const SizedBox(height: TokenJarak.jarak8),
                  Baris('Transaksi', Text('${r.jumlahTransaksi}', style: teks.bodyMedium)),
                  Baris('Void', Text('${r.jumlahVoid}', style: teks.bodyMedium)),
                  Baris(
                    'Retur',
                    Text('${r.jumlahRetur} | ${Uang.Dari(r.retur).FormatRupiah()}', style: teks.bodyMedium),
                  ),
                  Baris('Penjualan kotor', TeksUang(Uang.Dari(r.kotor))),
                  Baris('Diskon', TeksUang(Uang.Dari(r.diskon))),
                  Baris('Pajak', TeksUang(Uang.Dari(r.pajak))),
                  Baris(
                    'Penjualan bersih',
                    TeksUang(Uang.Dari(r.bersih), gaya: teks.titleMedium),
                    gaya: teks.titleMedium,
                  ),
                  if (r.perMetodeBayar.isNotEmpty) ...[
                    const Divider(),
                    Text('Per metode bayar', style: teks.titleSmall),
                    for (final m in r.perMetodeBayar) Baris(m.nama, TeksUang(Uang.Dari(m.jumlah))),
                  ],
                  if (r.perKasir.isNotEmpty) ...[
                    const Divider(),
                    Text('Per kasir', style: teks.titleSmall),
                    for (final k in r.perKasir)
                      Baris('${k.nama} | ${k.jumlahTransaksi} transaksi', TeksUang(Uang.Dari(k.bersih))),
                  ],
                ],
              ),
            );
          },
        ),
      ),
      actions: [TextButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Tutup'))],
    );
  }
}
