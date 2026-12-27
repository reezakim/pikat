# Catatan rilis PIKAT

## Belum dirilis

- **Tampilan bengkel.** Kepala halaman biru tua, daftar tanpa kotak, dan kabel T568B di halaman masuk layar lebar. Aturan pinjam, izin, dan alamat halaman tidak berubah. Alasannya di DESIGN.md bagian 11.
- **Meja Toolman mendahulukan orang yang menunggu.** Stok menipis dan Perlu verifikasi pindah ke samping, atau ke bawah di HP. Tombol penuh hanya untuk yang ditunggu orang atau terlambat.
- **Barang tanpa foto tampil sebagai siluet alatnya**, bukan kubus. Foto asli tetap didahulukan. Tipe yang belum punya siluet menampilkan namanya.
- **Kartu Katalog lebih ringkas.** Kategori, spesifikasi, batas, kelengkapan, dan peminjam pindah ke "Rincian".
- **Waktu kembali diatur dengan pilihan 1, 2, 3 jam, penggeser, dan tombol 15 menit.** Tombol "Sekarang" dihapus. Waktu yang sudah lewat tetap ditolak server.
- Menu "Data" dipecah menjadi "Barang" dan "Data acuan" yang terlipat. Di browser yang pernah membuka PIKAT, "Data acuan" tetap terbuka sampai dilipat sekali.
- Kepanjangan PIKAT menjadi "Pusat Inventaris dan Kontrol Aset TKJ". Tidak ada migrasi. Perlu build ulang.
- **Notifikasi HP, walau PIKAT dan browsernya ditutup.** Dinyalakan per perangkat lewat "Notifikasi di perangkat ini" di menu pengguna, untuk semua peran. Layar kunci tidak menampilkan nama orang, alasan, isi pesan, atau sanksi. Lonceng dan suara tidak berubah. Bawaannya mati dan butuh HTTPS. Nyalakan dengan `bin/siapkan-env push`, lihat RUNBOOK.
- **PIKAT bisa dipasang ke layar utama HP** dan terbuka tanpa bilah alamat. Ini berlaku walau notifikasi HP mati.
- Alamat `/` membawa pengguna yang sudah masuk ke halaman utamanya sendiri. Kaprog kembali mendarat di Ringkasan, bukan Katalog.
- Service baru `worker` (opsional) mengirim notifikasi HP, dan paket baru `minishlink/web-push`. Bila worker atau layanan push mati, pengajuan dan persetujuan tetap berjalan seperti biasa.
- Migrasi `2026_12_28_000001` menambah tabel `push_subscriptions`, dan `2026_12_28_000002` menambah tabel antrean `jobs` dan `failed_jobs`. Data lama tidak berubah. Perlu build ulang.
- **Guru bisa meminjam.** Peran baru Guru memakai halaman dan alur yang sama dengan siswa, di `/siswa`. Akunnya dibuat Toolman atau Admin di menu Pengguna, tanpa NIS dan kelas.
- **Kaprog juga bisa meminjam**, lewat "Pinjam barang" di menunya. "Kembali ke Ringkasan" membawanya kembali. Kaprog tidak melihat pengajuan orang lain, dan kerusakan dari pinjamannya sendiri ditangani Admin atau Kaprog lain.
- **Guru dan Kaprog meminjam hampir semua barang**, termasuk jenis yang tertutup untuk siswa, tanpa batas 5 unit per kelompok. Satu pengajuan tetap paling banyak 20 unit. Keduanya tidak ditahan dan tidak kena sanksi bila terlambat atau kelengkapannya kurang. Yang dilihat siswa tidak berubah.
- **Tanda "Khusus Guru dan Kaprog" per unit** di menu Aset. Siswa tidak melihat unitnya dan Toolman tidak bisa memberikannya ke pengajuan siswa.
- **Aksi massal "Jadikan bisa dipinjam" dan "Jadikan terpasang tetap"** di menu Aset. Unit yang tidak memenuhi syarat dilewati dan dihitung per sebab. Saringan baru "Kecuali kategori" dan "Kecuali tipe" membantu memilihnya. Urutan membukanya ada di PENGOPERASIAN.
- **Notifikasi "Waktu kembali sudah lewat"** dikirim ke peminjamnya, sekali per waktu kembali, bersamaan dengan kabar ke Toolman.
- Jendela Serahkan memperingatkan bila kelengkapan jenisnya belum diisi. Barangnya tetap bisa diserahkan.
- Halaman masuk siswa berjudul "Masuk untuk meminjam". Label "Siswa" di layar petugas menjadi "Peminjam" di tempat yang bisa berisi Guru atau Kaprog.
- Migrasi `2026_12_27_000001` menambah peran `teacher`, dan `2026_12_27_000002` menambah kolom `assets.khusus_guru` (bawaan tidak). Data lama tidak berubah. Migrasi turun berhenti bila sudah ada akun Guru atau unit bertanda. Perlu build ulang.
- **Rekap KIR dan KIA siap cetak** di menu Aset, tombol "Rekap KIR/KIA". Satu berkas Excel berisi sepasang lembar per ruangan dengan format sekolah, untuk semua ruangan atau satu ruangan. Bisa diunduh Toolman, Kaprog, dan Admin.
- **Penanda tangan rekap** diisi Toolman atau Admin lewat "Atur penanda tangan" di menu Aset. Selama kosong, rekap mencetak titik-titik.
- **Nama resmi, nama area, dan luas area** bisa diisi per lokasi di menu Lokasi, bagian "Data untuk rekap sekolah".
- Migrasi `2026_12_26_000004` menambah tiga kolom di `locations`, dan `2026_12_26_000005` menambah tabel `rekap_penanda_tangan`. Data lama tidak berubah. Migrasi turun berhenti bila isinya sudah ada. Perlu build ulang.
- **Paket yang punya celah keamanan diperbarui**, termasuk Laravel 13.49.0 dan PHP 8.4.29. `composer audit` turun dari 52 peringatan menjadi 0. Di demo lewat Cloudflare, alamat IP pengunjung tidak bisa dipalsukan lagi, jadi batas login dan audit log memakai IP yang benar. Perlu build ulang. Tidak ada migrasi.
- **Notifikasi dan antrean bisa berubah seketika.** Pengajuan baru langsung muncul di Meja Toolman beserta lonceng dan suaranya, dan persetujuan langsung tampil di Pinjaman saya, tanpa memuat ulang. Bawaannya mati. Nyalakan dengan `bin/siapkan-env realtime`, lihat RUNBOOK. Bila layanannya mati, halaman tetap diperbarui lewat polling seperti sebelumnya.
- Isian di jendela yang sedang terbuka tidak hilang saat ada kabar baru. Halaman disegarkan setelah jendelanya ditutup.
- Paket baru `laravel/reverb`, ekstensi PHP `pcntl`, dan container `reverb` (opsional). Tidak ada migrasi. Perlu build ulang.
- **Laporan kerusakan bisa disertai foto**, paling banyak 3, dari jendela Kelengkapan dan Periksa. Hanya petugas yang bisa membukanya, di menu Tindak lanjut. Lokasi di dalam foto dibuang, dan foto tidak bisa diganti setelah laporan terkirim.
- Migrasi `2026_12_26_000003` menambah tabel `follow_up_photos`. Data lama tidak berubah. Migrasi turun berhenti bila sudah ada foto.
- **Kelengkapan rusak bisa langsung dilaporkan ke Kaprog** dari jendela Kelengkapan, dengan dugaan penyebab dan keterangan siswa. Unitnya sekaligus tercatat rusak, jadi kerusakan tidak ditulis dua kali, dan siswa tidak tertahan lagi karena itu.
- **Saat aset dicatat layak lagi**, petugas menyatakan apakah kelengkapan yang rusak sudah ada penggantinya. Serahkan berikutnya mengikuti jawabannya.
- Migrasi `2026_12_26_000002` menambah kolom di `follow_ups` dan `borrowing_components`. Data lama tidak berubah. Migrasi turun berhenti bila sudah ada laporan kelengkapan rusak.
- **Pinjaman saya langsung menjawab "aku harus apa".** Tiap pinjaman punya satu kotak status, bilah kemajuan, dan satu lencana per unit. Rincian lain ada di "Lihat rincian". Pinjaman yang sudah berakhir menjadi satu baris yang bisa dibuka.
- **Kotak "Bawa ini ke Toolman"** di Pinjaman saya dan Katalog menyebut tiap kelengkapan yang belum kembali, barangnya, dan nomor unitnya. Penahanan karena terlambat dan sanksi memakai susunan yang sama.
- **Unit yang diserahkan tanpa adaptor** tampil dengan lencana "Tanpa adaptor", sebelumnya tidak disebut di daftar kelengkapan.
- Pesan penolakan dan notifikasi kelengkapan lebih pendek dan diawali perintahnya.
- **Kelengkapan alat ikut dipertanggungjawabkan.** Adaptor, kabel, dan lainnya diatur per jenis di menu Katalog atau lewat `izin_siswa.csv`, dicatat saat diserahkan, dan dicek satu per satu saat kembali.
- **Unit yang kelengkapannya kurang tidak dipinjamkan lagi** sampai Toolman menekan Kelengkapan: Terima susulan, atau Tutup tanpa kelengkapan dengan alasan. Unit lain di transaksi yang sama tetap bisa diperiksa.
- **Siswa yang kelengkapannya belum selesai belum bisa mengajukan lagi**, dan mendapat notifikasi. Dimatikan lewat `PIKAT_TAHAN_KELENGKAPAN=false`. Menunggu pengesahan sekolah.
- **Catatan kondisi saat barang diterima** tampil di jendela Periksa.
- **Jenis baru dibuka untuk siswa setelah kelengkapannya diisi** atau dinyatakan "Tanpa kelengkapan". Menu Katalog mendapat filter "Kelengkapan belum diisi".
- Migrasi `2026_12_26_000001` menambah tabel `borrowing_components` dan kolom `catalog_items.kelengkapan`. Pinjaman yang sudah berjalan selesai seperti biasa. Jalankan lagi `pikat:izin-siswa` sesudahnya supaya kelengkapannya terisi. Migrasi turun menghapus semua catatan kelengkapan.
- **Meja Toolman lebih pendek.** Antrean kosong menjadi satu baris "Kosong: ..." dan muncul lagi sendiri saat ada isinya. "Perlu verifikasi" pindah ke paling bawah, dan unit yang ditunggu siswa tampil lebih dulu.
- **Pencarian di Meja Toolman per kata**, jadi "Switch DGS-1100-08" dan "Budi switch" ditemukan.
- **Tabel Pengajuan, Katalog, Aset, Stok, dan Tindak Lanjut** tidak perlu digulir ke samping. Kolom yang mengulang kolom lain disembunyikan dan bisa ditampilkan lewat pemilih kolom.
- **Rincian Pengajuan** menjadi satu tabel ringkas per kelompok barang.
- **Jendela Tinjau per kelompok.** Tiap kelompok menjadi satu bagian lipat dengan hitungan "Dipilih 3 dari 5 yang diminta". Unit yang tidak bisa dipinjamkan dipisah dan dikelompokkan menurut alasannya. Tombol "Pilihkan 5 unit" mencentang unit pertama yang tersedia.
- **Tidak ada barang yang terlewat saat menyetujui.** Kelompok yang belum dipilih ditolak, kecuali "Tidak diberikan" dicentang.
- **Baris antrean Meja Toolman** seragam di semua antrean dan mengikuti lebar kotaknya, jadi tombolnya tidak terpotong.
- **Nama dan nomor ringkas** di Meja, Pengajuan, jendela aksi, notifikasi, dan Pinjaman saya: "Switch DGS-1100-08 D-Link", "PIKAT-PERA-063–065, 070". Menu Katalog dan Aset tetap memakai nama lengkap.
- **Menunggu pemeriksaan satu baris per transaksi**, dengan Periksa sekaligus sebagai tombol utama. Unit rusak diperiksa sendiri lewat Periksa. Angka di judul tetap jumlah unit.
- **Serahkan, Terima kembali, dan Periksa** menyebut tiap unit sekali, dan tombol utamanya selalu terlihat di bawah.
- **Pinjam lebih dari satu unit.** Siswa memilih kelompok barang dan jumlahnya di Katalog. Merek dan model tampil sebagai rincian, tidak dipilih.
- **Satu kartu per kelompok.** Kelompok diisi dari `izin_siswa.csv` atau di menu Katalog. Jalankan lagi `pikat:izin-siswa` setelah memasang versi ini supaya kelompoknya terisi.
- **Batas unit per siswa**, bawaan 5 per kelompok, dihitung dari semua pinjaman yang berjalan. Diatur di menu Katalog atau lewat `PIKAT_MAKS_UNIT_PER_JENIS`.
- **Persetujuan sebagian.** Toolman mencentang unit dari satu daftar per kelompok dan boleh memberi kurang dari yang diminta. Siswa melihat "diminta 5, disetujui 3".
- **Periksa sekaligus** untuk beberapa unit layak dari satu transaksi.
- Migrasi `2026_12_25_000001` menghapus aturan satu unit per barang di database. Migrasi turun berhenti bila ada siswa yang memegang dua unit sejenis.
- **Jenis barang baru tertutup untuk siswa** sampai dibuka. Berlaku untuk impor aset, impor stok, menu Katalog, dan menu Stok. Jenis yang sudah ada tidak berubah.
- **`pikat:izin-siswa`** membuka jenis yang ada di CSV dan menutup semua jenis lain. Menu Katalog mendapat kolom dan filter "Boleh siswa" serta aksi massal Buka dan Tutup untuk siswa.
- **`pikat:impor-aset --perbarui --status`** memindahkan unit antara Tersedia dan Terpasang tetap mengikuti CSV.
- **Gabungkan jenis bahan** di menu Stok, misal 2 rol x 305 menjadi 610 meter. Jenis lama diarsipkan dan riwayatnya tetap.
- **Tambah stok per kemasan**: jumlah kemasan kali isinya dihitung otomatis dan dicatat di catatan.
- Data demo kabel UTP memakai meter dan konektor RJ45 memakai pcs.
- Langkah untuk server sekolah: `docs/IMPOR-ASET.md` bagian 6.

