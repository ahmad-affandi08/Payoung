import 'package:flutter/material.dart';

/// Kelompok di daftar Pengaturan kasir (D-367).
enum GrupPengaturan {
  berjualan('Saat berjualan'),
  kasir('Kasir'),
  perangkat('Perangkat');

  const GrupPengaturan(this.label);

  final String label;
}

/// Kategori halaman Pengaturan kasir (D-367, menyusun ulang D-301 gaya Majoo): nama benda yang dicari kasir, satu
/// kategori satu urusan, dikelompokkan Saat berjualan, Kasir, dan Perangkat. Urutan enum = urutan di layar.
enum KategoriPengaturan {
  printer('Printer & struk', Icons.print_outlined, GrupPengaturan.berjualan),
  tampilan('Tampilan layar', Icons.desktop_windows_outlined, GrupPengaturan.berjualan),
  pemindai('Pemindai & suara', Icons.qr_code_scanner, GrupPengaturan.berjualan),
  layarPelanggan('Layar pelanggan', Icons.monitor_outlined, GrupPengaturan.berjualan),
  qris('Pembayaran QRIS', Icons.qr_code_2, GrupPengaturan.berjualan),
  kunci('Kunci & PIN', Icons.lock_outline, GrupPengaturan.kasir),
  latihan('Mode latihan', Icons.school_outlined, GrupPengaturan.kasir),
  perangkat('Perangkat ini', Icons.tablet_android_outlined, GrupPengaturan.perangkat),
  uji('Uji perangkat', Icons.fact_check_outlined, GrupPengaturan.perangkat),
  bantuan('Bantuan', Icons.help_outline, GrupPengaturan.perangkat);

  const KategoriPengaturan(this.label, this.ikon, this.grup);

  final String label;
  final IconData ikon;
  final GrupPengaturan grup;
}
