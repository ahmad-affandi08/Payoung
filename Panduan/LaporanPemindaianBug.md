# Laporan pemindaian bug (25 Desember 2026)

> **Status 25/12/2026: sudah dikerjakan (PRD v7.310, D-455).** Isi di bawah garis adalah temuan awal apa adanya.
> Kasir 1.0.53+67 dan Owner 1.0.7+18 perlu dirilis supaya perbaikannya sampai ke pengguna.

## Status perbaikan

**Diperbaiki:** semua butir A1 sampai A7, B1 sampai B6, serta C, D, dan E, kecuali yang tertulis di bawah ini.

**Ditemukan saat memperbaiki, ikut diperbaiki**
- Penjualan yang satu barisnya dilayani tiga staf gagal 500 saat sinkron (`PencatatKomisiPenjualan`), sehingga
  tertahan di perangkat kasir. Ini temuan paling berat dari seluruh pekerjaan.
- Impor stok awal menolak tanggal hari ini, dan umur hutang serta umur uang belum cair kurang satu hari (UTC vs WIB).
- Transaksi kasir (jual, retur, void, deposit, pre-order) bisa masuk ke shift yang baru saja ditutup di perangkat itu.

**Ternyata bukan bug**
- B3 bagian `MasukPinKasir`: percobaan PIN sudah dipesan atomik di `PenguncianPin::PesanPercobaan`. Login dan 2FA memang perlu dan sudah diperbaiki.
- `SimpanMetodePembayaran` (urutan kembar tidak merusak apa pun) dan `ArtikelBantuan.UrlVideo` (sudah tertolak di jalur lain).
- Halaman Pusat WhatsApp bertanya ke gerbang saat dibuka: disengaja, supaya saldo langsung masuk.

**Sengaja ditunda**
- B7 saldo uang laci menjumlahkan jurnal semua outlet: angkanya benar, hanya berat di skala besar. Perlu indeks baru.
- Bengkel: kueri per baris sparepart (jumlah barisnya kecil), notifikasi DOKU tanpa jendela waktu (status selalu
  ditanyakan balik ke DOKU), cache fitur paket lintas permintaan.

**Batas pengujian**
- Race condition diperbaiki dengan kunci dan pesanan atomik. Suite dua proses yang ada lulus 7/7, sebagian besar perbaikan race lain belum punya uji dua proses.
- Aplikasi Kasir dan Owner belum dicoba di HP sungguhan.
- Nilai `DB_QUEUE_RETRY_AFTER` di server belum dilihat: hapus atau isi minimal 960.

---

Cakupan: seluruh kode, dibagi ke 11 agent baca-saja (server PHP per domain, rute dan penjadwal, frontend React,
aplikasi Kasir, aplikasi Owner dan paket Dart). Dicari: N+1 query, race condition, bug logika.

**Cara baca laporan ini**
- **[Sudah dicek]** = saya membaca ulang kodenya sendiri setelah laporan agent masuk.
- **[Dari agent]** = isi laporan agent, belum saya cek ulang.
- Tidak ada yang dijalankan (tanpa tes, tanpa build, tanpa reproduksi). Semua murni bacaan kode.
- Tidak ada kode yang diubah. Berkas ini satu-satunya yang ditambahkan.

**Kesimpulan singkat:** kode inti uang, stok, jurnal, tagihan, QRIS, dan sinkron sudah dijaga kunci,
transaksi, dan indeks unik dengan baik. Tidak ada bug uang berat yang terbukti. Yang nyata: satu bug throttle
yang bisa memblokir checkout toko online, satu celah hak akses, satu tugas malam yang bisa berhenti di tengah,
dan beberapa masalah di aplikasi Owner dan Kasir.

---

## A. Perbaiki lebih dulu

### A1. Batas permintaan (throttle) angka dipakai bersama semua rute | Tinggi | [Sudah dicek]
- Lokasi: `vendor/laravel/framework/.../ThrottleRequests.php` (`resolveRequestSignature`), dipakai ±179 rute `throttle:N,M`
  di `routes/web.php` dan berkas rute lain.
