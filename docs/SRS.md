# PIKAT — Software Requirements Specification

**Versi:** 1.0  
**Status:** Baseline rancangan MVP  
**Institusi:** SMKN 1 Katapang  
**Nama sistem:** PIKAT (Peminjaman Inventaris dan Kelola Aset TKJ)

## 1. Tujuan dokumen

Dokumen ini menetapkan kebutuhan fungsional, nonfungsional, ruang lingkup, aktor, dan kriteria penerimaan PIKAT. Dokumen menjadi acuan implementasi dan pengujian. Perubahan kebutuhan harus dicatat, bukan diasumsikan oleh pengembang.

## 2. Gambaran sistem

PIKAT adalah aplikasi web untuk mengelola inventaris laboratorium TKJ, stok bahan/perlengkapan, serta transaksi peminjaman dan pengembalian. Sistem membedakan:

1. **Aset individual:** setiap unit fisik memiliki identitas unik dan dapat ditelusuri satu per satu.
2. **Barang kuantitas:** barang dikelola berdasarkan jumlah dan satuan.
3. **Paket praktik:** template/pengelompokan item yang dapat digunakan untuk mempercepat transaksi; paket bukan otomatis aset fisik tersendiri.
4. **Bahan habis pakai:** barang kuantitas yang dicatat keluar dan dikonsumsi, tanpa kewajiban pengembalian.

### Masalah yang diselesaikan

- Unit bisa kembali tanpa adaptor atau kabelnya. Tanpa catatan apa yang ikut diserahkan, tidak ada yang tahu siapa yang terakhir membawanya, dan alatnya tidak bisa dipakai peminjam berikutnya.
- Ketersediaan, keterlambatan, dan kerusakan sulit ditelusuri dari catatan terpisah.

Karena itu kelengkapan alat (adaptor, kabel power, dan lainnya) adalah kebutuhan inti, bukan fitur tambahan: menjadi bagian dari tanggung jawab peminjam, dicatat saat diserahkan, dan dicek saat kembali.

## 3. Tujuan bisnis

- Memusatkan data inventaris TKJ.
- Mengetahui lokasi, kondisi, dan ketersediaan aset.
- Mencatat pengajuan, persetujuan, serah-terima, dan pengembalian.
- Memastikan alat kembali beserta kelengkapannya: yang diserahkan tercatat per unit, dan yang kurang diselesaikan sebelum unitnya dipinjamkan lagi.
- Mencatat keterlambatan, kerusakan, dan tindak lanjut.
- Menyediakan laporan inventaris dan transaksi.

## 4. Ruang lingkup MVP

### Termasuk
- Login dan manajemen akun manual.
- Role: `admin`, `toolman`, `kaprog`, `student`, `teacher` (Guru).
- Master kategori, lokasi, manufacturer, dan katalog barang.
- Pengelolaan aset individual.
- Pengelolaan stok barang kuantitas.
- Mutasi stok dan histori.
- Import CSV dengan preview, validasi, dan hasil per baris.
- Pengajuan transaksi dengan banyak item.
- Persetujuan/penolakan oleh Toolman.
- Serah-terima dan pengembalian.
- Kelengkapan per unit: dicatat saat diserahkan, dicek saat kembali, dan diselesaikan bila kurang.
- Pemeriksaan kondisi.
- Restriction keterlambatan yang aktif segera setelah melewati tenggat.
- Pengecualian restriction oleh Toolman dengan alasan.
- Laporan dasar dan audit log.

### Tidak termasuk MVP
- Registrasi mandiri siswa.
- SSO sekolah.
- Aplikasi mobile native.
- Integrasi WhatsApp/Telegram.
- Pembayaran denda.
- Integrasi IoT.
- Prediksi kerusakan berbasis AI.
- Pengiriman notifikasi eksternal otomatis.

## 5. Aktor dan hak akses

| Aktor | Hak akses utama |
|---|---|
| Admin | Mengelola akun, role, master data, konfigurasi, melihat laporan dan audit |
| Toolman | Mengelola inventaris/stok, memproses pengajuan, checkout, return, inspection, restriction |
| Kaprog | Melihat dashboard dan laporan, menindaklanjuti kerusakan, dan meminjam seperti Guru; tidak memproses transaksi rutin pada MVP |
| Guru (`teacher`) | Melihat katalog Guru, mengajukan peminjaman, melihat transaksinya sendiri; tanpa batas unit per kelompok dan tanpa restriction |
| Student | Melihat katalog, mengajukan peminjaman, melihat transaksi dan restriction miliknya |

