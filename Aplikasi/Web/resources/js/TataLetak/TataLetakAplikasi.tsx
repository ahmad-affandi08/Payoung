import { PenyediaAksiHalaman } from '@/Komponen/Kelola/KonteksAksiHalaman';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRightIcon, LockIcon } from 'lucide-react';
import { useState, type MouseEvent, type ReactNode } from 'react';

import JudulHalaman from '@/Komponen/Umpan/JudulHalaman';
import IkonNavigasi, { type NamaIkonNavigasi } from '@/Komponen/Navigasi/IkonNavigasi';
import DialogNaikPaket from '@/Komponen/Langganan/DialogNaikPaket';
import { butirAkun, CekButirSesuaiEdisi, daftarPengaturan, type GrupPengaturan } from '@/Pustaka/DaftarPengaturan';
import { CekSesuaiSektor } from '@/Pustaka/Sektor';
import { CekButirWhatsappTampil } from '@/Pustaka/Whatsapp';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/Komponen/Ui/collapsible';
import {
    Sidebar,
    SidebarContent,
    SidebarGroup,
    SidebarGroupContent,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    SidebarProvider,
    SidebarRail,
    useSidebar,
} from '@/Komponen/Ui/sidebar';
import { cn } from '@/Komponen/Ui/utils';
import BannerAksesDukungan from '@/Komponen/Umpan/BannerAksesDukungan';
import BannerPengumuman from '@/Komponen/Umpan/BannerPengumuman';
import DialogHasil from '@/Komponen/Umpan/DialogHasil';
import Pemberitahuan from '@/Komponen/Umpan/Pemberitahuan';
import { FormatTanggal, FormatTanggalWaktu } from '@/Pustaka/FormatWaktu';
import type { FiturPaket, PropsBersamaAplikasi, TenantAktif } from '@/Tipe/Aplikasi';
import { IzinTenant, PunyaIzinTenant, type KunciIzinTenant } from '@/Tipe/Organisasi';

import {
    BacaSidebarTerbuka,
    type ButirJejak,
    JejakHalaman,
    kelasChevronGrupSidebar,
    kelasTombolGrupSidebar,
    kelasTombolMenuSidebar,
    kelasTombolSubMenuSidebar,
    KepalaTataLetak,
    MenuAkun,
    PemberitahuanMelayang,
} from './BagianTataLetak';
import TabTautan from '@/Komponen/Navigasi/TabTautan';
import KepalaSidebarMerek from './KepalaSidebarMerek';
import LonceNotifikasi from './LonceNotifikasi';
import TombolBantuan from '@/Komponen/Bantuan/TombolBantuan';
import BannerVerifikasiEmail from '@/TataLetak/BannerVerifikasiEmail';
import PenyediaTur from '@/Komponen/Tur/PenyediaTur';
import PencarianCepat, { type HalamanPencarian, type SumberPencarian } from './PencarianCepat';

type PropsTataLetak = {
    judul: string;
    /**
     * Langkah tambahan di akhir jejak halaman, untuk halaman rincian yang butuh jalan kembali ke daftarnya
     * (misal `[{ label: 'Semua outlet', href: '/kelola/outlet' }]`).
     *
     * Halaman **tidak boleh** merender remah rotinya sendiri: jejak dari tata letak sudah memakai
     * `aria-label="Jejak halaman"`, jadi remah roti kedua menghasilkan dua landmark bernama sama dan dua jejak
     * bertumpuk. Dijaga `JejakHalamanTes`.
     */
    jejak?: ButirJejak[];
    /**
     * Sembunyikan jejak halaman untuk halaman yang hanya salah satu tab dari halaman induknya (misal Kartu stok
     * per nomor seri), supaya kedua tab tampil seragam: induknya tanpa jejak, jadi tab saudaranya juga tanpa jejak.
     */
    tanpaJejak?: boolean;
    children: ReactNode;
};

/**
 * `fitur` = kunci fitur paket (D-23): di luar paket tetap tampil dengan gembok; klik = dialog naik paket/add-on.
 * `pemisah` = garis pemisah di atas item ini (D-27: memisahkan kerja harian dari pengaturan & bantuan).
 */
export type ItemMenu = {
    label: string;
    href: string;
    izin: KunciIzinTenant | null;
    /** D-101: izin alternatif — cukup salah satu dari `izin` atau `atau` (menu Tim terbuka bagi pemegang lihat karyawan atau lihat pengguna). */
    atau?: KunciIzinTenant;
    /**
     * Bagi pemegang `atau` yang tidak punya `izin`, item ini berubah menjadi tautan ke halaman lain (label baru, tanpa
     * gembok paket): "Toko online & pengiriman" menjadi "Pengiriman" untuk Staf Gudang yang hanya berizin `pengiriman.kelola`.
     */
    gantiBilaHanyaAtau?: { label: string; href: string };
    /**
     * D-145: bila usaha bersektor `sektor` tetapi bukan `kecuali` (sektor tidak diketahui = tidak berganti), item ini
     * berubah menjadi halaman lain. "Reservasi" (layanan jasa) menjadi "Reservasi meja" untuk usaha FnB murni, sehingga
     * grup Penjualan & kasir tetap dalam anggaran tujuh sub-menu.
     */
    gantiBilaSektor?: { sektor: string[]; kecuali: string[]; label: string; href: string };
    ikon?: NamaIkonNavigasi;
    fitur?: string;
    pemisah?: boolean;
    /** Audit #33: awalan kode sektor outlet yang memakai menu ini (mis. `WHS`, `SVC-LDR`); tanpa = semua sektor. */
    sektor?: string[];
    /** D-167: disembunyikan bila SEMUA sektor usaha ada di daftar ini (usaha tanpa kasir tidak butuh menu kasir). */
    kecualiSektor?: string[];
    /** Audit #33: disembunyikan di "Mode sederhana" (tetap bisa dibuka lewat Ctrl+K). */
    lanjutan?: boolean;
    /**
     * D-252: nama subgrup di dalam grup menu. Butir berurutan dengan `kelompok` sama dirender sebagai subgrup yang bisa
     * dilipat (terbuka bila berisi halaman aktif). Daftar `sub` tetap rata, jadi izin, sektor, pencarian, dan jejak tidak
     * berubah. Subgrup yang tersisa kurang dari dua butir terlihat tampil rata. Dijaga `AnggaranNavigasiTes`.
     */
    kelompok?: string;
    /**
     * Awalan jalur halaman saudara yang memakai butir menu ini sebagai rumahnya (tab di halaman lain): "Deposit &
     * gift card" menyala juga di `/kelola/pelanggan/gift-card`, tanpa menambah butir sub-menu (anggaran D-27).
     */
    awalanLain?: string[];
    /** D-253: butir yang rutenya hanya ada di satu edisi (misal Gerbang pembayaran di edisi Lisensi). Tanpa = semua edisi. */
    edisi?: 'Saas' | 'Lisensi';
    /** D-253: pintasan di Beranda untuk usaha bersektor itu (fitur khusus sektor, misal Laporan apotek). */
    pintasanBeranda?: boolean;
    /** D-253: kalimat penjelas untuk pintasan Beranda. */
    keterangan?: string;
};

/** Menu utama bersub-menu: tampil bila ada sub-menu yang boleh dibuka; tautannya = sub-menu pertama yang boleh. */
type GrupMenu = ItemMenu & { labelSub: string; sub: ItemMenu[] };

// F-03: grup menu "Produk". Tampil sebagai sub-menu saat salah satu halamannya dibuka.
// D-27 (disesuaikan v6.49): master yang dipakai tiap kali mengurus katalog (Daftar harga, Satuan, Pilihan, impor massal)
// kembali ke sini dari Pengaturan; yang diatur sekali (Kelompok pajak, Stasiun dapur) tetap di Pengaturan.
const menuProduk: ItemMenu[] = [
    { label: 'Produk', href: '/kelola/produk', izin: IzinTenant.ProdukLihat },
    // Harga per tier pelanggan dan per kanal (GoFood/GrabFood).
    { label: 'Daftar harga', href: '/kelola/daftar-harga', izin: IzinTenant.ProdukLihat, fitur: 'harga.daftar-harga' },
    // F-16d bagian 2: paket sesi (produk Jasa yang dijual sebagai N sesi).
    {
        label: 'Paket sesi',
        href: '/kelola/paket-sesi',
        izin: IzinTenant.ProdukLihat,
        fitur: 'pelanggan.paket-sesi',
        sektor: ['SVC'],
    },
    { label: 'Kategori', href: '/kelola/kategori', izin: IzinTenant.ProdukLihat, kelompok: 'Atur produk' },
    { label: 'Satuan', href: '/kelola/satuan', izin: IzinTenant.ProdukLihat, kelompok: 'Atur produk' },
    {
        label: 'Pilihan (modifier)',
        href: '/kelola/kelompok-pilihan',
        izin: IzinTenant.ProdukLihat,
        kelompok: 'Atur produk',
    },
    // D-253: kelompok tarif pajak yang dipasang ke produk. Dulu di Pengaturan, kini bersama master katalog lainnya.
    { label: 'Kelompok pajak', href: '/kelola/kelompok-pajak', izin: IzinTenant.ProdukLihat, kelompok: 'Atur produk' },
    // D-266: harga jual mengikuti harga beli terakhir (paket Pro ke atas).
    {
        label: 'Harga otomatis',
        href: '/kelola/produk/harga-otomatis',
        izin: IzinTenant.ProdukLihat,
        fitur: 'harga.otomatis',
        kelompok: 'Atur produk',
    },
    // D-253: stasiun pembuatan pesanan dan tiket dapur per stasiun (usaha F&B).
    {
        label: 'Stasiun dapur',
        href: '/kelola/stasiun-dapur',
        izin: IzinTenant.ProdukLihat,
        fitur: 'pos.kds',
        sektor: ['FNB'],
        kelompok: 'Atur produk',
    },
    { label: 'Impor produk', href: '/kelola/produk/impor', izin: IzinTenant.ProdukKelola, lanjutan: true },
];