## v2-prod-2

Semua perubahan sejak `v2-prod-1` (versi production pertama, 30 November 2026).

### Fitur baru

- **Pengenalan untuk siswa.** Saat login pertama, siswa melihat sambutan "Selamat datang di PIKAT" dengan animasi alur peminjaman. Bila kata sandi awal wajib diganti, sambutan tampil di halaman ganti kata sandi. Setelah kata sandi diganti, tur petunjuk enam langkah berjalan di Katalog: Katalog, tab Pinjam dan Minta, Keranjang, Pinjaman saya, lonceng notifikasi, dan menu profil. Muncul satu kali per akun, di komputer mana pun. Bisa diputar lagi lewat menu profil "Lihat pengenalan lagi". Toolman, Kaprog, dan Admin tidak melihatnya. Siswa yang sudah ada juga melihatnya satu kali di login berikutnya.
- **Menu profil siswa** berisi Profil saya dan Lihat pengenalan lagi.
- **Impor siswa massal** dari CSV, dengan pratinjau dan pemeriksaan per baris. Akun hasil impor wajib mengganti kata sandi saat login pertama.
- **Permintaan barang habis pakai.** Tab Minta di Katalog, stok per barang, batas per permintaan, peringatan stok menipis, dan impor stok.
- **Impor aset dari KIR** dan antrean verifikasi untuk Toolman. Pembaruan aset tidak pernah menurunkan tanda perlu verifikasi.
- **Tipe dan model aset**: Kategori, lalu Tipe, Pabrikan, dan Model. Filter, pencarian, dan pengelompokan per tipe di menu Aset, Katalog, dan katalog siswa.
- **Arsip akun.** Akun yang punya riwayat diarsipkan, bukan dihapus. Arsip, pulihkan, dan arsipkan satu kelas khusus Admin. Akun nonaktif lama otomatis menjadi akun arsip.
- **Hapus massal** untuk Admin (Pabrikan, Lokasi, Kategori, Tipe, Katalog, Aset, Stok, dan Pengguna) dengan pratinjau. Data yang masih dipakai atau punya riwayat ditahan beserta alasannya. Gabungkan pabrikan ganda.
- **Hapus akun yang salah dibuat**, selama akun itu belum punya riwayat.
- **Filter dan urutan Pengguna** berdasarkan kelas.
- **Status tanpa memuat ulang halaman** di Pinjaman saya, Katalog, Meja Toolman, Ringkasan, dan Tindak lanjut.
- **Lonceng notifikasi** di kedua panel: pengajuan disetujui, siap diambil, terlambat, tambah waktu, dan pesan Kaprog. Penjadwal memeriksa keterlambatan tiap menit.
- **Suara notifikasi**, dengan saklar dan tombol Coba suara di menu pengguna.
- **Login di pintu mana pun.** `/siswa/login` dan `/admin/login` menerima semua akun, lalu mengarahkan ke panel yang sesuai.
- **Survei evaluasi di dalam PIKAT** (Laporan > Masukan). Mati di production kecuali `PIKAT_SURVEI=true`.
- **Perintah pemeliharaan**: `pikat:reset-bersih` untuk mengembalikan ke lingkungan segar, `pikat:periksa-env` untuk memeriksa `.env` saat container dinyalakan, dan `bin/siapkan-env` untuk membuat `.env`.
- **Cloudflare Tunnel** sebagai berkas compose opsional (`docker-compose.tunnel.yml`).

