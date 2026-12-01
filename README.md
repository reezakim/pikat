# PIKAT

**Peminjaman Inventaris dan Kelola Aset TKJ**: aplikasi web untuk mengelola inventaris laboratorium TKJ SMKN 1 Katapang, dari pencatatan aset sampai peminjaman, serah-terima, pengembalian, pemeriksaan, dan tindak lanjut kerusakan.

Alur utamanya:

`Siswa mengajukan -> Toolman menyetujui dan memilih unit -> serah-terima -> penerimaan kembali -> pemeriksaan -> aset tersedia lagi`

## Fitur per peran

Akun dibuat oleh petugas. Tidak ada pendaftaran mandiri.

| Peran | Masuk lewat | Yang bisa dilakukan |
|---|---|---|
| **Siswa** | `/siswa` | Melihat katalog dan ketersediaan, mengajukan pinjaman beberapa barang sekaligus, meminta barang habis pakai, meminta tambah tenggat, melihat pinjamannya sendiri, menerima pesan tentang kerusakan, mengubah nama, NIS, dan foto profilnya |
| **Toolman** | `/admin` | Menyetujui atau menolak pengajuan, memilih unit, serah-terima, menerima kembali, memeriksa, memutuskan tambah tenggat, mencabut sanksi, meneruskan laporan kerusakan, mengelola aset, katalog, stok, dan akun siswa |
| **Kaprog** | `/admin` | Melihat ringkasan, grafik, daftar aset, stok, dan profil siswa (hanya baca), serta menindaklanjuti kerusakan dan mengirim pesan ke siswa |
| **Admin** | `/admin` | Semua wewenang Toolman, mengelola akun semua peran, ringkasan dan grafik, serta menindaklanjuti kerusakan |

Aturan yang dijaga di server, bukan hanya di tampilan:

- Satu unit tidak bisa dialokasikan ke dua transaksi aktif, dan satu siswa memegang paling banyak satu unit per barang.
- Stok barang habis pakai tidak pernah negatif, dan setiap perubahannya tercatat sebagai pergerakan yang tidak bisa diubah.
- Aset yang diterima kembali belum tersedia sebelum pemeriksaan selesai.
- Pengembalian terlambat menimbulkan sanksi. Pemeriksaan yang terlambat setelah barang kembali tepat waktu bukan keterlambatan siswa.
- Serah-terima, pengembalian, sanksi, dan perubahan akun tercatat di log audit.

Belum tersedia: barang pinjaman berbasis jumlah, paket, ekspor laporan, notifikasi, dan QR.

## Stack

PHP 8.4, Laravel 13, Filament 5 (Livewire), PostgreSQL 17, dan Docker Compose. Tes memakai Pest.

## Menjalankan di komputer lokal

Butuh Docker dengan plugin Compose. Perintah di bawah untuk Linux, macOS, atau Git Bash.

1. Siapkan konfigurasi:

   ```bash
   cp .env.example .env
   ```

   Isi `DB_PASSWORD` dengan kata sandi acak yang panjang, tanpa `$`, `#`, atau spasi (misalnya dari `openssl rand -hex 24`).
2. Bangun image dan buat kunci aplikasi. Salin hasil perintah kedua ke `APP_KEY=` di `.env`:

   ```bash
   docker compose build
   docker compose run --rm --no-deps --entrypoint php app artisan key:generate --show
   ```
3. Nyalakan. Migrasi berjalan otomatis:

   ```bash
   docker compose up -d --wait
   ```
4. Isi data contoh:

   ```bash
   docker compose exec app php artisan db:seed
   ```

   Akun `siswa`, `toolman`, `kaprog`, dan `admin` dibuat dengan kata sandi acak yang dicetak **sekali**. Untuk menentukannya sendiri, isi `PIKAT_PASSWORD_*` di `.env` sebelum langkah ini (minimal 12 karakter).
5. Buka http://localhost:8080. Pemeriksaan kesehatan ada di `/up`.

Setelah kode berubah: `docker compose up -d --build`. Untuk mengulang data contoh: `docker compose exec app php artisan pikat:demo-reset`, yang **menghapus semua transaksi** dan memuat contoh stok serta permintaan bertanda DATA DEMO.