// F-05a: grup menu "Persediaan" (DesainF05a E). D-27: stok awal, impornya, dan pengaturan persediaan pindah ke
// Pengaturan karena dipakai saat menyiapkan toko, bukan saat bekerja harian.
const menuPersediaan: ItemMenu[] = [
    { label: 'Saldo stok', href: '/kelola/persediaan/saldo', izin: IzinTenant.PersediaanLihat },
    { label: 'Kartu stok', href: '/kelola/persediaan/kartu-stok', izin: IzinTenant.PersediaanLihat },
    // Penyesuaian (barang rusak/hilang/salah catat) lebih sering dipakai daripada transfer & opname.
    {
        label: 'Penyesuaian stok',
        href: '/kelola/persediaan/penyesuaian',
        izin: IzinTenant.PersediaanLihat,
        kelompok: 'Ubah stok',
    },
    // F-05b: transfer dan stok opname (lihat: persediaan.lihat; tindakan dijaga di rute).
    {
        label: 'Transfer stok',
        href: '/kelola/persediaan/transfer',
        izin: IzinTenant.PersediaanLihat,
        fitur: 'stok.transfer',
        lanjutan: true,
        kelompok: 'Ubah stok',
    },
    // D-105: outlet meminta stok ke gudang, terpenuhi saat transfer berkaitnya dikirim.
    {
        label: 'Permintaan stok',
        href: '/kelola/persediaan/permintaan',
        izin: IzinTenant.PersediaanLihat,
        fitur: 'stok.transfer',
        lanjutan: true,
        kelompok: 'Ubah stok',
    },
    {
        label: 'Stok opname',
        href: '/kelola/persediaan/opname',
        izin: IzinTenant.PersediaanLihat,
        fitur: 'stok.opname',
        lanjutan: true,
        kelompok: 'Ubah stok',
    },
    // F-05e: order produksi (resep → bahan keluar, hasil masuk). Retail umum, sembako, fashion, elektronik, dan pet shop
    // memakainya untuk memecah kemasan (karung beras → pak 5 kg); apotek tidak (racikan punya alurnya sendiri).
    {
        label: 'Produksi',
        href: '/kelola/persediaan/produksi',
        izin: IzinTenant.PersediaanLihat,
        sektor: ['FNB', 'RTL-BLD', 'WHS', 'RTL-GEN', 'RTL-FRS', 'RTL-FSH', 'RTL-ELC', 'RTL-PET'],
        lanjutan: true,
        kelompok: 'Ubah stok',
    },
    // F-05f: bahan terbuang (waste) & food cost.
    {
        label: 'Bahan terbuang',
        href: '/kelola/persediaan/bahan-terbuang',
        izin: IzinTenant.PersediaanLihat,
        // D-88: toko sayur/buah, kelontong, pet shop, florist, dan apotek juga membuang barang (layu, busuk, kedaluwarsa).
        sektor: ['FNB', 'RTL-BLD', 'RTL-GEN', 'RTL-FRS', 'RTL-PET', 'RTL-FLR', 'RTL-PHR'],
        lanjutan: true,
        kelompok: 'Ubah stok',
    },
    // D-253: penyiapan stok kembali ke grupnya. Saldo pembuka dicatat sekali, tetapi lebih mudah dicari di sebelah stok yang
    // dibukanya daripada di halaman Pengaturan.
    {
        label: 'Stok awal',
        href: '/kelola/persediaan/stok-awal',
        izin: IzinTenant.PersediaanLihat,
        kecualiSektor: ['BIZ-JSA', 'BIZ-KTR'],
        kelompok: 'Siapkan stok',
    },
    {
        label: 'Impor stok awal',
        href: '/kelola/persediaan/stok-awal/impor',
        izin: IzinTenant.PersediaanKelola,
        kecualiSektor: ['BIZ-JSA', 'BIZ-KTR'],
        lanjutan: true,
        kelompok: 'Siapkan stok',
    },
    // INV-07: rak atau zona untuk opname per rak.
    {
        label: 'Rak gudang',
        href: '/kelola/persediaan/rak',
        izin: IzinTenant.PersediaanLihat,
        kecualiSektor: ['BIZ-JSA', 'BIZ-KTR'],
        lanjutan: true,
        kelompok: 'Siapkan stok',
    },
    {
        label: 'Pengaturan persediaan',
        href: '/kelola/persediaan/pengaturan',
        izin: IzinTenant.AkuntansiKelola,
        kecualiSektor: ['BIZ-JSA', 'BIZ-KTR'],
        kelompok: 'Siapkan stok',
    },
];

// F-04 fase 1: grup menu "Pembelian" (pembelian.kelola); pengaturan pembelian butuh pembelian.po.setujui.
// Audit kemudahan pakai #14: belanja stok (beli tunai sekali simpan) paling sering dipakai toko kecil, jadi entri
// pertama; riwayat pembayaran hutang dibuka dari halaman Hutang pemasok supaya grup tetap ≤ 7 sub-menu.
const menuPembelian: ItemMenu[] = [
    // D-252: "Beli barang" = dari butuh sampai barang diterima. Permintaan pembelian dulu hanya terjangkau lewat tombol
    // di daftar Pesanan pembelian.
    // D-448: langsung membuka form belanja, tanpa halaman pilihan.
    {
        label: 'Catat belanja',
        href: '/kelola/pembelian/belanja-stok',
        izin: IzinTenant.PembelianKelola,
        kelompok: 'Beli barang',
    },
    {
        label: 'Permintaan pembelian',
        href: '/kelola/pembelian/permintaan',
        izin: IzinTenant.PembelianKelola,
        // D-436: bar, dapur, dan kasir cukup berizin mengajukan permintaan (hanya melihat milik sendiri).
        atau: IzinTenant.PembelianPermintaanBuat,
        fitur: 'pembelian.po',
        lanjutan: true,
        kelompok: 'Beli barang',
    },
    {
        label: 'Pesanan pembelian',
        href: '/kelola/pembelian/pesanan',
        izin: IzinTenant.PembelianKelola,
        fitur: 'pembelian.po',
        lanjutan: true,
        kelompok: 'Beli barang',
    },
    {
        label: 'Penerimaan barang',
        href: '/kelola/pembelian/penerimaan',
        izin: IzinTenant.PembelianKelola,
        kelompok: 'Beli barang',
    },
    // "Hutang & retur" = tagihan dari pemasok sampai lunas, beserta koreksinya. Membayar hutang lebih sering daripada
    // membuka daftar faktur.
    {
        label: 'Hutang pemasok',
        href: '/kelola/pembelian/hutang',
        izin: IzinTenant.PembelianKelola,
        kelompok: 'Hutang & retur',
    },
    {
        label: 'Faktur pembelian',
        href: '/kelola/pembelian/faktur',
        izin: IzinTenant.PembelianKelola,
        lanjutan: true,
        kelompok: 'Hutang & retur',
    },
    {
        label: 'Retur pembelian',
        href: '/kelola/pembelian/retur',
        izin: IzinTenant.PembelianKelola,
        lanjutan: true,
        kelompok: 'Hutang & retur',
    },
    {
        label: 'Nota debit',
        href: '/kelola/pembelian/nota-debit',
        izin: IzinTenant.PembelianKelola,
        fitur: 'pembelian.po',
        lanjutan: true,
        kelompok: 'Hutang & retur',
    },
    {
        label: 'Biaya tambahan',
        href: '/kelola/pembelian/biaya-tambahan',
        izin: IzinTenant.PembelianKelola,
        fitur: 'pembelian.po',
        lanjutan: true,
        kelompok: 'Hutang & retur',
    },
    { label: 'Pemasok', href: '/kelola/pembelian/pemasok', izin: IzinTenant.PembelianKelola },
    {
        label: 'Konsinyasi',
        href: '/kelola/pembelian/konsinyasi',
        izin: IzinTenant.PembelianKelola,
        fitur: 'pembelian.po',
        lanjutan: true,
    },
    // D-253: persetujuan PO, toleransi penerimaan, dan draf PO otomatis, dulu di Pengaturan.
    { label: 'Pengaturan pembelian', href: '/kelola/pembelian/pengaturan', izin: IzinTenant.PembelianPoSetujui },
];

// Grosir (F-12, §9.7, D-32): satu alur jual-kirim-tagih beserta returnya, cermin grup "Pembelian" di sisi beli.
const menuGrosir: ItemMenu[] = [
    { label: 'Pesanan grosir', href: '/kelola/grosir/pesanan', izin: IzinTenant.GrosirKelola, fitur: 'piutang.grosir' },
    {
        label: 'Surat jalan',
        href: '/kelola/grosir/surat-jalan',
        izin: IzinTenant.GrosirKelola,
        fitur: 'piutang.grosir',
    },
    {
        label: 'Faktur penjualan',
        href: '/kelola/grosir/faktur',
        izin: IzinTenant.GrosirKelola,
        fitur: 'piutang.grosir',
    },
    { label: 'Retur grosir', href: '/kelola/grosir/retur', izin: IzinTenant.GrosirKelola, fitur: 'piutang.grosir' },
    // Modul Salesman bagian 1: kunjungan & pesanan dari aplikasi salesman.
    {
        label: 'Kunjungan salesman',
        href: '/kelola/grosir/kunjungan',
        izin: IzinTenant.GrosirKelola,
        fitur: 'piutang.grosir',
        lanjutan: true,
    },
    // Modul Salesman bagian 3: kendaraan kanvas & rekap harian (muat, terjual, bongkar, setoran).
    {
        label: 'Kanvas',
        href: '/kelola/grosir/kanvas',
        izin: IzinTenant.GrosirKelola,
        fitur: 'piutang.grosir',
        lanjutan: true,
    },
    // D-253: kendaraan dan pengemudi yang membawa surat jalan, dipilih saat barang berangkat.
    {
        label: 'Armada pengiriman',
        href: '/kelola/grosir/armada',
        izin: IzinTenant.GrosirKelola,
        sektor: ['WHS', 'RTL-BLD', 'BIZ-MFG'],
        lanjutan: true,
    },
];

// F-06: grup menu "Shift & kas" (pemantauan back-office; layar kasir ada di aplikasi Flutter): shift (laporan.penjualan.lihat), kategori kas (akuntansi.kelola), pengaturan (outlet.kelola).
// F-16a/F-16b: data pelanggan, tier, pengaturan loyalti.
const menuPelanggan: ItemMenu[] = [
    { label: 'Daftar pelanggan', href: '/kelola/pelanggan', izin: IzinTenant.PelangganLihat },
    // F-12: piutang pelanggan (penjualan tempo) & pelunasan — ditagih terus, jadi di atas promo yang disiapkan sekali.
    {
        label: 'Piutang pelanggan',
        href: '/kelola/piutang',
        izin: IzinTenant.PelangganLihat,
        kelompok: 'Piutang & tagihan',
    },
    {
        label: 'Pelunasan piutang',
        href: '/kelola/piutang/pelunasan',
        izin: IzinTenant.PelangganLihat,
        kelompok: 'Piutang & tagihan',
    },
    // F-21 (D-166): invoice & penagihan B2B untuk jasa dan barang tanpa stok; rumahnya di grup yang sudah memuat piutang.
    {
        label: 'Invoice',
        href: '/kelola/invoice',
        izin: IzinTenant.InvoiceKelola,
        fitur: 'invoice.penagihan',
        kelompok: 'Piutang & tagihan',
    },
    {
        label: 'Promo',
        href: '/kelola/promo',
        izin: IzinTenant.PelangganLihat,
        fitur: 'promo.mesin',
        kecualiSektor: ['BIZ'],
        kelompok: 'Promo & loyalti',
    },
    // F-16c bagian 4b: klaim promo yang ditanggung pemasok.
    {
        label: 'Klaim promo pemasok',
        href: '/kelola/promo/klaim-pemasok',
        izin: IzinTenant.PelangganLihat,
        fitur: 'promo.mesin',
        kecualiSektor: ['BIZ'],
        kelompok: 'Promo & loyalti',
    },
    // D-299: Pusat WhatsApp, nomor pengirim per outlet (pindai QR). Hilang bila konsol belum mengaktifkan WhatsApp.
    {
        label: 'Pusat WhatsApp',
        href: '/kelola/pelanggan/whatsapp',
        izin: IzinTenant.PelangganKelola,
        fitur: 'integrasi.whatsapp',
        kecualiSektor: ['BIZ'],
        kelompok: 'Promo & loyalti',
    },
    // CRM-07: kampanye pesan WhatsApp bersegmen (hanya pelanggan yang setuju menerima promosi).
    {
        label: 'Kampanye pesan',
        href: '/kelola/pelanggan/kampanye',
        izin: IzinTenant.PelangganKelola,
        fitur: 'integrasi.whatsapp',
        kecualiSektor: ['BIZ'],
        kelompok: 'Promo & loyalti',
    },
    // D-253: tingkatan pelanggan, harga khusus per tier, dan aturan poin, dulu di Pengaturan.
    {
        label: 'Tier pelanggan',
        href: '/kelola/pelanggan/tier',
        izin: IzinTenant.PelangganLihat,
        kecualiSektor: ['BIZ'],
        fitur: 'pelanggan.loyalti',
        kelompok: 'Promo & loyalti',
    },
    {
        label: 'Pengaturan loyalti',
        href: '/kelola/pelanggan/loyalti',
        izin: IzinTenant.PelangganLihat,
        kecualiSektor: ['BIZ'],
        fitur: 'pelanggan.loyalti',
        kelompok: 'Promo & loyalti',
    },
    // F-16d bagian 1: isi deposit pelanggan dari kasir; CRM-06: gift card satu rumah dengannya (tab di halaman).
    {
        label: 'Deposit & gift card',
        href: '/kelola/pelanggan/isi-deposit',
        izin: IzinTenant.PelangganLihat,
        fitur: 'pelanggan.deposit',
        awalanLain: ['/kelola/pelanggan/gift-card'],
        kecualiSektor: ['BIZ'],
    },
    // F-16d bagian 2: saldo paket sesi pelanggan.
    {
        label: 'Saldo paket sesi',
        href: '/kelola/pelanggan/saldo-sesi',
        izin: IzinTenant.PelangganLihat,
        fitur: 'pelanggan.paket-sesi',
        sektor: ['SVC'],
    },
];