### Perbaikan

- Istilah "tenggat" diganti "waktu kembali" di semua layar, notifikasi, dan pesan galat. Lewat waktunya disebut "Terlambat".
- Jaringan lokal tanpa HTTPS didukung lewat pengaturan `.env`.
- Template `.env` dirapikan, dan `.env` yang salah isi menghentikan container dengan pesan yang jelas di `docker logs`.
- Log container dirotasi supaya tidak menghabiskan disk. Versi image dipin.
- Tes waktu kembali dibekukan supaya tidak gagal saat menit berganti.

### Keamanan

- Login tanpa "Ingat saya". Sesi berakhir setelah 30 menit tanpa aktivitas dan saat browser ditutup.
- Unggahan sementara hanya foto JPG, PNG, dan WebP sampai 5 MB, paling banyak 10 kali per menit.
- Akun bawaan wajib mengganti kata sandi. Admin tidak bisa mengganti kata sandinya sendiri lewat menu Pengguna.
- Keranjang katalog tidak bisa diubah dari browser. Isinya diperiksa ulang di server, paling banyak 20 barang.
- Header keamanan di semua halaman. HSTS hanya di production lewat HTTPS. Versi Apache tidak ditampilkan.
- Hanya host dari `APP_URL` dan localhost yang dilayani. Host lain langsung ditolak (400).
- Alamat tujuan setelah login hanya dipakai bila berada di panel tujuan (tanpa open redirect).