Akun siswa dan Guru dibuat secara manual oleh Admin atau Toolman. Tidak ada yang dapat mendaftarkan akun sendiri. Rincian siapa meminjam apa: BR-030a sampai BR-030e.

## 6. Kebutuhan fungsional

### FR-01 Authentication & User Management
- FR-01.1 Pengguna harus login untuk mengakses area terproteksi.
- FR-01.2 Admin/Toolman dapat membuat akun siswa dan Guru secara manual.
- FR-01.3 Admin mengelola role dan status akun.
- FR-01.4 Data siswa dapat memuat nomor induk dan kelas.
- FR-01.5 Akun nonaktif tidak dapat login.
- FR-01.6 Siswa hanya dapat melihat data profil dan transaksi miliknya.

### FR-02 Master Data & Catalog
- FR-02.1 Admin/Toolman dapat mengelola kategori, lokasi, manufacturer, dan katalog barang.
- FR-02.2 Katalog barang memiliki mode pelacakan `individual` atau `quantity`.
- FR-02.3 Katalog menyimpan nama, spesifikasi, kategori, manufacturer opsional, satuan, dan aturan peminjaman.
- FR-02.4 Katalog dapat ditandai aktif/nonaktif.
- FR-02.5 Katalog dengan histori transaksi tidak boleh dihapus permanen melalui operasi normal.

### FR-03 Asset Management
- FR-03.1 Aset individual dibuat sebagai unit fisik terpisah.
- FR-03.2 Setiap aset memiliki Inventory Number unik.
- FR-03.3 Serial Number opsional dan hanya diisi jika diketahui dari sumber/fisik.
- FR-03.4 Aset memiliki lokasi, kondisi, dan status operasional.
- FR-03.5 Aset dapat diarsipkan, bukan dihapus permanen, jika sudah memiliki histori.
- FR-03.6 Sistem mencegah satu aset dialokasikan ke lebih dari satu transaksi aktif pada waktu yang sama.

### FR-04 Stock Management
- FR-04.1 Toolman mencatat saldo awal stok.
- FR-04.2 Toolman mencatat barang masuk, keluar, penyesuaian, dan pengembalian.
- FR-04.3 Semua perubahan stok menghasilkan stock movement.
- FR-04.4 Sistem menolak transaksi yang membuat stok negatif.
- FR-04.5 Setiap movement menyimpan kuantitas, satuan, alasan, pengguna, waktu, dan referensi transaksi bila ada.

### FR-05 CSV Import/Export
- FR-05.1 CSV import menyediakan preview sebelum commit.
- FR-05.2 Sistem memvalidasi header, tipe data, field wajib, referensi master, dan duplikasi.
- FR-05.3 Sistem menampilkan nomor baris, nilai sumber, dan alasan kegagalan.
- FR-05.4 Pengguna dapat mengunduh laporan baris gagal.
- FR-05.5 Import tidak boleh diam-diam mengubah atau mengarang data sumber.
- FR-05.6 Import harus memiliki strategi idempotensi berdasarkan kunci unik yang disepakati.
- FR-05.7 Commit import dilakukan dalam database transaction per batch atau mekanisme yang menjamin hasil konsisten.

### FR-06 Borrowing Request
- FR-06.1 Siswa dapat membuat pengajuan berisi beberapa item.
- FR-06.2 Setiap pengajuan mencatat tujuan penggunaan, waktu pengajuan, dan tenggat yang diminta.
- FR-06.3 Satu transaksi dapat berisi aset individual dan item kuantitas.
- FR-06.4 Sistem memeriksa ketersediaan dan restriction saat pengajuan.
- FR-06.5 Siswa dapat melihat status dan detail pengajuan miliknya.
- FR-06.6 Siswa dapat meminta perpanjangan sebelum tenggat; persetujuan perpanjangan dilakukan Toolman.
- FR-06.7 Beberapa transaksi aktif per siswa diperbolehkan, sepanjang tidak melanggar restriction dan ketersediaan.
- FR-06.8 Siswa memilih kelompok barang dan jumlahnya. Unit fisiknya dipilih Toolman saat menyetujui.

### FR-07 Approval
- FR-07.1 Toolman dapat menyetujui atau menolak pengajuan.
- FR-07.2 Penolakan wajib memiliki alasan.
- FR-07.3 Persetujuan mencatat aktor, waktu, dan tenggat yang disetujui.
- FR-07.4 Persetujuan tidak berarti barang sudah diserahkan.
- FR-07.5 Ketersediaan harus diperiksa ulang saat approval dan checkout untuk mencegah race condition.
- FR-07.6 Toolman dapat menyetujui sebagian unit yang diminta. Siswa melihat jumlah yang diminta dan yang disetujui.