// D-101: grup "Tim" — satu daftar untuk akun masuk (pengguna) dan data karyawan; jadwal, absensi, komisi, gaji (karyawan.lihat).
const menuKaryawan: ItemMenu[] = [
    {
        label: 'Daftar tim',
        href: '/kelola/tim',
        izin: IzinTenant.KaryawanLihat,
        atau: IzinTenant.PenggunaLihat,
        kelompok: 'Staf & kehadiran',
    },
    {
        label: 'Jadwal kerja',
        href: '/kelola/karyawan/jadwal',
        izin: IzinTenant.KaryawanLihat,
        kelompok: 'Staf & kehadiran',
    },
    {
        label: 'Absensi',
        href: '/kelola/karyawan/absensi',
        izin: IzinTenant.KaryawanLihat,
        kelompok: 'Staf & kehadiran',
    },
    // Ringkasan per karyawan terhadap jadwal: hadir, terlambat, tidak masuk, cuti, jam kerja, lembur.
    {
        label: 'Rekap kehadiran',
        href: '/kelola/karyawan/rekap-kehadiran',
        izin: IzinTenant.KaryawanLihat,
        kelompok: 'Staf & kehadiran',
    },
    // EMP-03: cuti, sakit, dan izin dicatat pengelola; cuti berbayar bukan "tidak masuk" di rekap gaji.
    {
        label: 'Cuti & izin',
        href: '/kelola/karyawan/cuti',
        izin: IzinTenant.KaryawanLihat,
        lanjutan: true,
        kelompok: 'Staf & kehadiran',
    },
    // D-253: wajib berjadwal saat absen, toleransi terlambat, ambang lembur, dan pengingat shift, dulu di Pengaturan.
    {
        label: 'Aturan kehadiran',
        href: '/kelola/karyawan/aturan-kehadiran',
        izin: IzinTenant.KaryawanLihat,
        kelompok: 'Staf & kehadiran',
    },
    // F-18 bagian 2: komisi (aturannya pindah ke Pengaturan, D-27).
    {
        label: 'Laporan komisi',
        href: '/kelola/karyawan/komisi/laporan',
        izin: IzinTenant.KaryawanLihat,
        fitur: 'karyawan.komisi',
        // D-183: komisi lazim di Indonesia untuk capster/terapis/mekanik/crew (jasa), pelayan, SPG butik & toko HP,
        // sales toko bangunan, dan salesman grosir; tidak untuk kelontong, apotek, atau usaha jasa profesional.
        sektor: ['SVC', 'FNB', 'RTL-FSH', 'RTL-ELC', 'RTL-BLD', 'WHS'],
        kelompok: 'Gaji & insentif',
    },
    // D-253: dasar perhitungan komisi per staf pelayan atau per produk (aturan di sini, laporannya di sebelahnya).
    {
        label: 'Aturan komisi',
        href: '/kelola/karyawan/komisi',
        izin: IzinTenant.KaryawanLihat,
        fitur: 'karyawan.komisi',
        sektor: ['SVC', 'FNB', 'RTL-FSH', 'RTL-ELC', 'RTL-BLD', 'WHS'],
        kelompok: 'Gaji & insentif',
    },
    // F-18 bagian 3: kasbon, target penjualan.
    {
        label: 'Kasbon',
        href: '/kelola/karyawan/kasbon',
        izin: IzinTenant.KaryawanGajiKelola,
        lanjutan: true,
        kelompok: 'Gaji & insentif',
    },
    {
        label: 'Target penjualan',
        href: '/kelola/karyawan/target',
        izin: IzinTenant.KaryawanLihat,
        lanjutan: true,
        kelompok: 'Gaji & insentif',
    },
    // F-18 bagian 3: rekap gaji bulanan (memuat gaji).
    {
        label: 'Rekap gaji',
        href: '/kelola/karyawan/gaji',
        izin: IzinTenant.KaryawanGajiKelola,
        kelompok: 'Gaji & insentif',
    },
    // D-380: iuran BPJS opsional per usaha (bawaan mati), dipakai rekap gaji bulanan.
    {
        label: 'Aturan gaji',
        href: '/kelola/karyawan/aturan-gaji',
        izin: IzinTenant.KaryawanGajiKelola,
        lanjutan: true,
        kelompok: 'Gaji & insentif',
    },
    // D-253: izin tiap peran, bertetangga dengan Daftar tim dan Log audit.
    { label: 'Peran & izin', href: '/kelola/peran', izin: IzinTenant.PenggunaLihat },
    // D-27 (disesuaikan v6.49): log audit menjawab "siapa melakukan apa", jadi bertetangga dengan daftar tim.
    { label: 'Log audit', href: '/kelola/log-audit', izin: IzinTenant.AuditLihat },
];

/*
 * F-07b/F-09/F-06/F-15: grup menu "Penjualan & kasir" — semua yang terjadi di kasir hari itu, baca saja dari
 * back-office (layar kasirnya ada di aplikasi Flutter).
 *
 * D-27: grup "Shift & kas" digabung ke sini. Setelah pengaturan kasir/struk/gerbang & kategori kas pindah ke
 * Pengaturan, grup itu hanya menyisakan dua halaman, dan keduanya menjawab pertanyaan yang sama dengan daftar
 * penjualan: apa yang terjadi di kasir.
 */
const menuPenjualan: ItemMenu[] = [
    { label: 'Daftar penjualan', href: '/kelola/penjualan', izin: IzinTenant.LaporanPenjualanLihat },
    {
        label: 'Toko online & pengiriman',
        href: '/kelola/toko-online',
        izin: IzinTenant.TokoOnlineKelola,
        // Staf Gudang berizin `pengiriman.kelola` tanpa `toko-online.kelola` tetap menjangkau halaman Pengiriman.
        atau: IzinTenant.PengirimanKelola,
        gantiBilaHanyaAtau: { label: 'Pengiriman', href: '/kelola/pengiriman' },
        fitur: 'kanal.toko-online',
        // D-183: pesan lewat WhatsApp/tautan toko lazim untuk F&B, retail, grosir, laundry antar-jemput, dan percetakan;
        // bukan untuk salon, bengkel, gym, cuci kendaraan, atau usaha jasa profesional (mereka memakai reservasi/invoice).
        sektor: ['FNB', 'RTL', 'WHS', 'SVC-LDR', 'SVC-GEN'],
    },
    // F-12 bagian 2: pre-order & uang muka.
    // D-183: pre-order/PO + uang muka lazim di Indonesia untuk kue & katering (F&B), pre-order fashion, inden HP/elektronik,
    // buket florist, dan pesanan kustom (percetakan, konveksi).
    {
        label: 'Pre-order',
        href: '/kelola/pre-order',
        izin: IzinTenant.LaporanPenjualanLihat,
        sektor: ['FNB', 'RTL-FSH', 'RTL-ELC', 'RTL-FLR', 'SVC-GEN'],
    },
    // F-07 mode service: reservasi layanan jasa per staf.
    // D-145: usaha FnB murni melihat "Reservasi meja" (halaman lain, izin yang sama).
    {
        label: 'Reservasi',
        href: '/kelola/reservasi',
        izin: IzinTenant.ReservasiKelola,
        fitur: 'reservasi.layanan',
        // Pet shop: janji grooming/penitipan hewan.
        sektor: ['SVC', 'FNB', 'RTL-PET'],
        gantiBilaSektor: { sektor: ['FNB'], kecuali: ['SVC'], label: 'Reservasi meja', href: '/kelola/reservasi-meja' },
    },
    {
        label: 'Laundry',
        href: '/kelola/laundry',
        izin: IzinTenant.LaundryKelola,
        fitur: 'laundry.tiket',
        sektor: ['SVC-LDR'],
    },
    {
        label: 'Shift kasir',
        href: '/kelola/kasir/shift',
        izin: IzinTenant.LaporanPenjualanLihat,
        kelompok: 'Kasir harian',
    },
    // F-15: tutup harian (End of Day) per outlet.
    {
        label: 'Tutup harian',
        href: '/kelola/kasir/tutup-harian',
        izin: IzinTenant.LaporanPenjualanLihat,
        lanjutan: true,
        kelompok: 'Kasir harian',
    },
    // D-27 (disesuaikan v6.49): perangkat kasir dipakai tiap menambah kasir, mengganti HP, atau mencabut perangkat hilang.
    { label: 'Perangkat kasir', href: '/kelola/perangkat', izin: IzinTenant.PerangkatLihat, kelompok: 'Kasir harian' },
    // D-253: pengaturan kasir, struk, kategori kas, metode dan gerbang pembayaran dulu di Pengaturan, kini satu subgrup
    // dengan pekerjaan kasir yang dipengaruhinya.
    {
        label: 'Pengaturan kasir',
        href: '/kelola/kasir/pengaturan',
        izin: IzinTenant.OutletKelola,
        kecualiSektor: ['BIZ'],
        kelompok: 'Atur kasir',
    },
    {
        label: 'Pajak & biaya layanan',
        href: '/kelola/kasir/pajak',
        izin: IzinTenant.OutletKelola,
        kecualiSektor: ['BIZ'],
        kelompok: 'Atur kasir',
    },
    {
        label: 'Pengaturan struk',
        href: '/kelola/kasir/struk',
        izin: IzinTenant.OutletKelola,
        kecualiSektor: ['BIZ'],
        kelompok: 'Atur kasir',
    },
    {
        label: 'Kategori kas',
        href: '/kelola/kasir/kategori-kas',
        izin: IzinTenant.AkuntansiKelola,
        kecualiSektor: ['BIZ'],
        kelompok: 'Atur kasir',
    },
    {
        label: 'Metode pembayaran',
        href: '/kelola/panduan-awal/metode-pembayaran',
        izin: IzinTenant.PanduanAwalKelola,
        kecualiSektor: ['BIZ'],
        kelompok: 'Atur kasir',
    },
    // D-312: DOKU tidak mendukung sub account, jadi tiap tenant menempel akun merchant DOKU-nya sendiri (dana langsung ke
    // toko) di semua edisi. D-162 pernah menyembunyikannya di SaaS; sakelar server `integrasi.GerbangTokoTampil=false`
    // masih bisa menyembunyikannya (halaman dialihkan ke Metode pembayaran).
    {
        label: 'Gerbang pembayaran',
        href: '/kelola/pembayaran/gerbang',
        izin: IzinTenant.PembayaranGerbangAtur,
        kecualiSektor: ['BIZ'],
        kelompok: 'Atur kasir',
    },
];