### Untuk demo saja

Semua fitur di bawah ini mati di server sekolah selama `.env` berisi `PIKAT_FITUR_DEMO=false` dan `PIKAT_SURVEI=false`.

- Panel Misi demo untuk siswa, Toolman, dan Kaprog.
- Tur terpandu demo dengan animasi alur.
- Ruang demo sekali pakai ("Mulai demo" di halaman login) dan tur satu cerita lewat tiga peran.
- Data demo dari KIR dengan skenario transaksi.
- `PIKAT_FITUR_DEMO` untuk menyalakan fitur demo di server demo yang dipasang dengan paket production.

## Langkah memperbarui server sekolah

Lakukan di luar jam sekolah. Semua perintah dijalankan di folder PIKAT di server.

1. **Cadangkan dulu**, lalu pastikan berkasnya ada:

   ```bash
   sh scripts/backup.sh
   ls -la backups/ | tail -n 2
   ```

2. **Ambil versi baru:**

   ```bash
   git fetch --tags
   git checkout v2-prod-2
   ```

3. **Periksa `.env`.** Bandingkan dengan `.env.production.example`. Kunci yang baru sejak v2-prod-1:

   | Kunci | Nilai untuk sekolah | Keterangan |
   |---|---|---|
   | `PIKAT_FITUR_DEMO` | `false` | Wajib `false`. Mematikan misi, tur, dan ruang demo. |
   | `PIKAT_SURVEI` | `false` | Survei evaluasi mati. |
   | `PIKAT_PENGENALAN` | kosong | Pengenalan siswa menyala. Kosong atau tidak ada juga menyala; `false` mematikannya. |
   | `PIKAT_POLL_DETIK` | `10` | Boleh tidak ditulis (bawaan 10, paling cepat 5). |
   | `PIKAT_POLL_LONCENG_DETIK` | `30` | Boleh tidak ditulis (bawaan 30). |
   | `SESSION_LIFETIME` | `30` | Sebelumnya 120. |
   | `SESSION_EXPIRE_ON_CLOSE` | `true` | Sesi berakhir saat browser ditutup. |

   Pastikan juga `APP_URL` berisi alamat server sekolah yang benar, dengan `https://`. Versi ini menolak host selain `APP_URL`, dan container tidak mau menyala bila `APP_KEY`, `APP_URL`, atau `APP_DEBUG` salah isi. `COMPOSE_FILE` boleh dibiarkan seperti sekarang.