- Masalah: untuk `throttle:20,1` (angka), kunci penghitung hanya `domain|IP` (tamu) atau id pengguna (login).
  Nama rute tidak ikut. Semua rute ber-throttle angka berbagi satu penghitung, dan batas terkecil kena duluan.
- Contoh nyata: pembeli toko online memuat menu (`/gambar/{produk}` batas 300) lalu menekan Pesan
  (`/pesan` batas 20). Setelah 20 gambar dimuat dalam semenit, tombol Pesan dijawab 429.
  Di wifi kafe (satu IP) semua pembeli berbagi satu penghitung.
- Untuk pengguna login: pencarian Pusat Bantuan (`throttle:120,1`) berbagi penghitung dengan aksi `throttle:5,1`
  dan `10,1` (ekspor data, ganti sektor, atur PIN, bayar langganan).
- Catatan: rute yang memakai limiter bernama (`pesan-sendiri-*`, `kios-*`) tidak kena. Yang kena adalah toko online
  tenant (`/{slug}/pesan`, `/gambar`, `/keranjang/hitung`, `/pesanan/...`), situs publik, dan banyak rute back-office.
- Saran: ganti ke limiter bernama per rute (`RateLimiter::for`), atau beri awalan unik per rute.
- Belum direproduksi. Perlu uji: buka menu toko online yang gambarnya banyak lalu tekan Pesan.

### A2. Reset kata sandi/PIN anggota bisa dipakai untuk naik hak akses | Sedang | [Sudah dicek]
- Lokasi: `Domain/Organisasi/Aksi/AturUlangKataSandiAnggota.php` (dan `AturUlangPinAnggota.php`).
- Masalah: yang dicek hanya "bukan diri sendiri", "target aktif", "Pemilik hanya oleh Pemilik", dan subset outlet
  (hanya bila pelaku dibatasi outlet). Tidak ada cek bahwa izin target tidak lebih tinggi dari izin pelaku.
  Pemberian peran sudah punya aturan itu (`PemeriksaAksesAnggota`), reset belum.
- Skenario: peran kustom (mis. "Manajer SDM") dengan izin `pengguna.ubah` dan semua outlet mengatur ulang
  kata sandi seorang Admin atau Akuntan, lalu masuk sebagai orang itu. Peran bawaan tidak terkena.
- Terkait [Dari agent]: `PenjagaAnggota` (dipakai nonaktifkan dan ubah akses) tidak memeriksa cakupan outlet target,
  jadi manajer outlet A berperan kustom bisa menonaktifkan anggota outlet B.
- Saran: pakai aturan anti-eskalasi yang sama di semua aksi tersebut.

### A3. Tugas malam loyalti berhenti di tenant pertama yang gagal | Sedang | [Sudah dicek]
- Lokasi: `Console/Perintah/ProsesLoyaltiPelangganPerintah.php` (loop `foreach ($daftar as $idTenant)`).
- Masalah: `try/finally` hanya memulihkan konteks, tidak menangkap galat per tenant. Satu galat menghentikan tenant
  sesudahnya. Perintah saudara (`TutupAbsensiTerbukaPerintah`, `KirimNotifikasiKehadiranPerintah`) sudah menangkapnya.
- Akibat: poin kedaluwarsa, evaluasi tier, hangus paket sesi, dan kedaluwarsa gift card tidak jalan untuk tenant
  di belakangnya, berulang tiap malam, tanpa peringatan.
- Saran: tangkap `Throwable` per tenant, laporkan, lanjut, dan kembalikan FAILURE bila ada galat.

### A4. Absen masuk/keluar dari kasir (jalur lama) menerima jam tanpa batas | Sedang | [Sudah dicek sebagian]
- Lokasi: `Domain/Karyawan/Layanan/PenanganSinkronAbsensi.php`, `Aksi/CatatAbsensiMasukPos.php`.
- Masalah: `MasukPada`/`KeluarPada` dari klien tidak dicek (tidak di masa depan, tidak terlalu lama), tidak ada cek
  absen terbuka ganda, dan tidak ditandai `PerluDicek`. UI-nya sudah dihapus (D-180), tetapi handler server masih aktif.
