# Panduan pengoperasian

Untuk siapa pun yang memasang atau merawat PIKAT. Perkenalan aplikasinya ada di [README](../README.md), dan tindakan darurat atau perawatan rutin ada di [RUNBOOK](RUNBOOK.md).

- [Mode dan .env](#mode-dan-env)
- [Menjalankan di komputer lokal (demo)](#menjalankan-di-komputer-lokal-demo)
- [Production](#production)
- [Status tanpa refresh dan notifikasi](#status-tanpa-refresh-dan-notifikasi)

## Mode dan .env

`.env` dibuat lewat satu pintu, `bin/siapkan-env`, dari [.env.example](../.env.example) (demo) atau [.env.production.example](../.env.production.example) (production). Container memeriksa `.env` saat menyala (`pikat:periksa-env`) dan berhenti dengan pesan di `docker compose logs app` bila `APP_KEY`, `APP_URL`, `APP_DEBUG`, atau kunci real time salah.

| Mode | `COMPOSE_FILE` | `APP_ENV` | Cloudflare Tunnel | Akun pertama |
|---|---|---|---|---|
| Demo | `docker-compose.yml` | `demo` | tidak | `php artisan db:seed` |
| Demo lewat internet | `docker-compose.yml:docker-compose.tunnel.yml` | `demo` | opsional | `php artisan db:seed` |
| Production | `docker-compose.prod.yml:docker-compose.tunnel.yml` | `production` | wajib | `php artisan pikat:setup` atau pulihkan cadangan |
| Production jaringan lokal (pengecualian) | `docker-compose.prod.yml` | `production` | tidak | sama dengan production |

Setiap perubahan `.env` baru terpakai setelah `docker compose up -d --force-recreate app scheduler` (tambahkan `reverb` bila real time menyala, dan `worker` bila notifikasi HP menyala). Ubah `.env` dengan penyunting biasa atau `bin/siapkan-env`, jangan dengan `sed -i`: `sed -i` membuat berkas baru, dan container yang sedang berjalan tetap membaca isi lama sampai dibuat ulang.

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

   Akun `siswa`, `guru`, `toolman`, `kaprog`, dan `admin` dibuat dengan kata sandi acak yang dicetak **sekali**. Untuk menentukannya sendiri, isi `PIKAT_PASSWORD_*` di `.env` sebelum langkah ini (minimal 12 karakter).
4. Buka http://localhost:8080. Pemeriksaan kesehatan ada di `/up`.

Tanpa skrip: `cp .env.example .env`, isi `DB_PASSWORD` (`openssl rand -hex 24`) dan `APP_KEY` (`echo "base64:$(openssl rand -base64 32)"`), lalu di Linux `sudo chgrp 33 .env && chmod 640 .env` supaya grup `www-data` di container bisa membacanya.

Setelah kode berubah: `docker compose up -d --build`. Untuk mengulang data contoh: `docker compose exec app php artisan pikat:demo-reset`, yang menghapus transaksi demo lalu memuat ulang aset, stok, dan transaksi contoh bertanda DATA DEMO. Aset, stok, dan transaksi nyata tidak disentuh. Sumbernya `docs/seed/demo_aset_dari_kir.csv` dan `docs/seed/demo_stok_dari_kir.csv`. Siswa demo sedang kena sanksi setelahnya, jadi cabut dulu sanksinya sebelum memperagakan pengajuan baru.

**Pengenalan siswa.** Saat login pertama, siswa melihat sambutan dengan animasi alur peminjaman, lalu (setelah kata sandi awal diganti) tur petunjuk singkat di Katalog. Satu kali per akun, dicatat di `users.pengenalan_dilihat_at`; bisa diputar lagi lewat menu profil "Lihat pengenalan lagi". Toolman, Kaprog, Admin, dan akun ruang demo tidak mendapatkannya. Bawaan menyala; `PIKAT_PENGENALAN=false` mematikannya tanpa rute, menu, atau aset. Langkah tur ada di [app/Filament/Support/Pengenalan.php](../app/Filament/Support/Pengenalan.php).

**Misi demo.** Di `APP_ENV=demo`, siswa, Toolman, dan Kaprog melihat tombol "Misi demo" di kanan bawah: daftar langkah per peran dari [config/pikat-demo.php](../config/pikat-demo.php), dengan centang yang disimpan di browser, lalu tombol "Isi survei" yang membuka survei evaluasi di dalam PIKAT. Admin tidak melihat keduanya. Production tidak memuatnya karena `docker-compose.prod.yml` mengunci `APP_ENV=production`, kecuali `.env` berisi `PIKAT_FITUR_DEMO=true`: pakai hanya untuk server demo publik yang dipasang dengan paket production, bersama `PIKAT_SURVEI=true`. Respons survei dari server itu bersumber "demo".

**Ruang demo.** Dengan fitur demo menyala, halaman login menampilkan "Mulai demo": pengunjung mendapat akun Siswa, Toolman, dan Kaprog sendiri dalam satu ruang yang terpisah dari pengunjung lain, dan berpindah peran lewat menu pengguna. Aset dan stok dipakai bersama. Ruang yang tidak aktif lebih dari 2 jam dihapus `pikat:bersihkan-demo` setiap 15 menit. Tur satu cerita membawa pengunjung mengikuti satu pinjaman sebagai Siswa, Toolman, dan Kaprog sampai survei; statusnya disimpan per ruang. Batasnya diatur `PIKAT_DEMO_RUANG_PER_JAM` dan `PIKAT_DEMO_RUANG_AKTIF`.

**Demo lewat internet.** Jawab `y` di `bin/siapkan-env demo`, lalu isi domain dan token tunnel. Skrip mengganti bersama-sama `COMPOSE_FILE`, `APP_URL` (https), `APP_PORT=127.0.0.1:8082`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES=*`, dan `CLOUDFLARE_TUNNEL_TOKEN`. Daftar yang sama ada sebagai komentar di akhir `.env.example`.

## Production

[docker-compose.prod.yml](../docker-compose.prod.yml) berdiri sendiri: image tanpa paket dev dan data contoh, database tanpa port terbuka, rotasi log, dan volume terpisah lewat nama proyek `pikat-prod`. Production dibuka lewat Cloudflare Tunnel.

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

   Untuk pindahan dari server lain, pulihkan cadangan sebagai ganti langkah ini ([docs/RESTORE-LINUX.md](RESTORE-LINUX.md)).
5. Buka domainnya, lalu pastikan halaman login tidak memuat alamat `http://`.

`APP_URL` dan `CLOUDFLARE_TUNNEL_TOKEN` di template sengaja kosong: `docker compose` menolak naik tanpa token, dan container menolak jalan tanpa `APP_URL` https. `db:seed` dan `pikat:demo-reset` ditolak di production. Untuk mengosongkan sistem dan menyisakan akun Admin, lihat [Reset ke lingkungan segar](RUNBOOK.md#reset-ke-lingkungan-segar).

Tanpa `COMPOSE_PROJECT_NAME` dan `COMPOSE_FILE` di `.env`, tulis lengkap: `docker compose -p pikat-prod -f docker-compose.prod.yml -f docker-compose.tunnel.yml ...`. Skrip cadangan membaca keduanya dari environment atau `.env`. Untuk proyek kedua di server yang sama, pakai direktori dan `.env` lain, lalu ganti `COMPOSE_PROJECT_NAME`, `APP_PORT`, `PIKAT_SUBNET`, dan `TRUSTED_PROXIES`.

### Jaringan lokal tanpa HTTPS

Satu-satunya pengecualian dari tunnel wajib. Bawaan production adalah HTTPS. Untuk membuka lewat `http://IP_SERVER:8081` di jaringan sekolah, ubah hanya `.env`: `APP_URL=http://IP_SERVER:8081`, `SESSION_SECURE_COOKIE=false`, `APP_PORT=IP_SERVER:8081`, `TRUSTED_PROXIES=` (kosong), dan `COMPOSE_FILE=docker-compose.prod.yml`.

**Risiko:** kata sandi dan cookie sesi tidak terenkripsi, jadi siapa pun yang menyadap jaringan bersama bisa membacanya dan masuk sebagai pengguna itu. Jangan membuka port ini ke internet. Beralih ke HTTPS bila PIKAT dibuka dari luar sekolah, jaringannya dipakai bersama tamu, atau domain sudah tersedia. Langkah lengkap: [docs/JARINGAN-LOKAL.md](JARINGAN-LOKAL.md).

### Impor akun siswa

Periksa dulu tanpa menulis apa pun, lalu impor. Kata sandi awal hanya dicetak sekali, ke `kredensial.csv`:

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-siswa - --dry-run < siswa.csv
docker compose exec -T -u www-data app php artisan pikat:impor-siswa - < siswa.csv > kredensial.csv
```

Siswa wajib mengganti kata sandi saat pertama masuk. Hapus kedua berkas setelah selesai. Panduan: [docs/IMPOR-SISWA.md](IMPOR-SISWA.md).

### Impor aset

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-aset - --dry-run < aset.csv
docker compose exec -T -u www-data app php artisan pikat:impor-aset - --buat-kategori --buat-tipe < aset.csv
```

Satu galat membatalkan semuanya, dan tiap `source_reference` + `unit_ke` hanya dibuat sekali. Kolom, contoh baris, dan cara memperbarui aset yang sudah diimpor: [docs/IMPOR-ASET.md](IMPOR-ASET.md).

### Rekap KIR dan KIA

Menu **Aset**, tombol **Rekap KIR/KIA**, pilih "Semua ruangan" atau satu ruangan, lalu **Unduh**. Hasilnya satu berkas Excel berisi sepasang lembar (KIR dan KIA) untuk tiap ruangan yang punya aset aktif langsung di dalamnya. Bisa dipakai Toolman, Kaprog, dan Admin, dan tidak mengubah data.

Sebelum mencetak pertama kali:

1. Menu **Aset**, tombol **Atur penanda tangan** (Toolman atau Admin): isi nama dan NIP. Yang kosong dicetak sebagai titik-titik. Nama dan NIP hanya disimpan di database. Jangan menulisnya di kode atau dokumen, karena repo ini publik.
2. Menu **Lokasi**, tombol **Ubah**, bagian **Data untuk rekap sekolah**: isi nama ruangan resmi, nama area, dan luas area bila perlu.

Mencetak dari Excel:

- Kertas A4 mendatar, lebar satu halaman, dan kepala tabel yang berulang sudah diatur. Untuk mencetak semua ruangan, pilih **File > Print > Print Entire Workbook**.
- Tanggal dan bulan di atas tanda tangan ditulis tangan. Kode barang, harga, suplier, dan sumber dana dikosongkan karena tidak ada datanya di PIKAT.
- Bila blok tanda tangan terbelah di dua halaman: buka **View > Page Break Preview**, lalu seret garis batas halaman ke atas baris JUMLAH. Baris JUMLAH dan tanda tangannya pindah bersama ke halaman berikutnya.

Berkas hasil unduhan jangan dimasukkan ke repo.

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

Kolom dan urutan langkah untuk server sekolah: [docs/IMPOR-ASET.md](IMPOR-ASET.md) bagian 5 dan 6.

### Membuka barang untuk Guru dan Kaprog

Guru dan Kaprog melihat semua jenis pinjaman yang punya unit "Tersedia", tanpa perlu dibuka di menu Katalog. Yang masih "Terpasang tetap" dibuka lewat menu Aset, oleh Toolman atau Admin:

1. Cadangkan database: `sh scripts/backup.sh`.
2. Pilih tab lokasinya, lalu buka saringan: Status "Terpasang tetap", "Kecuali kategori" (misal Furniture), dan "Kecuali tipe" (misal Kotak Penyimpanan). Tekan Terapkan.
3. Centang kotak di kepala tabel, lalu "Pilih semua". Cocokkan jumlahnya sebelum lanjut.
4. Tekan **Jadikan bisa dipinjam**, biarkan "Guru dan Kaprog saja", lalu Terapkan. Baca jumlah yang diubah dan yang dilewati.
5. Unit bertanda "Perlu verifikasi" belum tampil sampai barangnya dilihat dan diverifikasi satu per satu.
6. Isi kelengkapan jenisnya di menu Katalog (saringan "Kelengkapan belum diisi"). Selama kosong, jendela Serahkan memperingatkan dan kelengkapannya tidak ikut ditagih.
7. Buat akun Guru di menu Pengguna, peran Guru.

Barang yang ternyata dipatenkan dikembalikan dengan **Jadikan terpasang tetap**. Tanda "Khusus Guru dan Kaprog" satu unit bisa diubah lewat Ubah.

Pilih "Siswa juga, bila jenisnya dibuka" hanya bila unitnya memang boleh dipinjam siswa. Bila jenisnya sudah terbuka, unitnya langsung tampil di katalog siswa.

`pikat:impor-aset` yang memperbarui aset dengan `--status` mengikuti isi berkasnya, jadi unit yang sudah dibuka bisa kembali "Terpasang tetap". Perbarui kolom statusnya di berkas dulu.

### Survei evaluasi

Menu **Survei** untuk siswa, Toolman, dan Kaprog (`/siswa/survei`, `/admin/survei`), hasilnya dibaca Admin di **Laporan > Masukan** (ringkasan, tabel, detail, ekspor CSV). Bawaan menyala hanya di `APP_ENV=demo`; `PIKAT_SURVEI=true` menyalakannya di tempat lain, `false` mematikannya. Saat mati tidak ada rute, menu, atau tombol survei. Pertanyaan ada di [app/Support/Survei/BankSurvei.php](../app/Support/Survei/BankSurvei.php).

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

Cadangan memuat database dan berkas unggahan. `.env` tidak ikut, jadi simpan salinannya sendiri di tempat aman: `APP_KEY` dan kunci VAPID di dalamnya tidak bisa dibuat ulang tanpa akibat. `restore.sh` hanya memulihkan ke proyek kosong. `restore.ps1` memulihkan ke database baru `pikat_restore`. Panduan pindah server: [docs/RESTORE-LINUX.md](RESTORE-LINUX.md).

## Status tanpa refresh dan notifikasi

- Pinjaman saya, Katalog, antrean Meja Toolman, Ringkasan, dan Tindak lanjut memperbarui diri lewat polling Livewire setiap `PIKAT_POLL_DETIK` detik (bawaan 10). Polling ditahan selama ada jendela aksi terbuka atau kursor di kolom isian, dan hanya berjalan sesekali di tab latar.
- Lonceng di kanan atas memuat notifikasi setiap `PIKAT_POLL_LONCENG_DETIK` detik (bawaan 30). Isinya: pengajuan baru dan permintaan tambah waktu (Toolman), pengajuan disetujui atau ditolak, permintaan diserahkan, tambah waktu diputuskan, sanksi dijatuhkan atau dicabut, dan pesan masuk (peminjam), waktu kembali sudah lewat (Toolman dan peminjam), serta kerusakan yang diteruskan (Kaprog).
- **Real time (opsional, bawaan mati).** Dengan `PIKAT_REALTIME=true`, container `reverb` mengirim sinyal kosong "ada yang baru" ke browser penerima, lalu lonceng, suara, antrean, Pinjaman saya, Katalog, dan Tindak lanjut disegarkan dalam waktu kurang dari 2 detik. Isinya tetap diambil lewat permintaan biasa yang memeriksa login. Polling di atas tidak berubah dan menjadi cadangan: bila `reverb` mati, tidak ada transaksi yang gagal, hanya kembali secepat polling. Nyalakan dengan `bin/siapkan-env realtime`, langkah lengkapnya di [RUNBOOK](RUNBOOK.md#notifikasi-real-time).
- **Notifikasi HP (opsional, bawaan mati, butuh HTTPS).** Dengan `PIKAT_PUSH=true`, kabar yang masuk ke lonceng juga dikirim ke HP yang menyalakannya, walau PIKAT dan browsernya ditutup. Pengguna menyalakannya lewat **Notifikasi di perangkat ini** di menu pengguna, paling banyak 5 perangkat per akun, dan sebaiknya hanya di HP sendiri. Layar kunci hanya menampilkan kalimat umum tanpa nama orang. Menekan **Keluar** mematikannya di perangkat itu. Pengirimnya container `worker`: bila mati, kabar tetap ada di lonceng dan tidak ada transaksi yang gagal. Nyalakan dengan `bin/siapkan-env push`, langkah lengkapnya di [RUNBOOK](RUNBOOK.md#notifikasi-hp).
- **Memasang ke layar utama.** Android (Chrome): menu titik tiga, "Tambahkan ke layar utama" atau "Instal aplikasi". iPhone (Safari): Bagikan, "Tambah ke Layar Utama". Di iPhone, notifikasi HP hanya bisa dinyalakan dari PIKAT yang dibuka lewat ikon ini.
- Suara notifikasi "Piiiikat": suara penting untuk pengajuan baru dan permintaan tambah waktu (Toolman) serta kerusakan yang diteruskan (Kaprog), suara lembut untuk yang lain. Berbunyi hanya saat notifikasi belum dibaca bertambah, satu kali per gelombang, di satu tab saja. Saklar **Suara notifikasi** dan tombol **Coba suara** ada di menu pengguna (pojok kanan atas). Bawaan: nyala untuk Guru, Toolman, Kaprog, dan Admin, mati untuk siswa. Browser baru mengizinkan suara setelah halaman disentuh atau diklik sekali.
- Mengganti suara: timpa `resources/sounds/pikat-penting.mp3` atau `pikat-lembut.mp3` (nama berkas tetap, sebaiknya di bawah 100 KB), lalu `docker compose up -d --build`. Vite dijalankan di dalam build Docker, jadi Node tidak perlu dipasang di server.
- Service `scheduler` (`php artisan schedule:work`) menjalankan `pikat:periksa-terlambat` setiap menit dan memberi tahu Toolman dan peminjamnya sekali per transaksi yang lewat waktu kembali. Service ini ikut naik dengan `docker compose up -d`; cek dengan `docker compose logs scheduler`.