4. **Bangun dan nyalakan.** Migrasi berjalan otomatis saat container dinyalakan:

   ```bash
   docker compose up -d --build --wait
   ```

5. **Periksa setelah naik:**

   ```bash
   docker compose ps
   docker compose exec app php artisan about --only=environment
   docker compose exec app php artisan migrate:status | tail -n 15
   docker compose exec -T app php artisan tinker --execute='echo "survei: ", var_export(App\Support\Survei\GerbangSurvei::aktif(), true), "\nfitur demo: ", var_export(App\Filament\Support\MisiDemo::aktif(), true), "\npengenalan: ", var_export(App\Filament\Support\Pengenalan::aktif(), true), "\n";'
   ```

   Hasil yang benar: semua container `healthy` (termasuk `scheduler`, yang baru), environment `production`, 14 migrasi baru berstatus `Ran`, survei `false`, fitur demo `false`, pengenalan `true`.

6. **Uji dengan satu akun siswa uji**, bukan akun siswa asli: sambutan muncul, ganti kata sandi, tur berjalan, keluar, lalu masuk lagi tanpa pengenalan. Masuk sebagai Toolman: tidak ada pengenalan.

## Kembali ke versi sebelumnya

Versi ini menambah **14 migrasi**. Semuanya bisa diturunkan, dan sudah diuji naik lalu turun pada database berisi data v2-prod-1 tanpa kehilangan akun, aset, atau pinjaman lama.