Di Linux, `.env` harus bisa dibaca grup `www-data` di container: `sudo chgrp 33 .env && chmod 640 .env`.

## Production

[docker-compose.prod.yml](docker-compose.prod.yml) berdiri sendiri: image tanpa paket dev dan data contoh, database tanpa port terbuka, rotasi log, dan volume terpisah lewat nama proyek `pikat-prod`.

1. Di direktori khusus production, ambil kode dari tag rilis, lalu siapkan konfigurasi:

   ```bash
   cp .env.production.example .env
   sed -i "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" .env
   sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env
   sudo chgrp 33 .env && chmod 640 .env
   ```
2. Isi `APP_URL` dengan alamat https yang sebenarnya.
3. Pastikan `docker compose config | head -n 1` menampilkan `name: pikat-prod`, lalu nyalakan:

   ```bash
   docker compose up -d --build --wait
   ```
4. Buat admin pertama secara interaktif. Kata sandi tidak ditampilkan:

   ```bash
   docker compose exec -u www-data app php artisan pikat:setup
   ```

`db:seed` dan `pikat:demo-reset` ditolak di production. Untuk mengosongkan sistem dan menyisakan akun Admin, lihat [Reset ke lingkungan segar](docs/RUNBOOK.md#reset-ke-lingkungan-segar).

Tanpa `COMPOSE_PROJECT_NAME` dan `COMPOSE_FILE` di `.env`, tulis lengkap: `docker compose -p pikat-prod -f docker-compose.prod.yml ...`. Skrip cadangan membaca keduanya dari environment atau `.env`. Untuk proyek kedua di server yang sama, pakai direktori dan `.env` lain, lalu ganti `COMPOSE_PROJECT_NAME`, `APP_PORT`, `PIKAT_SUBNET`, dan `TRUSTED_PROXIES`.

**Cloudflare Tunnel.** Arahkan `cloudflared` di server yang sama ke `http://127.0.0.1:8081` (`APP_PORT`) dan jangan membuka port itu ke jaringan. Susunan ini belum diuji dengan tunnel sungguhan. Setelah tersambung, pastikan halaman login tidak memuat alamat `http://`.

### Jaringan lokal tanpa HTTPS

Bawaan production adalah HTTPS. Untuk membuka lewat `http://IP_SERVER:8081` di jaringan sekolah, ubah hanya `.env`: `APP_URL=http://IP_SERVER:8081`, `SESSION_SECURE_COOKIE=false`, `APP_PORT=IP_SERVER:8081`, `TRUSTED_PROXIES=` (kosong), dan `COMPOSE_FILE=docker-compose.prod.yml`.

**Risiko:** kata sandi dan cookie sesi tidak terenkripsi, jadi siapa pun yang menyadap jaringan bersama bisa membacanya dan masuk sebagai pengguna itu. Jangan membuka port ini ke internet. Beralih ke HTTPS bila PIKAT dibuka dari luar sekolah, jaringannya dipakai bersama tamu, atau domain sudah tersedia. Langkah lengkap: [docs/JARINGAN-LOKAL.md](docs/JARINGAN-LOKAL.md).

### Impor akun siswa

Periksa dulu tanpa menulis apa pun, lalu impor. Kata sandi awal hanya dicetak sekali, ke `kredensial.csv`:

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-siswa - --dry-run < siswa.csv
docker compose exec -T -u www-data app php artisan pikat:impor-siswa - < siswa.csv > kredensial.csv
```

Siswa wajib mengganti kata sandi saat pertama masuk. Hapus kedua berkas setelah selesai. Panduan: [docs/IMPOR-SISWA.md](docs/IMPOR-SISWA.md).

### Impor aset

Kolomnya sama dengan `docs/seed/demo_assets.csv`, ditambah `perlu_verifikasi` (ya/tidak) dan `unit_ke`. `serial_number` harus kosong. `inventory_number` kosong dibuatkan nomor `PIKAT-<KODE>-<urut>`. Atur kodenya di menu Kategori sebelum impor bila tidak ingin ditentukan otomatis.

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-aset - --dry-run < aset.csv
docker compose exec -T -u www-data app php artisan pikat:impor-aset - --buat-kategori < aset.csv
```

Dry-run menampilkan nomor, kode, dan daftar kategori, lokasi, dan merek yang akan dibuat. Tanpa `--buat-kategori`, impor ditolak bila ada yang belum ada. Satu galat membatalkan semuanya, dan tiap `source_reference` + `unit_ke` hanya dibuat sekali. Bila sudah ada transaksi, cadangkan dulu lalu tambahkan `--yakin`. Unit yang perlu verifikasi tidak bisa dipinjam sampai Toolman menekan Verifikasi.

### Impor stok barang habis pakai

Kolom: `nama, merek, spesifikasi, banyak, satuan, keterangan_kemasan, tahun, kategori, lokasi, source_reference`. Semua judul wajib ada. Merek, spesifikasi, keterangan kemasan, tahun, dan lokasi boleh kosong. Kategori, merek, dan lokasi harus sudah ada di menu Data, dengan lokasi ditulis lengkap (`Induk > Anak`).

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-stok - --dry-run < stok.csv
docker compose exec -T -u www-data app php artisan pikat:impor-stok - < stok.csv
```

Satu galat membatalkan semuanya. Tiap `source_reference` hanya dikenakan sekali, jadi aman diulang. Di luar produksi, tambahkan `--izinkan-non-produksi`.

### Cadangan dan pemulihan

| | Linux | Windows |
|---|---|---|
| Cadangan | `sh scripts/backup.sh` | `.\scripts\backup.ps1` |
| Pemulihan | `sh scripts/restore.sh BERKAS.dump BERKAS-storage.tar.gz` | `.\scripts\restore.ps1 BERKAS.dump -Storage BERKAS-storage.tar.gz` |

Cadangan memuat database dan berkas unggahan. `restore.sh` hanya memulihkan ke proyek kosong. `restore.ps1` memulihkan ke database baru `pikat_restore`. Panduan pindah server: [docs/RESTORE-LINUX.md](docs/RESTORE-LINUX.md).

## Tes

```bash
docker compose exec app php artisan test
```

Tes butuh PostgreSQL dan build lokal (bukan image production). Tes selalu memakai database `pikat_test` dan menolak berjalan di database lain.

## Struktur folder

| Folder | Isi |
|---|---|
| `app/Services` | Aturan bisnis: peminjaman, permintaan, stok, sanksi, tambah tenggat, tindak lanjut |
| `app/Policies` | Otorisasi per peran |
| `app/Filament/Admin`, `app/Filament/Student` | Layar petugas dan layar siswa |
| `app/Models`, `app/Enums` | Data dan status |
| `app/Console/Commands` | `pikat:setup`, `pikat:impor-siswa`, `pikat:impor-stok`, dan `pikat:demo-reset` |
| `database` | Migrasi, factory, dan seeder data contoh |
| `docker`, `scripts` | Konfigurasi container, cadangan, dan pemulihan |
| `tests/Feature` | Tes Pest |
| `docs` | [Kebutuhan](docs/SRS.md), [ERD](docs/ERD.md), [aturan bisnis](docs/BUSINESS-RULES.md), [log keputusan](docs/DECISIONS.md) |

## Catatan keamanan

- Jangan commit `.env`, CSV siswa, kredensial, cadangan (`backups/`), atau berkas unggahan (`storage/app`). Cadangan memuat hash kata sandi dan foto siswa.
- Pakai `APP_KEY` dan `DB_PASSWORD` baru untuk setiap instalasi.
- Foto profil disimpan di disk privat dan hanya dibuka lewat rute berotorisasi. Foto barang bersifat publik, jadi jangan mengunggah foto yang memuat orang.
- Katalog menampilkan nama, kelas, dan tenggat peminjam ke siswa lain. Matikan dengan `PIKAT_SHOW_BORROWER=false`.
- Port yang dibuka Docker melewati aturan ufw.
- Laporkan celah keamanan secara privat ke `[ISI KONTAK KEAMANAN]`, bukan lewat issue publik.

## Lisensi

`[ISI LISENSI: belum ditentukan pemilik proyek]`

Font Plus Jakarta Sans memakai lisensi OFL ([public/fonts/OFL-LICENSE.txt](public/fonts/OFL-LICENSE.txt)). Logo sekolah dan jurusan adalah milik pemiliknya masing-masing.