- Akibat: klien lama dengan jam salah bisa membuat hari masuk di tanggal lain, dan karyawan berupah per hari masuk
  ikut dibayar di rekap gaji.
- Saran: tolak waktu di masa depan (toleransi kecil) dan yang terlalu lama, atau tandai `PerluDicek`, atau matikan handler.

### A5. Aplikasi Owner: tiga masalah | Sedang | [Dari agent]
- **OWN-1** Form catat pengeluaran memakai satu Idempotency-Key untuk semua percobaan, dan server memasang kunci
  `:proses` 60 detik yang tidak dilepas bila gagal. Ditolak karena validasi, diperbaiki, lalu Simpan lagi dalam 60 detik
  dijawab 409 "sedang diproses". [Sudah dicek: `Cache::add(...':proses')` ada, tidak ada pelepasan di kontroler.]
- **OWN-2** `BingkaiPemilik` menyegarkan dua data tiap 15 detik tanpa henti, termasuk saat di latar belakang atau terkunci.
  Dibiarkan semalaman sekitar 11.500 permintaan. `KlienPemilik` tidak punya penahan 403/429 seperti `KlienPos`.
- **OWN-3** Respons 401 tanpa badan `Galat` (WiFi kafe dengan captive portal, WAF) dianggap sesi habis dan pemilik
  dikeluarkan beserta data tersimpan. `KlienPos` sengaja tidak begitu.

### A6. Aplikasi Kasir: dua masalah | Sedang | [Sudah dicek sebagian]
- **KSR-1** `PanelBayar._Selesaikan` hanya menangkap `GalatKasir` (`on GalatKasir catch` + `finally`). Galat lain
  (SQLite penuh, `StateError`) lolos tanpa pesan. Kasir bisa menekan Bayar lagi. [Dari agent: uuid penjualan dibuat
  baru di `Bayar`, jadi bila tulis pertama sebenarnya berhasil, penjualan bisa tercatat dua kali.]
- **MEJ-1** [Dari agent] Tiap tarikan snapshot meja (±7 detik) memuat seluruh outbox `Penjualan.Buat` dan men-decode
  JSON-nya untuk mencari `UuidPesanan`, dan ETag dikosongkan selama ada item tertunda. Bila outbox menumpuk,
  layar kasir tersendat.

### A7. Rincian Laba Rugi tidak sama dengan angka laporan di tahun yang sudah ditutup | Sedang | [Sudah dicek]
- Lokasi: `Domain/Akuntansi/Kueri/RincianLaporan.php` lewat `BukuBesar::KueriMutasi`. `LabaRugi.php:45` mengecualikan
  jurnal `TutupTahun`, rincian tidak.
- Akibat: rentang yang memuat 31 Desember tahun yang sudah ditutup, rincian akun pendapatan memuat baris penutupan.
  Total rincian bisa nol atau berbeda dari angka di Laba Rugi, dan pemilik mengira laporan salah.
- Saran: kecualikan `TutupTahun` di rincian akun pendapatan/HPP/beban, atau beri label khusus.

---

## B. Sedang, sebagian besar [Dari agent]

- **B1. Isian jumlah membuang semua titik** [Sudah dicek]. `Pustaka/MasukanJumlah.ts` (`BersihkanMasukanJumlah`)
  menghapus `.` sebagai pemisah ribuan. Mengetik `0.5` atau `1.5` (titik desimal papan angka) menjadi `5` atau `15`
  pada isian kuantitas (transfer, penyesuaian, opname, produksi). Tes hanya menguji format koma.
- **B2. Checkout toko online memakai Uuid baru tiap tekan Pesan** [Sudah dicek]. `Halaman/Publik/TokoOnline.tsx`:
  `Uuid: BuatUlid()` di dalam `Pesan`. Jaringan lambat lalu tekan lagi bisa membuat dua pesanan dan dua tagihan QRIS.
  Halaman pesan meja sudah menyimpan Uuid tetap, checkout toko online belum.