### FR-08 Checkout / Handover
- FR-08.1 Toolman mencatat barang yang benar-benar diserahkan.
- FR-08.2 Sistem mencatat waktu checkout, petugas, kuantitas, dan kondisi awal.
- FR-08.3 Kelengkapan tiap unit diisi dari Katalog (`catalog_items.kelengkapan`), dapat dikurangi, dan dapat ditambah untuk transaksi itu. Template paket belum dibuat.
- FR-08.4 Aset individual berubah menjadi status dipinjam setelah checkout berhasil.
- FR-08.5 Stok kuantitas berkurang sesuai jumlah yang benar-benar dikeluarkan.

### FR-09 Return & Inspection
- FR-09.1 Toolman mencatat waktu barang diterima kembali.
- FR-09.2 Sistem membedakan waktu penerimaan fisik dan waktu pemeriksaan selesai.
- FR-09.3 Kuantitas dan kelengkapan dicek saat barang diterima kembali, kondisi dicek saat pemeriksaan. Kondisi yang sudah terlihat saat diterima dapat dicatat dan tampil saat pemeriksaan.
- FR-09.4 Kelengkapan yang belum kembali dicatat sebagai `pending_verification`, bukan otomatis hilang. Unitnya belum bisa diperiksa sampai Toolman menerima susulannya atau menutupnya dengan alasan.
- FR-09.4a Kelengkapan yang rusak dapat dilaporkan ke Kaprog dalam satu langkah, beserta dugaan penyebab (wajib) dan keterangan siswa (opsional). Keduanya hanya terlihat oleh petugas.
- FR-09.4b Saat unitnya dicatat layak lagi, sistem menanyakan apakah kelengkapan yang rusak sudah ada penggantinya, dan memakainya sebagai jumlah awal penyerahan berikutnya.
- FR-09.4c Laporan kerusakan dapat disertai paling banyak 3 foto (opsional), dari jendela Kelengkapan maupun Periksa. Fotonya hanya terlihat oleh petugas dan tidak bisa diganti atau dihapus lewat layar setelah laporan terkirim.
- FR-09.5 Item yang membutuhkan pemeriksaan tetap berstatus belum siap sampai pemeriksaan selesai.
- FR-09.6 Bahan habis pakai tidak diwajibkan kembali.
- FR-09.7 Barang kuantitas yang reusable mencatat jumlah keluar dan jumlah kembali.
- FR-09.8 Hasil pemeriksaan, petugas, waktu, dan catatan harus tersimpan.
- FR-09.9 Beberapa unit layak dari satu transaksi dapat diperiksa sekaligus. Hasilnya tetap tersimpan per unit.

### FR-10 Overdue & Restriction
- FR-10.1 Sistem mendeteksi transaksi yang melewati `approved_due_at` dan masih memiliki kewajiban pengembalian yang belum selesai.
- FR-10.2 Restriction aktif **segera ketika waktu melewati tenggat** (tanpa grace period).
- FR-10.3 Restriction mencegah siswa mengirim pengajuan baru. Guru dan Kaprog tidak terkena restriction (BR-060a).
- FR-10.4 Sistem menampilkan transaksi pemicu dan alasan restriction kepada siswa dan Toolman.
- FR-10.5 Hanya Toolman yang dapat melepas restriction.
- FR-10.6 Pelepasan wajib memiliki alasan dan dicatat dalam audit log.
- FR-10.7 Pemeriksaan internal Toolman yang tertunda setelah barang diterima tepat waktu tidak boleh dianggap keterlambatan siswa.
- FR-10.8 Beberapa transaksi aktif per siswa diperbolehkan; satu transaksi terlambat cukup untuk memicu restriction.
- FR-10.9 Sistem tidak menghitung denda atau menerapkan sanksi lain yang belum ditetapkan sekolah.

### FR-11 Reports & Audit
- FR-11.1 Laporan aset per kategori, lokasi, kondisi, dan status.
- FR-11.2 Laporan stok dan pergerakan stok.
- FR-11.3 Laporan peminjaman aktif, selesai, ditolak, dan terlambat.
- FR-11.4 Laporan pengembalian yang menunggu pemeriksaan/tindak lanjut.
- FR-11.5 Audit log untuk perubahan data penting dan aksi sensitif.
- FR-11.6 Export CSV untuk laporan yang relevan.

## 7. Business workflows