// F-05a: grup menu "Akuntansi"; jurnal (baca saja) memakai laporan.keuangan.lihat (DesainF05a H-13).
// F-13a: bagan akun, pemetaan akun, kas & bank, dan laporan keuangan (lihat laporan.keuangan.lihat, ubah di halaman
// butuh akuntansi.kelola).
const menuAkuntansi: ItemMenu[] = [
    {
        label: 'Jurnal',
        href: '/kelola/akuntansi/jurnal',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Catatan keuangan',
    },
    {
        label: 'Buku besar',
        href: '/kelola/akuntansi/laporan/buku-besar',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Catatan keuangan',
    },
    {
        label: 'Neraca saldo',
        href: '/kelola/akuntansi/laporan/neraca-saldo',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Catatan keuangan',
    },
    // D-252: Kas & bank, pencairan dana, rekonsiliasi, giro, dan QRIS tanpa penjualan satu subgrup. Tiga yang terakhir
    // dulu hanya terjangkau lewat tombol di halaman Kas & bank dan Ctrl+K, kini punya tempat di menu.
    {
        label: 'Kas & bank',
        href: '/kelola/akuntansi/kas-bank',
        izin: IzinTenant.LaporanKeuanganLihat,
        kelompok: 'Kas, bank & giro',
    },
    // F-08 BR-08.4: pencairan dana non-tunai (J-08.1). Rumahnya di Akuntansi, bukan Penjualan, karena yang dikerjakan
    // di sini pembukuan uang masuk rekening & beban biaya pembayaran, pekerjaan yang sama dengan Kas & bank.
    {
        label: 'Pencairan dana',
        href: '/kelola/akuntansi/pencairan',
        izin: IzinTenant.LaporanKeuanganLihat,
        kelompok: 'Kas, bank & giro',
    },
    // FIN-09: mencocokkan rekening koran dengan catatan kas & bank.
    {
        label: 'Rekonsiliasi bank',
        href: '/kelola/akuntansi/rekonsiliasi',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Kas, bank & giro',
    },
    // F-12: giro/cek mundur dari pelanggan dan ke pemasok sampai cair atau ditolak.
    {
        label: 'Giro & cek mundur',
        href: '/kelola/akuntansi/giro',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Kas, bank & giro',
    },
    // E8: uang QRIS yang masuk tanpa penjualan, diputuskan dikembalikan atau diakui sebagai pendapatan lain.
    {
        label: 'QRIS tanpa penjualan',
        href: '/kelola/akuntansi/qris-tanpa-penjualan',
        izin: IzinTenant.LaporanKeuanganLihat,
        kelompok: 'Kas, bank & giro',
    },
    // D-253: bagan akun, pemetaan akun jurnal otomatis, dan anggaran tahunan, dulu di Pengaturan.
    {
        label: 'Bagan akun',
        href: '/kelola/akuntansi/akun',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Akun & anggaran',
    },
    {
        label: 'Pemetaan akun',
        href: '/kelola/akuntansi/pemetaan',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Akun & anggaran',
    },
    // F8 (FIN-11): anggaran vs realisasi.
    {
        label: 'Anggaran',
        href: '/kelola/akuntansi/anggaran',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Akun & anggaran',
    },
    // FIN-10 (v3.38): aset tetap & penyusutan otomatis bulanan (kerja berkala, jadi menu, bukan Pengaturan).
    {
        label: 'Aset tetap',
        href: '/kelola/akuntansi/aset-tetap',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
    },
    {
        label: 'Tutup buku',
        href: '/kelola/akuntansi/tutup-buku',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
    },
];

/*
 * F-14a: grup menu "Laporan" — yang dibaca pemilik.
 *
 * D-27: laporan keuangan (Laba rugi, Neraca, Arus kas) pindah ke sini dari grup Akuntansi. Pemilik mencarinya
 * sebagai laporan, bukan sebagai pekerjaan pembukuan; Akuntansi kini berisi pekerjaan pembukuannya sendiri
 * (jurnal, kas & bank, buku besar, neraca saldo, tutup buku). Bagan & pemetaan akun pindah ke Pengaturan.
 */
const menuLaporan: ItemMenu[] = [
    {
        label: 'Laporan penjualan',
        href: '/kelola/laporan/penjualan',
        izin: IzinTenant.LaporanPenjualanLihat,
        kecualiSektor: ['BIZ-JSA', 'BIZ-KTR'],
    },
    {
        label: 'Laporan pajak',
        href: '/kelola/laporan/pajak',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'laporan.lengkap',
    },
    {
        label: 'Laporan stok',
        href: '/kelola/laporan/stok',
        izin: IzinTenant.PersediaanLihat,
        fitur: 'laporan.lengkap',
        kecualiSektor: ['BIZ-JSA', 'BIZ-KTR'],
    },
    // §10.10: pembelian per pemasok, per produk, dan PO outstanding. Laporan apotek pindah ke Pengaturan (anggaran 7
    // sub-menu, D-27; jarang dibuka, seperti Pusat Unduhan).
    {
        label: 'Laporan pembelian',
        href: '/kelola/laporan/pembelian',
        izin: IzinTenant.PembelianKelola,
        fitur: 'laporan.lengkap',
    },
    // D-253: penjualan obat wajib resep, psikotropika, narkotika, dan data pendukung SIPNAP, dulu di Pengaturan.
    {
        label: 'Laporan apotek',
        href: '/kelola/laporan/apotek',
        izin: IzinTenant.LaporanPenjualanLihat,
        fitur: 'laporan.lengkap',
        sektor: ['RTL-PHR'],
        pintasanBeranda: true,
        keterangan: 'Penjualan obat wajib resep, psikotropika & narkotika, dan data pendukung SIPNAP.',
    },
    // D-255: uang masuk dan keluar kas & bank per periode, bahasa pemilik tanpa HPP.
    {
        label: 'Pemasukan & Pengeluaran',
        href: '/kelola/laporan/pemasukan-pengeluaran',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'laporan.lengkap',
        kelompok: 'Laporan keuangan',
    },
    {
        label: 'Laba rugi',
        href: '/kelola/akuntansi/laporan/laba-rugi',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'laporan.lengkap',
        kelompok: 'Laporan keuangan',
    },
    {
        label: 'Neraca',
        href: '/kelola/akuntansi/laporan/neraca',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Laporan keuangan',
        lanjutan: true,
    },
    {
        label: 'Arus kas',
        href: '/kelola/akuntansi/laporan/arus-kas',
        izin: IzinTenant.LaporanKeuanganLihat,
        fitur: 'akuntansi.penuh',
        kelompok: 'Laporan keuangan',
        lanjutan: true,
    },
    // D-124: ekspor besar disiapkan di latar belakang; D-27 (disesuaikan v6.49): tempat mengambilnya ada di grup Laporan.
    {
        label: 'Pusat Unduhan',
        href: '/kelola/unduhan',
        izin: IzinTenant.LaporanPenjualanLihat,
        atau: IzinTenant.LaporanKeuanganLihat,
    },
];

/** Item sub-menu yang aktif untuk URL ini: awalan terpanjang menang (/kelola/produk/impor vs /kelola/produk). */
export function CariSubMenuAktif(daftar: ItemMenu[], url: string): string | null {
    const jalur = url.split('?')[0] ?? url;
    const cocok = daftar
        .filter(
            (menu) =>
                jalur === menu.href ||
                jalur.startsWith(`${menu.href}/`) ||
                (menu.awalanLain ?? []).some((awalan) => jalur === awalan || jalur.startsWith(`${awalan}/`)),
        )
        .sort((a, b) => b.href.length - a.href.length);

    return cocok[0]?.href ?? null;
}

/** Item sub-menu Produk yang aktif untuk URL ini. */
export function CariMenuProdukAktif(url: string): string | null {
    return CariSubMenuAktif(menuProduk, url);
}

/*
 * D-407: peta menu samping. Tiap entri di dalam grup adalah satu kumpulan halaman, dan halaman-halamannya tampil sebagai
 * tab di atas halaman. Definisi izin, sektor, dan fitur tetap di daftar butir di atas, di sini hanya nama entri dan
 * urutan alamatnya. Butir yang lupa dipetakan tetap tampil di akhir (tidak pernah hilang) dan ditolak `AnggaranNavigasiTes`.
 */
export function SusunTab(butir: ItemMenu[], peta: [nama: string, alamat: string[]][]): ItemMenu[] {
    const terpetakan = peta.flatMap(([nama, alamat]) =>
        alamat.flatMap((href): ItemMenu[] =>
            butir.filter((b) => b.href === `/kelola/${href}`).map((b) => ({ ...b, kelompok: nama })),
        ),
    );
    const sudah = new Set(terpetakan.map((b) => b.href));

    return [
        ...terpetakan,
        ...butir
            .filter((b) => !sudah.has(b.href))
            .map((b): ItemMenu => {
                const tanpaKelompok = { ...b };
                delete tanpaKelompok.kelompok;

                return tanpaKelompok;
            }),
    ];
}

const tabPenjualan = SusunTab(menuPenjualan, [
    ['Daftar penjualan', ['penjualan', 'kasir/shift', 'kasir/tutup-harian']],
    ['Pesanan masuk', ['toko-online', 'pengiriman', 'pre-order', 'reservasi', 'reservasi-meja', 'laundry']],
    [
        'Atur kasir',
        [
            'kasir/pengaturan',
            'perangkat',
            'kasir/struk',
            'kasir/pajak',
            'panduan-awal/metode-pembayaran',
            'pembayaran/gerbang',
            'kasir/kategori-kas',
        ],
    ],
]);

// D-167: jasa profesional dan kontraktor tidak mengelola stok, jadi halaman stok disaring per butir di grup gabungan.
const tabProdukStok = SusunTab(
    [
        ...menuProduk,
        ...menuPersediaan.map((b): ItemMenu => ({
            ...b,
            kecualiSektor: [...(b.kecualiSektor ?? []), 'BIZ-JSA', 'BIZ-KTR'],
        })),
    ],
    [
        ['Produk', ['produk', 'daftar-harga', 'paket-sesi', 'produk/impor']],
        [
            'Stok',
            [
                'persediaan/saldo',
                'persediaan/kartu-stok',
                'persediaan/penyesuaian',
                'persediaan/transfer',
                'persediaan/permintaan',
                'persediaan/opname',
            ],
        ],
        ['Produksi & terbuang', ['persediaan/produksi', 'persediaan/bahan-terbuang']],
        [
            'Atur produk',
            ['kategori', 'satuan', 'kelompok-pilihan', 'kelompok-pajak', 'produk/harga-otomatis', 'stasiun-dapur'],
        ],
        [
            'Atur stok',
            ['persediaan/stok-awal', 'persediaan/stok-awal/impor', 'persediaan/rak', 'persediaan/pengaturan'],
        ],
    ],
);

const tabPembelian = SusunTab(menuPembelian, [
    ['Catat belanja', ['pembelian/belanja-stok']],
    ['Pesanan beli', ['pembelian/pesanan', 'pembelian/permintaan', 'pembelian/penerimaan']],
    [
        'Tagihan pemasok',
        [
            'pembelian/hutang',
            'pembelian/faktur',
            'pembelian/retur',
            'pembelian/nota-debit',
            'pembelian/biaya-tambahan',
            'pembelian/konsinyasi',
        ],
    ],
    ['Data pemasok', ['pembelian/pemasok', 'pembelian/pengaturan']],
]);

