# PIKAT

**Peminjaman Inventaris dan Kelola Aset TKJ**: aplikasi web untuk mengelola inventaris laboratorium TKJ SMKN 1 Katapang, dari pencatatan aset sampai peminjaman, serah-terima, pengembalian, pemeriksaan, dan tindak lanjut kerusakan.

Alur utamanya:

`Siswa mengajukan -> Toolman menyetujui dan memilih unit -> serah-terima -> penerimaan kembali -> pemeriksaan -> aset tersedia lagi`

## Fitur per peran

Akun dibuat oleh petugas. Tidak ada pendaftaran mandiri.

| Peran | Masuk lewat | Yang bisa dilakukan |
|---|---|---|
| **Siswa** | `/siswa` | Melihat katalog dan ketersediaan, mengajukan pinjaman beberapa barang dan beberapa unit sekaligus, meminta barang habis pakai, meminta tambah tenggat, melihat pinjamannya sendiri, menerima pesan tentang kerusakan, mengubah nama, NIS, dan foto profilnya |
| **Toolman** | `/admin` | Menyetujui atau menolak pengajuan, memilih unit, serah-terima, menerima kembali, memeriksa, memutuskan tambah tenggat, mencabut sanksi, meneruskan laporan kerusakan, mengelola aset, katalog, stok, dan akun siswa |
| **Kaprog** | `/admin` | Melihat ringkasan, grafik, daftar aset, stok, dan profil siswa (hanya baca), serta menindaklanjuti kerusakan dan mengirim pesan ke siswa |
| **Admin** | `/admin` | Semua wewenang Toolman, mengelola akun semua peran, ringkasan dan grafik, serta menindaklanjuti kerusakan |

Aturan yang dijaga di server, bukan hanya di tampilan:

- Satu unit tidak bisa dialokasikan ke dua transaksi aktif.
- Siswa memilih kelompok barang dan jumlahnya, Toolman memilih unitnya dan boleh memberi sebagian. Satu siswa memegang paling banyak 5 unit per kelompok barang di semua transaksinya. Angkanya diatur lewat "Maksimal unit per siswa" di menu Katalog, atau `PIKAT_MAKS_UNIT_PER_JENIS` di `.env` untuk kelompok yang belum diisi.
- Stok barang habis pakai tidak pernah negatif, dan setiap perubahannya tercatat sebagai pergerakan yang tidak bisa diubah.
- Aset yang diterima kembali belum tersedia sebelum pemeriksaan selesai.
- Kelengkapan tiap unit (misal adaptor) dicatat saat diserahkan dan dicek saat kembali. Selama ada yang belum kembali atau rusak, unitnya belum bisa diperiksa dan siswanya belum bisa mengajukan lagi. Toolman menyelesaikannya lewat Kelengkapan. Penahanan siswa dimatikan dengan `PIKAT_TAHAN_KELENGKAPAN=false`.
- Pengembalian terlambat menimbulkan sanksi. Pemeriksaan yang terlambat setelah barang kembali tepat waktu bukan keterlambatan siswa.
- Serah-terima, pengembalian, sanksi, dan perubahan akun tercatat di log audit.

Belum tersedia: barang pinjaman berbasis jumlah, paket, ekspor laporan, notifikasi, dan QR.

## Stack

PHP 8.4, Laravel 13, Filament 5 (Livewire), PostgreSQL 17, Laravel Reverb (opsional, untuk real time), dan Docker Compose. Tes memakai Pest.

## Mode dan .env

`.env` dibuat lewat satu pintu, `bin/siapkan-env`, dari [.env.example](.env.example) (demo) atau [.env.production.example](.env.production.example) (production). Container memeriksa `.env` saat menyala (`pikat:periksa-env`) dan berhenti dengan pesan di `docker compose logs app` bila `APP_KEY`, `APP_URL`, `APP_DEBUG`, atau kunci real time salah.

| Mode | `COMPOSE_FILE` | `APP_ENV` | Cloudflare Tunnel | Akun pertama |
|---|---|---|---|---|
| Demo | `docker-compose.yml` | `demo` | tidak | `php artisan db:seed` |
| Demo lewat internet | `docker-compose.yml:docker-compose.tunnel.yml` | `demo` | opsional | `php artisan db:seed` |
| Production | `docker-compose.prod.yml:docker-compose.tunnel.yml` | `production` | wajib | `php artisan pikat:setup` atau pulihkan cadangan |
| Production jaringan lokal (pengecualian) | `docker-compose.prod.yml` | `production` | tidak | sama dengan production |