- **B3. Race batas percobaan login/2FA/PIN**. Pola `tooManyAttempts`, validasi, lalu `hit` tidak atomik di
  `SesiKontroler`, `Pemilik/V1/AutentikasiKontroler`, dan `MasukPinKasir`. Permintaan paralel bisa melampaui batas.
  `POST /masuk` web tidak punya throttle di tingkat rute.
- **B4. `retry_after` antrean 90 detik** (`config/queue.php`, env `DB_QUEUE_RETRY_AFTER`) lebih pendek dari timeout
  tugas panjang (ekspor data 900 dtk, jalan manual jadwal 900 dtk, posting stok awal 300 dtk). Bila env produksi tidak
  diatur lebih besar, tugas diambil pekerja kedua. **Perlu dicek nilai env di server** (saya tidak membaca `.env`).
- **B5. Pelunasan piutang tidak dibatasi cakupan outlet** (`SimpanPembayaranPiutang`, `BatalkanPembayaranPiutang`,
  daftar/form pelunasan). Daftar piutang, nota, pengingat, dan hapus-buku sudah dibatasi. Peran khusus satu outlet
  dengan izin `akuntansi.kelola` bisa melunasi atau membatalkan pelunasan outlet lain.
- **B6. Draf PO otomatis memuat seluruh riwayat** (`Pembelian/Kueri/KebutuhanBeliUlang.php:265-300`). Mengambil semua
  baris penerimaan dan PO produk terkait lalu mengambil yang terbaru di PHP. Versi yang benar sudah ada di
  `HargaBeliTerakhirProduk.php` (window function).
- **B7. Saldo uang laci menjumlahkan jurnal semua outlet sambil mengunci barisnya**
  (`Akuntansi/Kueri/SaldoUangLaci.php`). Belanja stok dari laci satu outlet bisa menahan outlet lain.

---

## C. N+1 dan beban kueri

Yang berdampak setiap permintaan:
- **`AksesPengguna` tidak terdaftar sebagai `scoped`** [Sudah dicek: tidak ada pendaftarannya di
  `PenyediaAplikasi.php`]. Tiap konsumen (`WajibIzinTenant`, `WajibPanduanAwal`, `BagikanDataInertia`, dll) membuat
  instance baru dan mengulang 2 kueri izin. Saran: `$this->app->scoped(AksesPengguna::class)`.
- **Props bersama Inertia** [Dari agent] menjalankan ±20-30 kueri tiap pindah halaman `/kelola`
  (`FiturPaket`, `RingkasanLanggananTenant` dua kali, `SektorOutletTenant` dua kali). Cache pendek per tenant akan memangkasnya.

Yang berdampak di tugas terjadwal (skala puluhan ribu tenant):
- `tindakan:buat-notifikasi-operasional` (tiap jam) menghitung ulang Kotak Tindakan penuh untuk tiap anggota tiap tenant.
- Perintah per jam/harian (`KirimPengingatReservasi`, `TutupHarianOtomatis`, `KirimInsightMingguan`, `BuatDrafPoOtomatis`,
  `JalankanInvoiceBerulang`, `KirimPengingatPiutang`) memakai `AmbilSemuaIdTenant()` dan bukan `IdTenantDenganPekerjaan`.
- `IdTenantDenganPekerjaan` berbatas 5.000, jadi tenant ke-5.001 dan seterusnya tidak dijangkau perintah yang barisnya tidak habis diproses.
- `KirimNotifikasiKehadiran` mengunjungi tenant yang notifikasinya dimatikan tiap 5 menit.
- Penulisan satu per satu (`updateOrCreate` per tenant) di `PerbaruiAnalitikTenant` dan `HitungSkorKesehatanTenant`.

Yang berdampak di halaman tertentu:
- Impor mutasi bank 5.000 baris: satu pencarian kandidat dan satu simpan per baris di satu transaksi (`CocokkanMutasiBankOtomatis`).
- Daftar klaim pemasok (satu kueri jurnal per baris), opname batch/seri (`HitungMutasiSejakSnapshot` per baris),
  `DokumenGudangPos` (±100 kueri per muat), `TambahanMassal` rekap gaji 500 baris, pengingat piutang otomatis,
  ringkasan umur piutang (memuat semua piutang terbuka ke PHP), `UbahVoucherMassal`, aksi massal harga.