const tabGrosir = SusunTab(menuGrosir, [
    ['Pesanan & faktur', ['grosir/pesanan', 'grosir/surat-jalan', 'grosir/faktur', 'grosir/retur']],
    ['Salesman & kanvas', ['grosir/kunjungan', 'grosir/kanvas', 'grosir/armada']],
]);

const tabPelanggan = SusunTab(menuPelanggan, [
    ['Data pelanggan', ['pelanggan', 'pelanggan/tier', 'pelanggan/isi-deposit', 'pelanggan/saldo-sesi']],
    ['Tagihan', ['piutang', 'piutang/pelunasan', 'invoice']],
    ['Promo & poin', ['promo', 'pelanggan/loyalti', 'promo/klaim-pemasok']],
    ['Pesan WhatsApp', ['pelanggan/whatsapp', 'pelanggan/kampanye']],
]);

const tabKaryawan = SusunTab(menuKaryawan, [
    ['Tim & akses', ['tim', 'peran', 'log-audit']],
    [
        'Jadwal & absensi',
        [
            'karyawan/jadwal',
            'karyawan/rekap-kehadiran',
            'karyawan/absensi',
            'karyawan/cuti',
            'karyawan/aturan-kehadiran',
        ],
    ],
    [
        'Gaji & komisi',
        [
            'karyawan/gaji',
            'karyawan/kasbon',
            'karyawan/komisi/laporan',
            'karyawan/komisi',
            'karyawan/target',
            'karyawan/aturan-gaji',
        ],
    ],
]);

const tabKeuangan = SusunTab(menuAkuntansi, [
    [
        'Kas & bank',
        [
            'akuntansi/kas-bank',
            'akuntansi/pencairan',
            'akuntansi/rekonsiliasi',
            'akuntansi/giro',
            'akuntansi/qris-tanpa-penjualan',
        ],
    ],
    [
        'Pembukuan',
        ['akuntansi/jurnal', 'akuntansi/laporan/buku-besar', 'akuntansi/laporan/neraca-saldo', 'akuntansi/tutup-buku'],
    ],
    ['Akun & aset', ['akuntansi/akun', 'akuntansi/pemetaan', 'akuntansi/anggaran', 'akuntansi/aset-tetap']],
]);

const tabLaporan = SusunTab(menuLaporan, [
    ['Laporan usaha', ['laporan/penjualan', 'laporan/stok', 'laporan/pembelian', 'laporan/pajak', 'laporan/apotek']],
    [
        'Laporan uang',
        [
            'laporan/pemasukan-pengeluaran',
            'akuntansi/laporan/laba-rugi',
            'akuntansi/laporan/neraca',
            'akuntansi/laporan/arus-kas',
        ],
    ],
    ['Unduhan', ['unduhan']],
]);

// Menu back-office tenant berbasis izin (hanya UX; server tetap memeriksa izin lewat WajibIzinTenant).
/*
 * Menu back-office tenant berbasis izin (hanya UX; server tetap memeriksa izin lewat WajibIzinTenant).
 *
 * D-27 anggaran & peta navigasi: maksimal 12 entri di level ini dan 7 sub-menu per grup, diurutkan dari yang
 * paling sering dipakai ke yang paling jarang — bukan urutan modul kode. Halaman yang diatur sekali lalu tidak
 * disentuh lagi (master, pengaturan modul, outlet, pengguna, perangkat, log audit, langganan) tidak ada di sini;
 * rumahnya di `/kelola/pengaturan` (`Pustaka/DaftarPengaturan`), dan semuanya tetap bisa dicari lewat Ctrl+K.
 * Dijaga `AnggaranNavigasiTes`.
 */
export const daftarMenu: (ItemMenu | GrupMenu)[] = [
    { label: 'Beranda', href: '/kelola', izin: null, ikon: 'Beranda' },
    // D-23 C: semua yang perlu ditindaklanjuti (butir disaring izin di server).
    { label: 'Kotak tindakan', href: '/kelola/tindakan', izin: null, ikon: 'KotakMasuk' },
    {
        label: 'Penjualan',
        href: '/kelola/penjualan',
        izin: null,
        // D-167: usaha tanpa kasir (sektor Perusahaan) menagih lewat Invoice, bukan lewat kasir.
        kecualiSektor: ['BIZ'],
        ikon: 'Struk',
        labelSub: 'Menu penjualan',
        sub: tabPenjualan,
    },
    // D-407: Produk dan Persediaan satu grup.
    {
        label: 'Produk & stok',
        href: '/kelola/produk',
        izin: null,
        ikon: 'Produk',
        labelSub: 'Menu produk & stok',
        sub: tabProdukStok,
    },
    // F-04 fase 1: pembelian & hutang pemasok.
    {
        label: 'Pembelian',
        href: '/kelola/pembelian/pesanan',
        izin: null,
        ikon: 'Pembelian',
        labelSub: 'Menu pembelian',
        sub: tabPembelian,
    },
    // Grosir: penjualan besar ke pengecer, bersebelahan dengan Pembelian karena bentuk dokumennya cermin.
    {
        label: 'Grosir',
        href: '/kelola/grosir/pesanan',
        izin: IzinTenant.GrosirKelola,
        sektor: ['WHS', 'RTL-BLD', 'BIZ-MFG'],
        ikon: 'Pengiriman',
        labelSub: 'Menu grosir',
        sub: tabGrosir,
    },
    {
        label: 'Pelanggan',
        href: '/kelola/pelanggan',
        izin: null,
        ikon: 'Pelanggan',
        labelSub: 'Menu pelanggan',
        sub: tabPelanggan,
    },
    {
        label: 'Karyawan',
        href: '/kelola/tim',
        izin: null,
        ikon: 'Karyawan',
        labelSub: 'Menu karyawan',
        sub: tabKaryawan,
    },
    {
        label: 'Keuangan',
        href: '/kelola/akuntansi/jurnal',
        izin: null,
        ikon: 'Akuntansi',
        labelSub: 'Menu keuangan',
        sub: tabKeuangan,
    },
    // F-14a: laporan yang dibaca pemilik. D-27: kerja berkala, jadi di bawah menu operasional harian.
    {
        label: 'Laporan',
        href: '/kelola/laporan/penjualan',
        izin: null,
        ikon: 'Laporan',
        labelSub: 'Menu laporan',
        sub: tabLaporan,
    },
    // Pemisah: di bawah sini bukan kerja harian lagi.
    { label: 'Pengaturan', href: '/kelola/pengaturan', izin: null, ikon: 'Pengaturan', pemisah: true },
    { label: 'Bantuan', href: '/kelola/bantuan', izin: IzinTenant.BantuanTiketLihat, ikon: 'Dukungan' },
];

/**
 * Sumber data pencarian cepat. Aktif hanya bila halaman daftarnya (`alamat`) ada di menu yang boleh dilihat, jadi
 * mengikuti izin yang sama dengan sidebar; server tetap memeriksa izin & tenant pada endpoint JSON TabelData.
 */
/** Dokumen bernomor yang rinciannya ada di `{alamat}/{uuid}` (D-448). */
function SumberDokumen(
    id: string,
    label: string,
    alamat: string,
    ikon: SumberPencarian['ikon'],
    AmbilKeterangan: (b: Record<string, unknown>) => string | null = (b) =>
        typeof b.NamaPemasok === 'string' ? b.NamaPemasok : null,
): SumberPencarian {
    return {
        id,
        label,
        alamat,
        ikon,
        hanyaNomor: true,
        AmbilHasil: (b) => ({
            judul: String(b.Nomor),
            keterangan: AmbilKeterangan(b) || null,
            href: `${alamat}/${String(b.Uuid)}`,
        }),
    };
}

const sumberPencarian: SumberPencarian[] = [
    {
        id: 'produk',
        label: 'Produk',
        alamat: '/kelola/produk',
        ikon: 'Produk',
        AmbilHasil: (b) => ({
            judul: String(b.Nama),
            keterangan: typeof b.Sku === 'string' ? b.Sku : null,
            href: `/kelola/produk/${String(b.Uuid)}`,
        }),
    },
    {
        id: 'pelanggan',
        label: 'Pelanggan',
        alamat: '/kelola/pelanggan',
        ikon: 'Pelanggan',
        AmbilHasil: (b) => ({
            judul: String(b.Nama),
            keterangan: typeof b.NoHp === 'string' ? b.NoHp : null,
            href: `/kelola/pelanggan/${String(b.Uuid)}`,
        }),
    },
    {
        id: 'invoice',
        label: 'Invoice',
        alamat: '/kelola/invoice',
        ikon: 'Struk',
        AmbilHasil: (b) => ({
            judul: typeof b.Nomor === 'string' ? b.Nomor : 'Draf invoice',
            keterangan: typeof b.NamaPelanggan === 'string' ? b.NamaPelanggan : null,
            href: `/kelola/invoice/${String(b.Uuid)}`,
        }),
    },
    {
        id: 'penawaran',
        label: 'Penawaran',
        alamat: '/kelola/penawaran',
        ikon: 'Struk',
        AmbilHasil: (b) => ({
            judul: typeof b.Nomor === 'string' ? b.Nomor : 'Draf penawaran',
            keterangan: typeof b.NamaPelanggan === 'string' ? b.NamaPelanggan : null,
            href: `/kelola/penawaran/${String(b.Uuid)}`,
        }),
    },
    {
        id: 'pemasok',
        label: 'Pemasok',
        alamat: '/kelola/pembelian/pemasok',
        ikon: 'Pembelian',
        // Pemasok tidak punya halaman detail: buka daftarnya dengan pencarian nama ini.
        AmbilHasil: (b) => ({
            judul: String(b.Nama),
            keterangan: typeof b.Kode === 'string' ? b.Kode : null,
            href: `/kelola/pembelian/pemasok?${new URLSearchParams({ cari: String(b.Nama) }).toString()}`,
        }),
    },
    {
        id: 'nomor-seri',
        label: 'Nomor seri / IMEI',
        alamat: '/kelola/persediaan/kartu-stok/nomor-seri',
        ikon: 'Gudang',
        // Hasil membuka riwayat unitnya langsung (`?unit=`), bukan daftar pencarian.
        AmbilHasil: (b) => ({
            judul: String(b.Nomor),
            keterangan:
                [b.NamaProduk, b.LabelStatus].filter((x): x is string => typeof x === 'string').join(' | ') || null,
            href: `/kelola/persediaan/kartu-stok/nomor-seri?${new URLSearchParams({ cari: String(b.Nomor), unit: String(b.Uuid) }).toString()}`,
        }),
    },
    {
        id: 'penjualan',
        label: 'Penjualan',
        alamat: '/kelola/penjualan',
        ikon: 'Struk',
        AmbilHasil: (b) => ({
            judul: String(b.Nomor),
            keterangan: typeof b.NamaOutlet === 'string' ? b.NamaOutlet : null,
            href: `/kelola/penjualan/${String(b.Uuid)}`,
        }),
    },
    SumberDokumen('permintaan-pembelian', 'Permintaan pembelian', '/kelola/pembelian/permintaan', 'Pembelian'),
    SumberDokumen('pesanan-pembelian', 'Pesanan pembelian', '/kelola/pembelian/pesanan', 'Pembelian'),
    SumberDokumen('penerimaan-barang', 'Belanja & penerimaan barang', '/kelola/pembelian/penerimaan', 'Pembelian'),
    SumberDokumen('faktur-pembelian', 'Faktur pembelian', '/kelola/pembelian/faktur', 'Pembelian'),
    SumberDokumen('transfer-stok', 'Transfer stok', '/kelola/persediaan/transfer', 'Gudang', (b) =>
        [b.NamaGudangAsal, b.NamaGudangTujuan].filter((x): x is string => typeof x === 'string').join(' ke '),
    ),
];