### Alur peminjaman
1. Siswa login.
2. Sistem memeriksa restriction aktif.
3. Siswa memilih item dan jumlah.
4. Sistem memvalidasi ketersediaan awal.
5. Siswa mengirim pengajuan.
6. Toolman memeriksa dan menyetujui/menolak.
7. Jika disetujui, Toolman melakukan checkout dan checklist.
8. Item individual ditandai dipinjam; stok kuantitas dikurangi saat barang benar-benar dikeluarkan.

### Alur pengembalian
1. Siswa menyerahkan barang.
2. Toolman mencatat penerimaan fisik dan waktunya.
3. Status menjadi menunggu pemeriksaan.
4. Toolman memeriksa unit, jumlah, komponen, dan kondisi.
5. Item yang lengkap dan layak dikembalikan ke status tersedia.
6. Item bermasalah masuk tindak lanjut/maintenance.
7. Transaksi ditutup setelah semua kewajiban item selesai atau memiliki resolusi yang disetujui Toolman.

### Alur restriction
1. Scheduler/command memeriksa transaksi yang melewati tenggat.
2. Jika masih ada kewajiban yang belum dipenuhi, restriction diaktifkan segera.
3. Siswa tidak dapat membuat pengajuan baru.
4. Toolman memeriksa transaksi pemicu dan menyelesaikan kewajiban.
5. Toolman melepas restriction dengan alasan.
6. Sistem menyimpan histori restriction.

## 8. Non-functional requirements
- Password disimpan dengan hashing yang aman.
- Otorisasi dilakukan di server, bukan hanya menyembunyikan menu.
- Semua form divalidasi di server.
- Operasi stok dan checkout menggunakan database transaction dan locking yang sesuai.
- Aset individual tidak dapat dipinjam ganda secara bersamaan.
- Waktu disimpan konsisten dan ditampilkan sesuai zona waktu `Asia/Jakarta`.
- Daftar data menggunakan pagination dan pencarian.
- Data penting memiliki audit trail.
- Backup database dan file dilakukan berkala dan prosedur restore diuji.
- Tidak ada secret/API key di repository.
- Aplikasi responsif untuk desktop dan ponsel.

## 9. Asumsi dan hal yang belum ditetapkan
- Format final Inventory Number perlu disahkan sebelum import produksi.
- Daftar kategori, lokasi, manufacturer, dan kondisi harus divalidasi terhadap sumber inventaris sekolah.
- Batas kuantitas (ditetapkan 25 Desember 2026): paling banyak 5 unit per kelompok barang per siswa di semua transaksi yang berjalan, bisa diubah per jenis atau lewat `PIKAT_MAKS_UNIT_PER_JENIS`, dan paling banyak 20 unit per pengajuan. Batas bahan habis pakai diatur per bahan. Rincian: BR-039 sampai BR-039b.
- Kebijakan apakah siswa boleh mengajukan perpanjangan lebih dari sekali belum ditetapkan.
- Kaprog membaca laporan, menindaklanjuti kerusakan, dan meminjam (direvisi 26 Desember 2026); perubahan kewenangan lain memerlukan revisi dokumen.
- Satuan stok harus konsisten per katalog barang.
- Penahanan pinjaman baru selama kelengkapan belum selesai (BR-068) sudah disetujui pemilik, menunggu pengesahan sekolah. Bisa dimatikan lewat `PIKAT_TAHAN_KELENGKAPAN=false`.
- Isi kelengkapan PC Rakitan belum disurvei, jadi dibiarkan "belum diisi".
- Kebijakan penyelesaian kasus barang hilang/rusak perlu keputusan sekolah; aplikasi hanya menyediakan pencatatan dan status tindak lanjut.

## 10. Acceptance criteria MVP
- Semua role hanya dapat mengakses fitur yang diizinkan.
- Inventory Number tidak dapat duplikat.
- Import CSV menampilkan preview dan laporan kegagalan yang dapat ditelusuri.
- Stok tidak pernah negatif.
- Satu aset individual tidak dapat memiliki dua checkout aktif.
- Siswa dapat memiliki beberapa transaksi aktif.
- Restriction aktif tepat setelah melewati tenggat jika kewajiban pengembalian belum selesai.
- Siswa yang memiliki restriction aktif tidak dapat membuat pengajuan baru.
- Hanya Toolman yang dapat melepas restriction, dengan alasan.
- Barang diterima tidak otomatis dianggap selesai diperiksa.
- Keterlambatan pemeriksaan internal tidak memicu restriction siswa jika pengembalian dilakukan tepat waktu.
- Audit log tersedia untuk aksi sensitif.