- Kotak Tindakan memuat tanpa batas: uang muka online belum kembali, pembayaran belum dicairkan (`PenyediaTindakanPenjualan`,
  `PembayaranBelumDicairkan`).
- Halaman Pusat WhatsApp bertanya ke gerbang pembayaran secara sinkron (sampai 3 top-up) tiap dibuka.
- Aplikasi Kasir: stream hitung ulang stok/kuota tiap perubahan outbox tanpa debounce (`LayananStokTersedia`),
  `KonteksPenjualan.Muat` ±25 kueri berurutan, `RepositoriKatalog` (belum diperiksa).
- Aplikasi Owner: provider memantau seluruh objek saringan padahal hanya memakai `outlet`, sehingga mengganti tanggal
  memuat ulang semua layar (OWN-4).
- Frontend: polling tanpa henti di layar kios saat QR kedaluwarsa, status pesanan online, dan `MemeriksaPembayaran`;
  `retry: true` tanpa batas di pesan meja.

---

## D. Race kecil (data tetap aman karena indeks unik, tetapi pengguna kedua mendapat error 500)

- `SimpanMetodePembayaran` (`max('Urutan') + 1` tanpa unik), `SimpanOutlet`/`BuatOutletKanvas` (kode outlet),
  `SimpanAnggaran`, `PutuskanMutasiBank`, `ImporMutasiBank`, `TambahNomorPengirimWhatsapp` (batas 6 nomor),
  `PenyediaAkunPeran` (cek-lalu-buat, indeksnya belum diperiksa).
- `TerimaPesanMasukDukungan`: webhook ganda bisa membuat dua tiket, batas harian bisa terlampaui.
  `KirimPesanObrolan`: bisa membuat dua tiket obrolan.
- `JadwalkanUlangReservasi`: status tidak dicek ulang setelah kunci, reservasi yang sudah Selesai/Dibatalkan bisa bergeser.
- `UbahStatusRilis`/`AturVersiMinimum`: status dicek pada data basi. `SimpanKupon`: kuota bisa diturunkan di bawah pemakaian.
- Harga: harga lama dibaca sebelum kunci (`TetapkanHargaDasarProduk`, `UbahHargaProdukMassal`, `SimpanVarianMassal`, `AturHargaKanal`).
  Harga otomatis dari antrean bisa menimpa sunting pemilik.
- `SegarkanTopUpSaldoWhatsapp`: status bisa tampil Kedaluwarsa padahal sudah Lunas. `BukuSaldoWhatsapp.Pakai`: cek kolam di luar transaksi.
- `PencatatMetrikApi`: baca-ubah-tulis cache tanpa increment atomik, error rate dan p95 bisa meleset.
- Kasir: `PengaturProdukHabis` (jawaban polling basi menimpa perubahan lokal), `LayananReturPenjualan.Simpan`,
  tutup shift (pratinjau lalu simpan tidak satu transaksi, `LayananTutupShift`), `LayananMasuk` (hitung PIN gagal tidak atomik),
  `TerapkanSnapshot` meja, status printer.
- Frontend: `useSimpanOtomatis` (Terbitkan saat simpan otomatis jalan: dialog tidak muncul tanpa pesan), respons hitung keranjang
  toko online lama menimpa yang baru (TO-2), lima `DialogKonfirmasi` tanpa `memproses` (hitung ulang harga otomatis, hapus, tarik kredit WA).

---

## E. Bug ringan lain

**Zona waktu (UTC vs WIB), dini hari 00.00-07.00 WIB**
- `PemasukanPengeluaran::PotongSampaiHariIni` memakai `today()` UTC, laporan "bulan ini sampai hari ini" terpotong sampai kemarin.
- Nomor perintah kerja bengkel (`SimpanPerintahKerja`) memakai bulan UTC. Grafik jam rekap shift Kasir memakai zona perangkat.
- Frontend: "Hari ini/Kemarin" di preset laporan dan tanggal bawaan `FormulirPelanggan` memakai zona peramban atau UTC.