/**
 * Halaman yang berumah sebagai tab di halaman lain (D-27: satu rumah menu, grup sudah di batas sub-menu). Ia tidak
 * punya entri menu, tetapi Ctrl+K harus tetap menemukannya; hanya muncul bila halaman induknya terlihat (izin sama).
 */
const halamanTurunan: (HalamanPencarian & { induk: string; izin?: KunciIzinTenant; sektor?: string[] })[] = [
    // F-21: templat invoice berulang dibuka dari tombol di daftar Invoice; grup Pelanggan sudah di batas sub-menu (D-27).
    {
        induk: '/kelola/invoice',
        label: 'Invoice berulang',
        href: '/kelola/invoice/berulang',
        grup: 'Pelanggan',
        ikon: 'Pelanggan',
        izin: IzinTenant.InvoiceKelola,
    },
    // F-21 bagian 3: penawaran harga dibuka dari tombol di daftar Invoice (grup Pelanggan sudah di batas sub-menu).
    {
        induk: '/kelola/invoice',
        label: 'Penawaran',
        href: '/kelola/penawaran',
        grup: 'Pelanggan',
        ikon: 'Pelanggan',
        izin: IzinTenant.InvoiceKelola,
    },
    // F-21 bagian 5: PPh dipotong pelanggan dibuka dari bagian di Laporan pajak (menu Laporan sudah di batas sub-menu).
    {
        induk: '/kelola/laporan/pajak',
        label: 'PPh dipotong pelanggan',
        href: '/kelola/laporan/pajak/pph-dipotong',
        grup: 'Laporan',
        ikon: 'Laporan',
        izin: IzinTenant.LaporanKeuanganLihat,
    },
    {
        induk: '/kelola/persediaan/kartu-stok',
        label: 'Riwayat nomor seri / IMEI',
        href: '/kelola/persediaan/kartu-stok/nomor-seri',
        grup: 'Produk & stok',
        ikon: 'Gudang',
        sektor: ['RTL-ELC', 'SVC-WRK', 'WHS'],
    },
    // Bengkel & servis elektronik (§9.10, §9.6, D-142): grup "Penjualan & kasir" sudah 7 sub-menu (D-27); perintah kerja & unit dibuka dari tombol
    // di Daftar penjualan, detail pelanggan, Kotak Tindakan, dan Ctrl+K. Tetap disaring izin `bengkel.kelola`.
    {
        induk: '/kelola/penjualan',
        label: 'Perintah kerja servis',
        href: '/kelola/bengkel/perintah-kerja',
        grup: 'Penjualan',
        ikon: 'Struk',
        izin: IzinTenant.BengkelKelola,
        sektor: ['SVC-WRK', 'RTL-ELC'],
    },
    {
        induk: '/kelola/penjualan',
        label: 'Kendaraan & perangkat pelanggan',
        href: '/kelola/bengkel/kendaraan',
        grup: 'Penjualan',
        ikon: 'Struk',
        izin: IzinTenant.BengkelKelola,
        sektor: ['SVC-WRK', 'RTL-ELC'],
    },
];

/**
 * Halaman & sumber data pencarian cepat untuk menu yang boleh dilihat (grup menu jadi keterangan halaman).
 *
 * D-27: halaman yang pindah dari menu samping ke Pengaturan (master, pengaturan modul, outlet, pengguna, perangkat,
 * log audit, langganan) tetap ikut di sini, jadi Ctrl+K tetap menemukan semuanya walau menu sampingnya diringkas.
 */
export function SusunPencarian(
    menuTerlihat: MenuTerlihat[],
    akses: PropsBersamaAplikasi['Akses'],
    edisi?: PropsBersamaAplikasi['Edisi'],
    sektorOutlet: string[] = [],
    whatsappPlatformAktif = false,
): {
    halaman: HalamanPencarian[];
    sumber: SumberPencarian[];
} {
    const menu = menuTerlihat.flatMap(({ menu: induk, sub }): HalamanPencarian[] =>
        sub.length === 0
            ? [{ label: induk.label, href: induk.href, grup: null, ikon: induk.ikon }]
            : sub.map((item) => ({ label: item.label, href: item.href, grup: induk.label, ikon: induk.ikon })),
    );
    const pengaturan = daftarPengaturan.flatMap(({ judul, butir }): HalamanPencarian[] =>
        butir
            .filter(
                (item) =>
                    CekButirSesuaiEdisi(item, edisi) &&
                    CekSesuaiSektor(item, sektorOutlet) &&
                    CekButirWhatsappTampil(item.fitur, whatsappPlatformAktif) &&
                    (item.izin === null ||
                        PunyaIzinTenant(akses, item.izin) ||
                        (item.atau !== undefined && PunyaIzinTenant(akses, item.atau))),
            )
            .map((item) => ({
                label: item.label,
                href: item.href,
                grup: `Pengaturan › ${judul}`,
                ikon: 'Pengaturan',
            })),
    );
    // Halaman yang rumahnya tab di halaman lain (bukan entri menu sendiri) ikut Ctrl+K selama induknya terlihat.
    const turunan = halamanTurunan.flatMap(({ induk, izin, sektor, ...halamanTurunanItem }): HalamanPencarian[] =>
        menu.some((ada) => ada.href === induk) &&
        (izin === undefined || PunyaIzinTenant(akses, izin)) &&
        CekSesuaiSektor({ sektor }, sektorOutlet)
            ? [halamanTurunanItem]
            : [],
    );
    // Halaman akun (menu avatar: langganan, keamanan akun) tidak ada di menu samping maupun Pengaturan, tetapi tetap dicari.
    const akunSaya = butirAkun
        .filter((item) => CekButirSesuaiEdisi(item, edisi) && (item.izin === null || PunyaIzinTenant(akses, item.izin)))
        .map((item): HalamanPencarian => ({ label: item.label, href: item.href, grup: 'Akun', ikon: 'Pengaturan' }));
    // Menu samping menang bila alamatnya sama, supaya satu halaman tidak muncul dua kali di hasil pencarian.
    const halaman = [
        ...menu,
        ...turunan,
        ...akunSaya,
        ...pengaturan.filter((item) => !menu.some((ada) => ada.href === item.href)),
    ];
    const alamatTerlihat = new Set(halaman.map((h) => h.href));

    return { halaman, sumber: sumberPencarian.filter((s) => alamatTerlihat.has(s.alamat)) };
}

function CekGrupMenu(menu: ItemMenu | GrupMenu): menu is GrupMenu {
    return 'sub' in menu;
}

/** Halaman yang rumahnya di Pengaturan (D-27), untuk menyalakan menu Pengaturan saat salah satunya dibuka. */
const butirPengaturan: ItemMenu[] = daftarPengaturan.flatMap(({ butir }) => butir);

/** Grup Pengaturan yang memuat jalur ini. */
function CariGrupPengaturan(jalur: string): GrupPengaturan | undefined {
    return daftarPengaturan.find(({ butir }) =>
        butir.some((item) => jalur === item.href || jalur.startsWith(`${item.href}/`)),
    );
}

/**
 * Jejak halaman di atas judul (D-27, D-274): **Beranda** (tautan), nama grup menu, lalu halaman induk (tautan) bila
 * halaman ini lebih dalam dari butir menunya, misalnya formulir Buat atau rincian dokumen. Induk dicari otomatis dari
 * menu, jadi ratusan halaman rincian punya jalan kembali ke daftarnya tanpa mengisi `jejak` satu per satu. Halaman yang
 * mengisi `jejak` sendiri memegang rantainya (induk otomatis dilewati agar tidak ganda). Halaman saat ini tidak
 * diulang karena sudah menjadi `<h1>`, dan Beranda sendiri tidak punya jejak.
 *
 * Untuk halaman yang rumahnya di Pengaturan, induknya adalah tautan **Pengaturan** beserta nama grupnya — tanpa itu
 * halaman yang keluar dari menu samping tidak punya petunjuk letak maupun jalan kembali.
 */
export function SusunJejak(url: string, menuTerlihat: MenuTerlihat[], jejakHalaman: ButirJejak[] = []): ButirJejak[] {
    const jalur = url.split('?')[0] ?? url;

    if (jalur === '/kelola') {
        return [];
    }

    const awal: ButirJejak[] = [{ label: 'Beranda', href: '/kelola' }];
    const grupPengaturan = CariGrupPengaturan(jalur);

    if (grupPengaturan !== undefined) {
        return [...awal, { label: 'Pengaturan', href: '/kelola/pengaturan' }, { label: grupPengaturan.judul }];
    }

    const grupMenu = menuTerlihat.find(
        ({ labelSub, sub }) => labelSub !== null && CariSubMenuAktif(sub, jalur) !== null,
    );

    if (grupMenu === undefined) {
        return awal;
    }

    const butirGrup: ButirJejak = { label: grupMenu.menu.label };
    const hrefInduk = CariSubMenuAktif(grupMenu.sub, jalur);
    const induk = grupMenu.sub.find((item) => item.href === hrefInduk);
    const halamanMemegangJejak = jejakHalaman.some((butir) => butir.href !== undefined);

    // Halaman lebih dalam dari butir menunya (Buat, rincian, cetak): butir itu jadi tautan kembali ke daftarnya.
    if (induk !== undefined && hrefInduk !== jalur && !halamanMemegangJejak) {
        // Nama grup dan nama halaman induknya sering sama (grup Produk berisi halaman Produk): cukup satu tautan,
        // bukan "Produk › Produk".
        if (induk.label === butirGrup.label) {
            return [...awal, { label: induk.label, href: induk.href }];
        }

        return [...awal, butirGrup, { label: induk.label, href: induk.href }];
    }

    return [...awal, butirGrup];
}

/**
 * Menu utama yang aktif untuk URL ini (grup untuk seluruh sub-menunya).
 *
 * D-27: Pengaturan menyala untuk seluruh halaman yang rumahnya di sana — termasuk `/kelola/peran` (di bawah
 * Pengguna & peran) dan `/kelola/keamanan/pin` — supaya menu samping tetap menunjukkan posisi pengguna setelah
 * halaman-halaman itu keluar dari level utama.
 */
export function CekMenuAktif(href: string, url: string): boolean {
    if (href === '/kelola') {
        return url === '/kelola';
    }

    const grup = daftarMenu.find((menu): menu is GrupMenu => CekGrupMenu(menu) && menu.href === href);

    if (grup) {
        return CariSubMenuAktif(grup.sub, url) !== null;
    }

    if (href === '/kelola/pengaturan') {
        return url.startsWith(href) || CariSubMenuAktif(butirPengaturan, url) !== null;
    }

    return url.startsWith(href);
}

type MenuTerlihat = { menu: ItemMenu; labelSub: string | null; sub: ItemMenu[] };

export { CekSesuaiSektor };

/**
 * Menu utama yang boleh dilihat pemegang akses ini beserta sub-menunya; grup tanpa sub-menu boleh disembunyikan.
 * Audit #33: `sektorOutlet` menyaring menu khusus sektor; `sederhana` menyembunyikan menu `lanjutan`.
 */