1. Turunkan migrasi **saat container versi baru masih berjalan** (berkas migrasinya hanya ada di versi baru):

   ```bash
   docker compose exec app php artisan migrate:rollback --step=14 --force
   ```

2. Kembali ke versi lama dan bangun ulang:

   ```bash
   git checkout v2-prod-1
   docker compose up -d --build --wait
   ```

3. Container `scheduler` tidak dikenal versi lama. Hapus bila masih tertinggal:

   ```bash
   docker compose up -d --remove-orphans
   ```

**Kapan perlu memulihkan dari cadangan, bukan rollback:**

- Bila sudah ada data baru yang dicatat di versi ini dan perlu dipertahankan. Rollback menghapus tabel dan kolom baru beserta isinya: stok dan permintaan barang habis pakai, notifikasi, tipe dan model aset, tanda verifikasi aset, kelas siswa, dan alasan arsip. Akun arsip kembali menjadi akun nonaktif.
- Bila rollback gagal. Contoh: nama katalog yang lebih dari 255 karakter tidak muat di kolom versi lama.
- Bila ada yang tidak beres setelah rollback.

Pemulihan memakai `sh scripts/restore.sh` dengan cadangan dari langkah 1 pembaruan. `restore.sh` hanya memulihkan ke proyek yang masih kosong; ikuti [docs/RESTORE-LINUX.md](docs/RESTORE-LINUX.md).