**Hak akses dan data pribadi**
- `PenyamarDataPribadi`: kunci bernilai array tidak ikut disamarkan.
- `KompresorGambar` menyimpan gambar KYC yang tidak bisa diolah apa adanya (termasuk EXIF GPS). Berkasnya terenkripsi, internal.
- `ArtikelBantuan.UrlVideo` tidak dicek skema (`javascript:` bisa tersimpan oleh penyunting konten, lalu terbuka di domain dashboard).
- Draf lokal form (`payoung:draf:`) tidak dihapus saat keluar dari peramban bersama.
- Pendaftaran token push Owner tanpa penanganan galat dan tidak diulang. Logout Owner saat offline tidak mencabut token server.
- Notifikasi DOKU tidak punya jendela waktu `Request-Timestamp` (sudah dimitigasi: status ditanyakan balik ke DOKU).

**Lain-lain**
- Pelanggan pada komisi staf: `Porsi` dibulatkan 4 desimal sehingga progres target meleset beberapa rupiah (`PencatatKomisiPenjualan`).
- Laporan langganan: pelanggan berbayar menghitung tagihan Rp 0 (kupon 100%). `TerimaPembayaranLangganan` tidak mengecek metode transfer manual.
- PIN diatur ulang tidak membersihkan kunci percobaan lama (`AturUlangPinAnggota`, `AturPinSendiri`).
- Cache lisensi `static` per proses di worker berumur panjang (`LisensiBerlaku`).
- `MesinPromo.dart`: `BeliXGratisY` tanpa penjaga `ukuran <= 0` dan `DiskonPersenItem` memakai `persen!`, beda dari versi PHP untuk data promo rusak.
  `Retry-After` tanpa batas atas di `KlienPos`. `AmbilDesimal` mengubah angka JSON jadi teks lewat double.
- `LembarOpsiProduk` toko online menjumlahkan harga dengan `Number` (aman untuk rupiah bulat).
- Bantuan Owner: tiket dan balasan tanpa Idempotency-Key, kartu persetujuan tanpa `Key` (state `_sibuk` bisa pindah kartu saat daftar bergeser).

---

## F. Yang diperiksa dan hasilnya bersih

Sinkron penjualan, void, retur, deposit, idempotensi `UuidKlien`/`Idempotency-Key`, buku stok inti (`CatatMutasiStok`),
penomoran dokumen, `PostingJurnal` dan kunci periode, tutup tahun, penyusutan, penagihan/refund/komisi mitra,
pelunasan QRIS dan webhook (status dan jumlah ditanyakan balik ke gerbang), penjaga SSRF webhook keluar,
impor katalog, mesin harga, aktivasi perangkat, PIN offline, 2FA, batas paket, sesi dukungan, rekap gaji,
kasbon, tukar shift, absensi web, mesin kalkulasi Dart yang dibandingkan baris demi baris dengan PHP,
kode ESC/POS printer, transaksi atomik penjualan di Kasir. Tidak ada `float` untuk uang di kode yang dibaca.

## G. Tidak sempat diperiksa

Sebagian kecil tiap area (daftar lengkap ada di laporan tiap agent): aksi grosir/pencairan/faktur penjualan, promo,
`ImporPelanggan`, `TerapkanTemplateSektor`, layar laporan besar di web dan Owner, `LayananTiketDapur`, `AntreanCetak`,
`RepositoriKatalog`, `LayananDeposit`/`LayananSalesman`/`LayananGudang` di Kasir, kontroler konsol Pengelola, nilai `.env` produksi.
Hasil "bersih" hanya berlaku untuk berkas yang dibaca.

## H. Batas laporan ini

Semua temuan berasal dari membaca kode. Tidak ada yang direproduksi, dan tes Pest tidak dijalankan
(MySQL lokal mati). Race condition khususnya baru terbukti lewat uji dua proses (suite `tests/Konkurensi`).