function PilihTampilanItem(akses: PropsBersamaAplikasi['Akses'], sektorOutlet: string[]) {
    return (menu: ItemMenu): ItemMenu => {
        const gantiSektor = menu.gantiBilaSektor;

        if (
            gantiSektor !== undefined &&
            sektorOutlet.length > 0 &&
            CekSesuaiSektor({ sektor: gantiSektor.sektor }, sektorOutlet) &&
            !CekSesuaiSektor({ sektor: gantiSektor.kecuali }, sektorOutlet)
        ) {
            return { ...menu, label: gantiSektor.label, href: gantiSektor.href };
        }

        if (menu.gantiBilaHanyaAtau === undefined || menu.izin === null || PunyaIzinTenant(akses, menu.izin)) {
            return menu;
        }

        const tanpaFitur: ItemMenu = { ...menu, ...menu.gantiBilaHanyaAtau };
        delete tanpaFitur.fitur;

        return tanpaFitur;
    };
}

export function SaringMenuTerlihat(
    akses: PropsBersamaAplikasi['Akses'],
    opsi: {
        sektorOutlet?: string[];
        sederhana?: boolean;
        edisi?: 'Saas' | 'Lisensi' | undefined;
        whatsappPlatformAktif?: boolean;
    } = {},
): MenuTerlihat[] {
    const CekBoleh = (menu: ItemMenu) =>
        (menu.edisi === undefined || menu.edisi === (opsi.edisi ?? 'Saas')) &&
        (menu.izin === null ||
            PunyaIzinTenant(akses, menu.izin) ||
            (menu.atau !== undefined && PunyaIzinTenant(akses, menu.atau))) &&
        CekSesuaiSektor(menu, opsi.sektorOutlet ?? []) &&
        CekButirWhatsappTampil(menu.fitur, opsi.whatsappPlatformAktif === true) &&
        !(opsi.sederhana === true && menu.lanjutan === true);

    return daftarMenu.flatMap((menu): MenuTerlihat[] => {
        if (!CekBoleh(menu)) {
            return [];
        }

        if (!CekGrupMenu(menu)) {
            return [{ menu, labelSub: null, sub: [] }];
        }

        const sub = menu.sub.filter(CekBoleh).map(PilihTampilanItem(akses, opsi.sektorOutlet ?? []));
        const pertama = sub[0];

        return pertama === undefined ? [] : [{ menu: { ...menu, href: pertama.href }, labelSub: menu.labelSub, sub }];
    });
}

/** Bagian sub-menu: butir tunggal (`kelompok` null) atau satu subgrup yang bisa dilipat (D-252). */
export type BagianSubMenu = { kelompok: string | null; item: ItemMenu[] };

/**
 * Membagi daftar sub-menu rata menjadi bagian-bagian menurut `kelompok` (D-252). Butir berurutan dengan kelompok sama
 * menjadi satu subgrup. Subgrup yang tersisa kurang dari dua butir terlihat (karena izin, sektor, atau mode sederhana)
 * dirender rata, supaya tidak ada subgrup berisi satu halaman.
 */
export function BagiKelompokSub(sub: ItemMenu[]): BagianSubMenu[] {
    const bagian: BagianSubMenu[] = [];

    for (const item of sub) {
        const kelompok = item.kelompok ?? null;
        const terakhir = bagian[bagian.length - 1];

        if (kelompok !== null && terakhir?.kelompok === kelompok) {
            terakhir.item.push(item);
        } else {
            bagian.push({ kelompok, item: [item] });
        }
    }

    return bagian.flatMap((b): BagianSubMenu[] =>
        b.kelompok !== null && b.item.length < 2 ? b.item.map((item) => ({ kelompok: null, item: [item] })) : [b],
    );
}

/**
 * D-407: tab kumpulan halaman untuk URL ini, atau null bila bukan halaman kumpulan. Hanya di halaman daftarnya
 * (alamat butir atau `awalanLain`), bukan di formulir atau rincian yang sudah punya jejak untuk kembali.
 */
export function SusunTabHalaman(url: string, menuTerlihat: MenuTerlihat[]): { judul: string; item: ItemMenu[] } | null {
    const jalur = url.split('?')[0] ?? url;

    for (const { sub } of menuTerlihat) {
        const href = CariSubMenuAktif(sub, jalur);
        const butir = sub.find((b) => b.href === href);

        if (butir === undefined) {
            continue;
        }

        if (butir.kelompok === undefined || (jalur !== butir.href && !(butir.awalanLain ?? []).includes(jalur))) {
            return null;
        }

        const item = sub.filter((b) => b.kelompok === butir.kelompok);

        return item.length < 2 ? null : { judul: butir.kelompok, item };
    }

    return null;
}

type PropsButirSub = {
    item: ItemMenu;
    aktif: boolean;
    terkunci: FiturPaket['Terkunci'];
    saatTerkunci: (kunci: string) => void;
};

/** Satu halaman di dalam sub-menu: tautan, atau tombol bergembok bila fiturnya di luar paket. */
function ButirSubMenu({ item, aktif, terkunci, saatTerkunci }: PropsButirSub) {
    const kunci = item.fitur !== undefined && item.fitur in terkunci ? item.fitur : null;

    return (
        <SidebarMenuSubItem>
            <SidebarMenuSubButton asChild isActive={aktif} className={kelasTombolSubMenuSidebar}>
                {kunci === null ? (
                    <Link href={item.href} aria-current={aktif ? 'page' : undefined}>
                        {item.label}
                    </Link>
                ) : (
                    <button
                        type="button"
                        aria-haspopup="dialog"
                        aria-label={`${item.label} (perlu naik paket)`}
                        onClick={() => saatTerkunci(kunci)}
                    >
                        <span className="min-w-0 flex-1 truncate text-left">{item.label}</span>
                        <LockIcon aria-hidden="true" className="size-3.5 shrink-0" />
                    </button>
                )}
            </SidebarMenuSubButton>
        </SidebarMenuSubItem>
    );
}

/**
 * Satu kumpulan halaman di dalam grup (D-407): satu tautan ke halaman pertamanya yang tidak terkunci, halaman lainnya
 * jadi tab di atas halaman. Kalau semua terkunci paket, tombolnya membuka dialog naik paket.
 */
function KumpulanSubMenu({
    judul,
    item,
    subAktif,
    terkunci,
    saatTerkunci,
}: Omit<PropsButirSub, 'item' | 'aktif'> & {
    judul: string;
    item: ItemMenu[];
    subAktif: string | null;
}) {
    const tujuan = item.find((b) => b.fitur === undefined || !(b.fitur in terkunci)) ?? item[0];

    return tujuan === undefined ? null : (
        <ButirSubMenu
            item={{ ...tujuan, label: judul }}
            aktif={item.some((b) => b.href === subAktif)}
            terkunci={terkunci}
            saatTerkunci={saatTerkunci}
        />
    );
}

/**
 * Satu menu utama sidebar. Grup bersub-menu adalah tombol Collapsible: klik label membuka/menutup sub-menu dengan
 * animasi tinggi dan chevron memutar 90°. Saat sidebar diciutkan menjadi ikon (sub-menu tak terlihat), klik langsung
 * menuju sub-menu pertama. Grup halaman aktif terbuka sejak awal (tanpa animasi saat dimuat).
 */
function ItemMenuSidebar({
    menu,
    labelSub,
    sub,
    url,
    terkunci,
    saatTerkunci,
    lencana = 0,
}: MenuTerlihat & {
    url: string;
    terkunci: FiturPaket['Terkunci'];
    saatTerkunci: (kunci: string) => void;
    /** D-204: jumlah yang perlu ditindak (lencana merah di kanan label; titik merah di sidebar yang diciutkan). */
    lencana?: number;
}) {
    const { state, isMobile } = useSidebar();
    const subAktif = labelSub === null ? null : CariSubMenuAktif(sub, url);
    const aktif = labelSub === null ? CekMenuAktif(menu.href, url) : subAktif !== null;
    const [terbuka, AturTerbuka] = useState(subAktif !== null);
    const ikon = menu.ikon ? <IkonNavigasi nama={menu.ikon} /> : null;

    if (labelSub === null) {
        return (
            // D-27: `pemisah` memberi garis di atas item, memisahkan kerja harian dari pengaturan & bantuan.
            <SidebarMenuItem className={menu.pemisah === true ? 'mt-2 border-t border-sidebar-border pt-2' : undefined}>
                <SidebarMenuButton asChild isActive={aktif} tooltip={menu.label} className={kelasTombolMenuSidebar}>
                    <Link href={menu.href} aria-current={aktif ? 'page' : undefined}>
                        {ikon}
                        <span>{menu.label}</span>
                        {lencana > 0 ? <span className="sr-only">, {String(lencana)} perlu ditindak</span> : null}
                    </Link>
                </SidebarMenuButton>
                {lencana > 0 ? (
                    <>
                        <SidebarMenuBadge
                            aria-hidden="true"
                            className="right-2 bg-bahaya px-1.5 text-keterangan font-semibold text-bahaya-teks peer-data-[active=true]/menu-button:text-bahaya-teks peer-hover/menu-button:text-bahaya-teks"
                        >
                            {lencana > 99 ? '99+' : String(lencana)}
                        </SidebarMenuBadge>
                        <span
                            aria-hidden="true"
                            className="pointer-events-none absolute top-1 right-1 hidden size-2.5 rounded-full bg-bahaya group-data-[collapsible=icon]:block"
                        />
                    </>
                ) : null}
            </SidebarMenuItem>
        );
    }

    const TanganiKlikGrup = (peristiwa: MouseEvent<HTMLButtonElement>) => {
        if (state === 'collapsed' && !isMobile) {
            peristiwa.preventDefault();
            router.visit(menu.href);
        }
    };

    return (
        <Collapsible asChild open={terbuka} onOpenChange={AturTerbuka}>
            <SidebarMenuItem>
                <CollapsibleTrigger asChild onClick={TanganiKlikGrup}>
                    <SidebarMenuButton
                        isActive={aktif}
                        tooltip={menu.label}
                        className={cn(kelasTombolMenuSidebar, kelasTombolGrupSidebar)}
                    >
                        {ikon}
                        <span>{menu.label}</span>
                        <ChevronRightIcon aria-hidden="true" className={kelasChevronGrupSidebar} />
                    </SidebarMenuButton>
                </CollapsibleTrigger>
                <CollapsibleContent className="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down">
                    <nav aria-label={labelSub}>
                        <SidebarMenuSub className="mt-1 mb-1">
                            {BagiKelompokSub(sub).map((bagian) =>
                                bagian.kelompok === null ? (
                                    bagian.item.map((item) => (
                                        <ButirSubMenu
                                            key={item.href}
                                            item={item}
                                            aktif={subAktif === item.href}
                                            terkunci={terkunci}
                                            saatTerkunci={saatTerkunci}
                                        />
                                    ))
                                ) : (
                                    <KumpulanSubMenu
                                        key={bagian.kelompok}
                                        judul={bagian.kelompok}
                                        item={bagian.item}
                                        subAktif={subAktif}
                                        terkunci={terkunci}
                                        saatTerkunci={saatTerkunci}
                                    />
                                ),
                            )}
                        </SidebarMenuSub>
                    </nav>
                </CollapsibleContent>
            </SidebarMenuItem>
        </Collapsible>
    );
}