Setiap perubahan `.env` baru terpakai setelah `docker compose up -d --force-recreate app scheduler` (tambahkan `reverb` bila real time menyala). Ubah `.env` dengan penyunting biasa atau `bin/siapkan-env`, jangan dengan `sed -i`: `sed -i` membuat berkas baru, dan container yang sedang berjalan tetap membaca isi lama sampai dibuat ulang.

## Status tanpa refresh dan notifikasi

- Pinjaman saya, Katalog, antrean Meja Toolman, Ringkasan, dan Tindak lanjut memperbarui diri lewat polling Livewire setiap `PIKAT_POLL_DETIK` detik (bawaan 10). Polling ditahan selama ada jendela aksi terbuka atau kursor di kolom isian, dan hanya berjalan sesekali di tab latar.
- Lonceng di kanan atas memuat notifikasi setiap `PIKAT_POLL_LONCENG_DETIK` detik (bawaan 30). Isinya: pengajuan baru dan permintaan tambah waktu (Toolman), pengajuan disetujui atau ditolak, permintaan diserahkan, tambah waktu diputuskan, sanksi dijatuhkan atau dicabut, dan pesan masuk (siswa), serta kerusakan yang diteruskan (Kaprog).
- **Real time (opsional, bawaan mati).** Dengan `PIKAT_REALTIME=true`, container `reverb` mengirim sinyal kosong "ada yang baru" ke browser penerima, lalu lonceng, suara, antrean, Pinjaman saya, Katalog, dan Tindak lanjut disegarkan dalam waktu kurang dari 2 detik. Isinya tetap diambil lewat permintaan biasa yang memeriksa login. Polling di atas tidak berubah dan menjadi cadangan: bila `reverb` mati, tidak ada transaksi yang gagal, hanya kembali secepat polling. Nyalakan dengan `bin/siapkan-env realtime`, langkah lengkapnya di [RUNBOOK](docs/RUNBOOK.md#notifikasi-real-time).
- Suara notifikasi "Piiiikat": suara penting untuk pengajuan baru dan permintaan tambah waktu (Toolman) serta kerusakan yang diteruskan (Kaprog), suara lembut untuk yang lain. Berbunyi hanya saat notifikasi belum dibaca bertambah, satu kali per gelombang, di satu tab saja. Saklar **Suara notifikasi** dan tombol **Coba suara** ada di menu pengguna (pojok kanan atas). Bawaan: nyala untuk Toolman, Kaprog, dan Admin, mati untuk siswa. Browser baru mengizinkan suara setelah halaman disentuh atau diklik sekali.
- Mengganti suara: timpa `resources/sounds/pikat-penting.mp3` atau `pikat-lembut.mp3` (nama berkas tetap, sebaiknya di bawah 100 KB), lalu `docker compose up -d --build`. Vite dijalankan di dalam build Docker, jadi Node tidak perlu dipasang di server.
- Service `scheduler` (`php artisan schedule:work`) menjalankan `pikat:periksa-terlambat` setiap menit dan memberi tahu Toolman sekali per transaksi yang lewat waktu kembali. Service ini ikut naik dengan `docker compose up -d`; cek dengan `docker compose logs scheduler`.

## Menjalankan di komputer lokal (demo)

Butuh Docker dengan plugin Compose dan bash. Perintah di bawah untuk Linux, macOS, atau Git Bash.

1. Siapkan konfigurasi. Jawab `t` untuk pertanyaan Cloudflare:

   ```bash
   bin/siapkan-env demo
   ```

   Skrip membuat `APP_KEY` dan `DB_PASSWORD`, menulis `.env` dengan nama proyek `pikat-demo`, mengatur hak baca untuk container, lalu mencetak langkah berikutnya. Bila `.env` sudah ada, `APP_KEY` dan `DB_PASSWORD` lama dipakai ulang dan salinannya disimpan sebagai `.env.bak-TANGGAL`.
2. Nyalakan. Migrasi berjalan otomatis:

   ```bash
   docker compose up -d --build --wait
   ```
3. Isi data contoh:

   ```bash
   docker compose exec app php artisan db:seed
   ```

   Akun `siswa`, `toolman`, `kaprog`, dan `admin` dibuat dengan kata sandi acak yang dicetak **sekali**. Untuk menentukannya sendiri, isi `PIKAT_PASSWORD_*` di `.env` sebelum langkah ini (minimal 12 karakter).
4. Buka http://localhost:8080. Pemeriksaan kesehatan ada di `/up`.

Tanpa skrip: `cp .env.example .env`, isi `DB_PASSWORD` (`openssl rand -hex 24`) dan `APP_KEY` (`echo "base64:$(openssl rand -base64 32)"`), lalu di Linux `sudo chgrp 33 .env && chmod 640 .env` supaya grup `www-data` di container bisa membacanya.

Setelah kode berubah: `docker compose up -d --build`. Untuk mengulang data contoh: `docker compose exec app php artisan pikat:demo-reset`, yang menghapus transaksi demo lalu memuat ulang aset, stok, dan transaksi contoh bertanda DATA DEMO. Aset, stok, dan transaksi nyata tidak disentuh. Sumbernya `docs/seed/demo_aset_dari_kir.csv` dan `docs/seed/demo_stok_dari_kir.csv`. Siswa demo sedang kena sanksi setelahnya, jadi cabut dulu sanksinya sebelum memperagakan pengajuan baru.

**Pengenalan siswa.** Saat login pertama, siswa melihat sambutan dengan animasi alur peminjaman, lalu (setelah kata sandi awal diganti) tur petunjuk singkat di Katalog. Satu kali per akun, dicatat di `users.pengenalan_dilihat_at`; bisa diputar lagi lewat menu profil "Lihat pengenalan lagi". Toolman, Kaprog, Admin, dan akun ruang demo tidak mendapatkannya. Bawaan menyala; `PIKAT_PENGENALAN=false` mematikannya tanpa rute, menu, atau aset. Langkah tur ada di [app/Filament/Support/Pengenalan.php](app/Filament/Support/Pengenalan.php).

**Misi demo.** Di `APP_ENV=demo`, siswa, Toolman, dan Kaprog melihat tombol "Misi demo" di kanan bawah: daftar langkah per peran dari [config/pikat-demo.php](config/pikat-demo.php), dengan centang yang disimpan di browser, lalu tombol "Isi survei" yang membuka survei evaluasi di dalam PIKAT. Admin tidak melihat keduanya. Production tidak memuatnya karena `docker-compose.prod.yml` mengunci `APP_ENV=production`, kecuali `.env` berisi `PIKAT_FITUR_DEMO=true`: pakai hanya untuk server demo publik yang dipasang dengan paket production, bersama `PIKAT_SURVEI=true`. Respons survei dari server itu bersumber "demo".

**Ruang demo.** Dengan fitur demo menyala, halaman login menampilkan "Mulai demo": pengunjung mendapat akun Siswa, Toolman, dan Kaprog sendiri dalam satu ruang yang terpisah dari pengunjung lain, dan berpindah peran lewat menu pengguna. Aset dan stok dipakai bersama. Ruang yang tidak aktif lebih dari 2 jam dihapus `pikat:bersihkan-demo` setiap 15 menit. Tur satu cerita membawa pengunjung mengikuti satu pinjaman sebagai Siswa, Toolman, dan Kaprog sampai survei; statusnya disimpan per ruang. Batasnya diatur `PIKAT_DEMO_RUANG_PER_JAM` dan `PIKAT_DEMO_RUANG_AKTIF`.

**Demo lewat internet.** Jawab `y` di `bin/siapkan-env demo`, lalu isi domain dan token tunnel. Skrip mengganti bersama-sama `COMPOSE_FILE`, `APP_URL` (https), `APP_PORT=127.0.0.1:8082`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES=*`, dan `CLOUDFLARE_TUNNEL_TOKEN`. Daftar yang sama ada sebagai komentar di akhir `.env.example`.

## Production

[docker-compose.prod.yml](docker-compose.prod.yml) berdiri sendiri: image tanpa paket dev dan data contoh, database tanpa port terbuka, rotasi log, dan volume terpisah lewat nama proyek `pikat-prod`. Production dibuka lewat Cloudflare Tunnel.

1. Di dasbor Cloudflare, buat tunnel dan salin tokennya (diawali `eyJ`). Di tunnel itu, tambahkan **Public hostname**: domain sekolah -> `HTTP` -> `app:80`. Tujuannya `app:80`, bukan `127.0.0.1`, karena `cloudflared` berjalan sebagai container di jaringan compose yang sama dengan aplikasi.
2. Di direktori khusus production, ambil kode dari tag rilis, lalu siapkan konfigurasi. Skrip menanyakan domain dan token (token tidak ditampilkan), keduanya wajib:

   ```bash
   bin/siapkan-env production
   ```
3. Pastikan skrip mencetak `Nama proyek compose: pikat-prod`, lalu nyalakan:

   ```bash
   docker compose up -d --build --wait
   ```
4. Buat admin pertama secara interaktif. Kata sandi tidak ditampilkan:

   ```bash
   docker compose exec -u www-data app php artisan pikat:setup
   ```

   Untuk pindahan dari server lain, pulihkan cadangan sebagai ganti langkah ini ([docs/RESTORE-LINUX.md](docs/RESTORE-LINUX.md)).
5. Buka domainnya, lalu pastikan halaman login tidak memuat alamat `http://`.

`APP_URL` dan `CLOUDFLARE_TUNNEL_TOKEN` di template sengaja kosong: `docker compose` menolak naik tanpa token, dan container menolak jalan tanpa `APP_URL` https. `db:seed` dan `pikat:demo-reset` ditolak di production. Untuk mengosongkan sistem dan menyisakan akun Admin, lihat [Reset ke lingkungan segar](docs/RUNBOOK.md#reset-ke-lingkungan-segar).

Tanpa `COMPOSE_PROJECT_NAME` dan `COMPOSE_FILE` di `.env`, tulis lengkap: `docker compose -p pikat-prod -f docker-compose.prod.yml -f docker-compose.tunnel.yml ...`. Skrip cadangan membaca keduanya dari environment atau `.env`. Untuk proyek kedua di server yang sama, pakai direktori dan `.env` lain, lalu ganti `COMPOSE_PROJECT_NAME`, `APP_PORT`, `PIKAT_SUBNET`, dan `TRUSTED_PROXIES`.

### Jaringan lokal tanpa HTTPS

Satu-satunya pengecualian dari tunnel wajib. Bawaan production adalah HTTPS. Untuk membuka lewat `http://IP_SERVER:8081` di jaringan sekolah, ubah hanya `.env`: `APP_URL=http://IP_SERVER:8081`, `SESSION_SECURE_COOKIE=false`, `APP_PORT=IP_SERVER:8081`, `TRUSTED_PROXIES=` (kosong), dan `COMPOSE_FILE=docker-compose.prod.yml`.

**Risiko:** kata sandi dan cookie sesi tidak terenkripsi, jadi siapa pun yang menyadap jaringan bersama bisa membacanya dan masuk sebagai pengguna itu. Jangan membuka port ini ke internet. Beralih ke HTTPS bila PIKAT dibuka dari luar sekolah, jaringannya dipakai bersama tamu, atau domain sudah tersedia. Langkah lengkap: [docs/JARINGAN-LOKAL.md](docs/JARINGAN-LOKAL.md).

### Impor akun siswa

Periksa dulu tanpa menulis apa pun, lalu impor. Kata sandi awal hanya dicetak sekali, ke `kredensial.csv`:

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-siswa - --dry-run < siswa.csv
docker compose exec -T -u www-data app php artisan pikat:impor-siswa - < siswa.csv > kredensial.csv
```

Siswa wajib mengganti kata sandi saat pertama masuk. Hapus kedua berkas setelah selesai. Panduan: [docs/IMPOR-SISWA.md](docs/IMPOR-SISWA.md).

### Impor aset

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-aset - --dry-run < aset.csv
docker compose exec -T -u www-data app php artisan pikat:impor-aset - --buat-kategori --buat-tipe < aset.csv
```

Satu galat membatalkan semuanya, dan tiap `source_reference` + `unit_ke` hanya dibuat sekali. Kolom, contoh baris, dan cara memperbarui aset yang sudah diimpor: [docs/IMPOR-ASET.md](docs/IMPOR-ASET.md).

### Impor stok barang habis pakai

Kolom: `nama, merek, spesifikasi, banyak, satuan, keterangan_kemasan, tahun, kategori, lokasi, source_reference`. Semua judul wajib ada. Merek, spesifikasi, keterangan kemasan, tahun, dan lokasi boleh kosong. Kategori, merek, dan lokasi harus sudah ada di menu Data, dengan lokasi ditulis lengkap (`Induk > Anak`).

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-stok - --dry-run < stok.csv
docker compose exec -T -u www-data app php artisan pikat:impor-stok - < stok.csv
```

Satu galat membatalkan semuanya. Tiap `source_reference` hanya dikenakan sekali, jadi aman diulang. Di luar produksi, tambahkan `--izinkan-non-produksi`.

### Izin siswa

Jenis barang baru tertutup untuk siswa sampai dibuka lewat menu Katalog atau `pikat:izin-siswa`. Perintah itu membuka jenis yang ada di CSV, menutup semua jenis lain, serta mengisi kelompok dan batas unitnya. `maks_unit` yang kosong tidak mengubah batas yang sudah diatur.

```bash
docker compose exec -T -u www-data app php artisan pikat:izin-siswa - --dry-run < izin_siswa.csv
docker compose exec -T -u www-data app php artisan pikat:izin-siswa - < izin_siswa.csv
```

Kolom dan urutan langkah untuk server sekolah: [docs/IMPOR-ASET.md](docs/IMPOR-ASET.md) bagian 5 dan 6.

### Survei evaluasi

Menu **Survei** untuk siswa, Toolman, dan Kaprog (`/siswa/survei`, `/admin/survei`), hasilnya dibaca Admin di **Laporan > Masukan** (ringkasan, tabel, detail, ekspor CSV). Bawaan menyala hanya di `APP_ENV=demo`; `PIKAT_SURVEI=true` menyalakannya di tempat lain, `false` mematikannya. Saat mati tidak ada rute, menu, atau tombol survei. Pertanyaan ada di [app/Support/Survei/BankSurvei.php](app/Support/Survei/BankSurvei.php).

Respons Tally lama dimasukkan dari ekspor CSV Tally dengan sumber "tally". Baris yang Submission ID-nya sudah ada dilewati, jadi aman diulang.

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-survei-tally - --dry-run < tally.csv
docker compose exec -T -u www-data app php artisan pikat:impor-survei-tally - < tally.csv
```

Kolom dicocokkan dengan judul pertanyaan. Kolom yang tidak dikenali, termasuk pertanyaan yang sudah dihapus dari survei (pengalaman meminjam, butir SUS lain, NPS, pertanyaan terbuka lama), disimpan apa adanya dan tampil di detail sebagai "Kolom Tally lain". Survei tidak lagi menghitung skor SUS atau NPS; ringkasan menampilkan rata-rata tiap pernyataan.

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
| `app/Console/Commands` | `pikat:setup`, `pikat:periksa-env`, `pikat:impor-siswa`, `pikat:impor-stok`, `pikat:izin-siswa`, `pikat:impor-survei-tally`, `pikat:bersihkan-demo`, dan `pikat:demo-reset` |
| `database` | Migrasi, factory, dan seeder data contoh |
| `docker`, `scripts`, `bin` | Konfigurasi container, cadangan, pemulihan, dan `bin/siapkan-env` |
| `tests/Feature` | Tes Pest |
| `docs` | [Kebutuhan](docs/SRS.md), [ERD](docs/ERD.md), [aturan bisnis](docs/BUSINESS-RULES.md), [log keputusan](docs/DECISIONS.md) |

## Catatan keamanan

- Jangan commit `.env`, CSV siswa, kredensial, cadangan (`backups/`), atau berkas unggahan (`storage/app`). Cadangan memuat hash kata sandi dan foto siswa.
- Pakai `APP_KEY` dan `DB_PASSWORD` baru untuk setiap instalasi.
- Foto profil disimpan di disk privat dan hanya dibuka lewat rute berotorisasi. Foto barang bersifat publik, jadi jangan mengunggah foto yang memuat orang.
- Katalog menampilkan nama, kelas, dan waktu kembali peminjam ke siswa lain. Matikan dengan `PIKAT_SHOW_BORROWER=false`.
- Port yang dibuka Docker melewati aturan ufw.
- Laporkan celah keamanan secara privat ke `[ISI KONTAK KEAMANAN]`, bukan lewat issue publik.

## Lisensi

`[ISI LISENSI: belum ditentukan pemilik proyek]`

Font Plus Jakarta Sans memakai lisensi OFL ([public/fonts/OFL-LICENSE.txt](public/fonts/OFL-LICENSE.txt)). Logo sekolah dan jurusan adalah milik pemiliknya masing-masing.