/** F-00: banner selama langganan Tertunggak (masa tenggang) atau Ditangguhkan (hanya lihat, export, bayar). */
function BannerLangganan({ tenant, bolehBayar }: { tenant: TenantAktif; bolehBayar: boolean }) {
    const ajakan = bolehBayar ? (
        <Link href="/kelola/langganan" className="font-semibold text-brand underline">
            Bayar tagihan di menu Langganan
        </Link>
    ) : (
        <span>Hubungi pemilik usaha untuk membayar tagihan.</span>
    );

    if (tenant.StatusLangganan === 'Tertunggak') {
        return (
            <Pemberitahuan jenis="peringatan" judul="Tagihan langganan belum dibayar">
                <p>
                    Periode langganan berakhir {FormatTanggalWaktu(tenant.PeriodeSelesai)}. Semua fitur tetap berjalan
                    {tenant.BatasTenggangPada ? ` sampai ${FormatTanggalWaktu(tenant.BatasTenggangPada)}` : ''}. Setelah
                    itu langganan ditangguhkan dan data tidak bisa diubah.
                </p>
                <p className="mt-1">{ajakan}</p>
            </Pemberitahuan>
        );
    }

    if (tenant.StatusLangganan === 'Ditangguhkan') {
        return (
            <Pemberitahuan jenis="bahaya" judul="Langganan ditangguhkan">
                <p>
                    Anda masih bisa masuk, melihat dan mengekspor data. Mengubah data dan berjualan di POS terkunci
                    sampai tagihan dibayar.
                </p>
                <p className="mt-1">{ajakan}</p>
            </Pemberitahuan>
        );
    }

    return null;
}

/**
 * Tata letak back-office tenant (/kelola): bilah menu samping shadcn/ui berbasis izin (bisa diciutkan menjadi ikon,
 * menjadi Sheet di layar sempit), bilah atas dengan remah roti & menu akun, lalu banner status dan isi halaman.
 * Menu modul ditambahkan per flow (F-01 dst.). `PenyediaTur` (PLT-12) membungkus semuanya agar tombol Bantuan dan
 * pemicu otomatis di Beranda bisa menjalankan tur produk.
 */
export default function TataLetakAplikasi(props: PropsTataLetak) {
    return (
        <PenyediaTur>
            <IsiTataLetakAplikasi {...props} />
        </PenyediaTur>
    );
}

function IsiTataLetakAplikasi({ judul, jejak = [], tanpaJejak = false, children }: PropsTataLetak) {
    const { props, url } = usePage<PropsBersamaAplikasi>();
    const tenantAktif = props.TenantAktif;
    const sektorOutlet = props.SektorOutlet ?? [];
    const whatsappPlatformAktif = props.WhatsappPlatformAktif === true;
    const menuTerlihat = SaringMenuTerlihat(props.Akses, {
        sektorOutlet,
        edisi: props.Edisi,
        whatsappPlatformAktif,
    });
    const pencarian = SusunPencarian(
        SaringMenuTerlihat(props.Akses, { sektorOutlet, edisi: props.Edisi, whatsappPlatformAktif }),
        props.Akses,
        props.Edisi,
        sektorOutlet,
        whatsappPlatformAktif,
    );
    const namaInduk = tenantAktif?.Nama ?? props.NamaAplikasi;
    const tabHalaman = tenantAktif && props.Akses ? SusunTabHalaman(url, menuTerlihat) : null;
    const hrefTabAktif = tabHalaman === null ? null : CariSubMenuAktif(tabHalaman.item, url.split('?')[0] ?? url);
    // D-23: fitur di luar paket (gembok di menu) dan dialog penawarannya.
    const terkunci = props.FiturPaket?.Terkunci ?? {};
    const [kunciPenawaran, AturKunciPenawaran] = useState<string | null>(null);
    const penawaran = kunciPenawaran === null ? undefined : terkunci[kunciPenawaran];

    return (
        <SidebarProvider defaultOpen={BacaSidebarTerbuka()}>
            <Head title={judul} />
            {kunciPenawaran !== null && penawaran ? (
                <DialogNaikPaket
                    kunci={kunciPenawaran}
                    penawaran={penawaran}
                    namaPaket={props.FiturPaket?.NamaPaket ?? null}
                    bolehKelola={PunyaIzinTenant(props.Akses, IzinTenant.LanggananKelola)}
                    saatTutup={() => AturKunciPenawaran(null)}
                />
            ) : null}
            <Sidebar collapsible="icon" className="border-sidebar-border">
                <KepalaSidebarMerek nama={props.NamaAplikasi} />
                <SidebarContent>
                    {tenantAktif && props.Akses ? (
                        <nav aria-label="Menu utama" data-tur="menu-samping">
                            <SidebarGroup className="px-3 py-3">
                                <SidebarGroupContent>
                                    <SidebarMenu>
                                        {menuTerlihat.map((terlihat) => (
                                            <ItemMenuSidebar
                                                key={terlihat.menu.label}
                                                {...terlihat}
                                                url={url}
                                                terkunci={terkunci}
                                                saatTerkunci={AturKunciPenawaran}
                                                lencana={
                                                    terlihat.menu.href === '/kelola/tindakan'
                                                        ? (props.TindakanPerluDicek ?? 0)
                                                        : 0
                                                }
                                            />
                                        ))}
                                    </SidebarMenu>
                                </SidebarGroupContent>
                            </SidebarGroup>
                        </nav>
                    ) : null}
                </SidebarContent>
                {/* D-27: Keamanan akun pindah ke menu akun di kanan atas, tempat orang mencarinya. */}
                {/* Rel hanya pintasan tetikus (tabIndex -1); tombol di bilah atas adalah kontrol yang diumumkan. */}
                <SidebarRail aria-hidden="true" aria-label={undefined} title="Buka atau tutup menu samping" />
            </Sidebar>
            <div
                data-slot="sidebar-inset"
                className="tata-kelola relative flex w-full min-w-0 flex-1 flex-col bg-latar"
            >
                {props.AksesDukungan ? (
                    <BannerAksesDukungan sesi={props.AksesDukungan} namaUsaha={tenantAktif?.Nama ?? null} />
                ) : null}
                {/* D-27: remah roti pindah dari kepala ke atas judul halaman sebagai `JejakHalaman`. */}
                <KepalaTataLetak
                    induk={namaInduk}
                    judul={judul}
                    remah={false}
                    identitasUsaha={
                        tenantAktif
                            ? {
                                  nama: tenantAktif.Nama,
                                  tautanLogo: tenantAktif.TautanLogo,
                              }
                            : null
                    }
                >
                    <PencarianCepat halaman={pencarian.halaman} sumber={pencarian.sumber} />
                    {/* PLT-12: bantuan kontekstual dari Pusat Bantuan Payoung; edisi Lisensi tidak punya Pusat Bantuan. */}
                    {props.Edisi === 'Lisensi' ? null : (
                        <TombolBantuan
                            bolehHubungiDukungan={PunyaIzinTenant(props.Akses, IzinTenant.BantuanTiketKelola)}
                        />
                    )}
                    <LonceNotifikasi belumDibaca={props.NotifikasiBelumDibaca ?? 0} />
                    <MenuAkun
                        nama={props.Pengguna?.Nama}
                        email={props.Pengguna?.Email}
                        tenant={tenantAktif}
                        bolehKelolaLangganan={PunyaIzinTenant(props.Akses, IzinTenant.LanggananKelola)}
                        bisaAbsen={props.AbsenSaya === true}
                        bisaSlipGaji={props.SlipSaya === true}
                    />
                </KepalaTataLetak>
                <main className="mx-auto flex w-full max-w-6xl flex-col gap-3 px-4 py-4 sm:gap-4 sm:py-6">
                    {tanpaJejak ? null : <JejakHalaman jejak={[...SusunJejak(url, menuTerlihat, jejak), ...jejak]} />}
                    {/* PGL-16: petugas dukungan tidak mengurus akun Owner, jadi banner milik Owner tidak ditampilkan. */}
                    {!props.AksesDukungan && props.Pengguna && !props.Pengguna.EmailTerverifikasi ? (
                        <BannerVerifikasiEmail email={props.Pengguna.Email} />
                    ) : null}
                    {/* P-10 PGL-19: pengumuman & jadwal pemeliharaan dari pengelola platform. */}
                    {props.PengumumanPlatform && props.PengumumanPlatform.length > 0 ? (
                        <BannerPengumuman pengumuman={props.PengumumanPlatform} />
                    ) : null}
                    {/* D-38: verifikasi dua langkah paket Bisnis ditunda selama trial, cukup pengingat. */}
                    {!props.AksesDukungan && props.PengingatDuaFaktor ? (
                        <Pemberitahuan jenis="info" judul="Aktifkan verifikasi dua langkah">
                            {props.Edisi === 'Lisensi'
                                ? 'Akun Pemilik, Admin, dan Akuntan menyimpan data penjualan dan keuangan. Sebaiknya lindungi dengan kode dari ponsel saat masuk.'
                                : 'Paket Bisnis mewajibkan verifikasi dua langkah untuk Pemilik, Admin, dan Akuntan. Selama masa coba semua menu tetap terbuka.'}{' '}
                            <Link href="/kelola/keamanan" className="font-semibold text-brand underline">
                                Aktifkan sekarang
                            </Link>
                        </Pemberitahuan>
                    ) : null}
                    {/* BR-P06.5: pengumuman versi materiil dokumen legal selama masa pengumuman. */}
                    {!props.AksesDukungan && props.PengumumanLegal.length > 0 ? (
                        <Pemberitahuan jenis="info" judul="Perubahan dokumen legal">
                            <ul className="flex flex-col gap-1">
                                {props.PengumumanLegal.map((pengumuman) => (
                                    <li key={`${pengumuman.Label}-${pengumuman.Versi}`}>
                                        {pengumuman.Label} versi {pengumuman.Versi} berlaku mulai{' '}
                                        {FormatTanggal(pengumuman.BerlakuMulai)}.{' '}
                                        <a href={pengumuman.Tautan} className="font-semibold text-brand underline">
                                            Baca perubahannya
                                        </a>
                                    </li>
                                ))}
                            </ul>
                            <p className="mt-1">Anda akan diminta menyetujuinya setelah tanggal berlaku.</p>
                        </Pemberitahuan>
                    ) : null}
                    {!props.AksesDukungan && tenantAktif ? (
                        <BannerLangganan
                            tenant={tenantAktif}
                            bolehBayar={PunyaIzinTenant(props.Akses, IzinTenant.LanggananKelola)}
                        />
                    ) : null}
                    {tabHalaman === null ? null : (
                        <TabTautan
                            label={`Halaman ${tabHalaman.judul}`}
                            tab={tabHalaman.item.map((b) => {
                                const kunci = b.fitur !== undefined && b.fitur in terkunci ? b.fitur : null;

                                return {
                                    label: b.label,
                                    href: b.href,
                                    aktif: b.href === hrefTabAktif,
                                    saatKunci: kunci === null ? undefined : () => AturKunciPenawaran(kunci),
                                };
                            })}
                        />
                    )}
                    {/* D-277: judul dan isi halaman satu badan. Halaman yang hanya berisi keterangan, aksi, dan tabel tampil sebagai satu kartu (Gaya/Aplikasi.css). */}
                    <div data-slot="badan-halaman" className="badan-halaman">
                        <JudulHalaman>{judul}</JudulHalaman>
                        <PenyediaAksiHalaman>{children}</PenyediaAksiHalaman>
                    </div>
                </main>
            </div>
            <DialogHasil berhasil={props.Kilat} gagal={props.errors.Umum} penanda={props} galatBidang={props.errors} />
            <PemberitahuanMelayang />
        </SidebarProvider>
    );
}
