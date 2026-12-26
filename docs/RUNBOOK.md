# Runbook operasional

## Reset ke lingkungan segar

`pikat:reset-bersih` menghapus **seluruh data operasional** dan menyisakan akun Admin, supaya sistem siap dipakai dari nol. Penghapusannya permanen, termasuk audit log dan foto. Satu-satunya jalan kembali adalah cadangan.

### Kapan dipakai

- Setelah demo atau latihan, sebelum sistem mulai dipakai sungguhan.
- Setelah impor aset yang benar, untuk membuang transaksi latihan (`--simpan-aset`).

Jangan dipakai untuk memperbaiki satu data yang salah, atau pada sistem yang sudah dipakai siswa.

### Perbedaan dengan demo-reset

| | `pikat:demo-reset` | `pikat:reset-bersih` |
|---|---|---|
| Transaksi | Hanya yang semua barangnya demo | Dihapus |
| Akun | Dipertahankan semua | Hanya Admin yang tersisa |
| Aset dan katalog | Aset demo dikembalikan, aset demo lama diarsipkan, yang lain tetap | Dihapus, kecuali `--simpan-aset` |
| Stok | Jenis demo diulang, yang lain tetap | Dihapus |
| Audit log | Dipertahankan | Dihapus, lalu ditulis satu baris baru |
| Data contoh | Aset, stok, dan transaksi contoh dimuat | Tidak ada |
| Production | Selalu ditolak | Ditolak, kecuali `--izinkan-produksi` |

Yang selalu dipertahankan: riwayat migrasi, peran, dan semua akun Admin apa adanya, termasuk kata sandinya. Semua sesi dihapus, jadi Admin harus masuk lagi.

### Langkah

Semua perintah dijalankan dari direktori aplikasinya. Periksa dulu direktorinya benar: `docker compose config | head -n 1`.

**1. Cadangkan, lalu pastikan berkasnya ada dan tidak kosong.**

```bash
sh scripts/backup.sh
ls -lh backups/ | tail -n 2
```

Salin cadangan ke komputer lain sebelum melanjutkan.

**2. Lihat dulu yang akan dihapus.** Cocokkan host dan nama database.

```bash
# Komputer pengembangan
docker compose exec app php artisan pikat:reset-bersih --dry-run
# VPS demo atau latihan
docker compose exec -u www-data app php artisan pikat:reset-bersih --dry-run
# Production
docker compose exec -u www-data app php artisan pikat:reset-bersih --izinkan-produksi --dry-run
```

**3. Jalankan.** Perintah meminta Anda mengetik host dari `APP_URL`, tanpa `https://` dan tanpa port.

```bash
# Komputer pengembangan
docker compose exec app php artisan pikat:reset-bersih
# VPS demo atau latihan, aset tetap
docker compose exec -u www-data app php artisan pikat:reset-bersih --simpan-aset
# Production. Tutup aplikasi dulu supaya tidak ada yang memakai.
docker compose exec -u www-data app php artisan down
docker compose exec -u www-data app php artisan pikat:reset-bersih --izinkan-produksi
docker compose exec -u www-data app php artisan up
```

Tanpa terminal interaktif, tulis `--yakin --konfirmasi-host=HOST`. Jangan menyimpannya di skrip atau jadwal.

**4. Periksa.** Masuk sebagai Admin, pastikan datanya kosong, lalu buat akun petugas di menu Pengguna.

### Yang perlu diketahui

- `--simpan-aset` juga mempertahankan lokasi, merek, dan foto barang. Foto yang diunggah akun yang dihapus dialihkan ke Admin.
- Dengan `--simpan-aset`, status unit tidak diubah. Unit "Sedang dipinjam" atau "Menunggu pemeriksaan" harus diperbaiki di menu Aset.
- Dengan `--simpan-aset`, jenis bahan habis pakai tetap ada tetapi saldonya hilang. Isi lagi dengan `pikat:impor-stok`. Formulir "Tambah jenis bahan" menolaknya karena jenisnya sudah ada.
- Bila perintah gagal, semuanya dibatalkan. Berkas yang gagal dihapus hanya menjadi peringatan dan dicatat di log.
- "Ingat saya" milik Admin tetap berlaku, karena akunnya dipertahankan apa adanya.
- Memulihkan: `sh scripts/restore.sh`, lihat [RESTORE-LINUX.md](RESTORE-LINUX.md).

## Memperbarui aset yang sudah diimpor

Untuk merapikan aset berstruktur lama menjadi Kategori > Tipe > Pabrikan > Model. Urutannya: cadangkan, migrasi, siapkan CSV, `--perbarui --dry-run`, `--perbarui`, periksa ulang, arsipkan jenis lama yang kosong. Perintah lengkap dan arti tiap alasan dilewati ada di [IMPOR-ASET.md](IMPOR-ASET.md) bagian 4.

Bila data sekolah masih kosong dari transaksi dan verifikasi, pilihan lainnya adalah reset bersih lalu impor ulang dengan kolom baru.

## Hapus massal dan gabungkan pabrikan

Khusus Admin, di menu Pabrikan, Lokasi, Kategori, Tipe, Katalog, Aset, dan Stok. Centang baris, atau tekan "Pilih semua" untuk seluruh hasil pencarian dan filter, lalu **Hapus**. Pratinjau menyebut yang bisa dihapus dan yang ditahan beserta alasannya. Penghapusan baru berjalan setelah jumlahnya diketik, dan bersifat permanen, jadi cadangkan dulu.

- Urutan mengosongkan data salah impor: Aset, Katalog, Tipe, lalu Kategori, Pabrikan, dan Lokasi (anak sebelum induk).
- Jenis stok yang belum pernah diserahkan atau diminta terhapus bersama catatan stok awal, penambahan, dan koreksinya.
- Pabrikan ganda: pakai **Gabungkan ke...** di barisnya. Bila ada jenis yang sama di kedua pabrikan, penggabungan dibatalkan dan jenisnya disebutkan.

## Arsip akun

Khusus Admin, di menu Pengguna. Akun arsip tidak bisa masuk dan hilang dari daftar, tetapi namanya tetap tampil di riwayat.

- **Arsipkan** dan **Pulihkan** ada di baris akun, yang arsip di tab Arsip. Setelah dipulihkan, pemilik wajib mengganti kata sandi saat masuk.
- **Arsipkan kelas** untuk siswa lulus: pilih tingkat (jurusan dan rombel bila perlu), periksa pratinjau, lalu ketik nama kelasnya. Siswa dengan pinjaman atau sanksi yang belum selesai dilewati dan disebutkan.
- **Hapus** hanya muncul untuk akun tanpa riwayat. Hapus massal menampilkan alasan tiap akun yang ditahan.

Migrasi 000012 mengubah semua akun nonaktif menjadi arsip dan menghapus kolom lamanya. Cadangkan sebelum migrasi.

## Notifikasi real time

Container `reverb` memberi tahu browser bahwa ada notifikasi baru. Bawaannya mati. Polling tetap berjalan, jadi mematikan atau kehilangan `reverb` tidak menghentikan pekerjaan apa pun.

### Menyalakan

```bash
sh scripts/backup.sh
bin/siapkan-env realtime
docker compose up -d --build --wait
```

Skrip hanya mengubah baris miliknya di `.env`: `PIKAT_REALTIME`, `COMPOSE_PROFILES`, tiga kunci `REVERB_*` (acak, tidak ditampilkan), `PIKAT_REALTIME_PORT`, dan `REVERB_PORT_HOST`. `.env` lama disalin ke `.env.bak-TANGGAL`. `bin/siapkan-env demo` dan `production` menulis ulang `.env` dengan real time mati, tetapi membawa kuncinya, jadi jalankan `realtime` sekali lagi sesudahnya.

Bila dua proyek PIKAT berjalan di satu server, ganti port di `REVERB_PORT_HOST` salah satunya. Tanpa HTTPS, `PIKAT_REALTIME_PORT` harus sama dengan port itu.

### Aturan di Cloudflare

Hanya untuk PIKAT yang dibuka lewat tunnel. Di tunnel yang sama, tambahkan satu **Public hostname** lagi:

| Kolom | Isi |
|---|---|
| Hostname | Sama dengan domain PIKAT |
| Path | `^/app/` |
| Service | `HTTP` -> `reverb:8080` |

- Letakkan **di atas** aturan umum yang menuju `app:80`. Cloudflare memakai aturan pertama yang cocok.
- Tulis garis miring penutupnya. Tanpa itu, `/apps/` ikut terbuka. `/apps/` adalah API pengirim sinyal dan tidak boleh dibuka ke publik.
- Browser memakai `wss://domain/app/...` di port 443, jadi tidak ada port baru yang dibuka.

### Memeriksa

```bash
docker compose ps reverb
docker compose exec reverb curl -fsS http://localhost:8080/up
docker compose exec app sh -c 'grep -h "Sinyal real time gagal" storage/logs/laravel*.log | tail'
```

Baris kedua harus menjawab `{"health":"OK"}`. Lalu buka Meja Toolman di satu komputer dan ajukan pinjaman dari komputer lain: antreannya berubah tanpa dimuat ulang.

| Gejala | Periksa |
|---|---|
| Container `app` berhenti dengan "PIKAT_REALTIME=true tetapi ... kosong" | Jalankan `bin/siapkan-env realtime` |
| Halaman hanya berubah tiap 10 sampai 30 detik | `docker compose ps reverb`, port `REVERB_PORT_HOST`, atau aturan `^/app/` di Cloudflare |
| Log browser "Origin not allowed" | Alamat yang dibuka berbeda dengan `APP_URL` |
| Log "Sinyal real time gagal dikirim" | `reverb` mati atau menggantung. Dicatat paling sering sekali per 30 detik, dan sinyal dicoba lagi sesudahnya |

Selama `reverb` bermasalah, satu tombol petugas bisa tertahan sekitar 1 sampai 2 detik, paling sering sekali per 30 detik. Setelah `reverb` menyala, browser tersambung sendiri dan menyegarkan halamannya sekali.

### Mematikan

```bash
bin/siapkan-env realtime-mati
docker compose --profile realtime rm -sf reverb
docker compose up -d --force-recreate app scheduler
```

Tanpa baris kedua, container `reverb` yang sudah berjalan tetap menyala. Aturan di Cloudflare boleh dibiarkan atau dihapus.

### Batas

Satu container `reverb` menampung sekitar 1.000 koneksi bersamaan. Pemakaian memorinya sekitar 60 MB, dan hampir tidak bertambah dengan 100 koneksi.

## Notifikasi HP

Container `worker` mengirim notifikasi ke HP lewat layanan push milik Google, Mozilla, Apple, atau Microsoft. Bawaannya mati. Lonceng, polling, dan real time tidak bergantung padanya.

Syaratnya:
- PIKAT dibuka lewat **HTTPS**. Di alamat `http://`, browser HP menolaknya.
- Server bisa membuka koneksi keluar ke port 443.

### Menyalakan

```bash
sh scripts/backup.sh
bin/siapkan-env push
docker compose up -d --build --wait
```

Skrip hanya mengubah baris miliknya di `.env`: `PIKAT_PUSH`, `COMPOSE_PROFILES` (real time yang sudah menyala tetap menyala), `VAPID_PUBLIC_KEY`, dan `VAPID_PRIVATE_KEY`. `.env` lama disalin ke `.env.bak-TANGGAL`. `bin/siapkan-env demo` dan `production` menulis ulang `.env` dengan notifikasi HP mati, tetapi membawa kuncinya, jadi jalankan `push` sekali lagi sesudahnya.

Sesudah itu tiap pengguna menyalakannya sendiri di HP masing-masing: menu pengguna, **Notifikasi di perangkat ini**, lalu **Kirim percobaan**. Di iPhone, PIKAT harus dipasang ke layar utama dulu (Bagikan, Tambah ke Layar Utama) dan dibuka dari ikonnya.

### Kunci VAPID

- **Jangan pernah mengganti kunci yang sudah ada.** Semua HP harus mendaftar ulang satu per satu.
- Kunci dibuat sekali. Menjalankan `bin/siapkan-env push` lagi memakai kunci yang sama.
- `scripts/backup.sh` **tidak** memuat `.env`. Simpan salinan `.env` di tempat aman di luar server, bersama `APP_KEY`. Tanpa `APP_KEY` yang sama, langganan di database juga tidak bisa dibaca.
- Saat pindah server, bawa kedua kunci itu.

### Memeriksa

```bash
docker compose ps worker
docker compose logs --tail 20 worker
docker compose exec app sh -c 'grep -h "otifikasi HP" storage/logs/laravel*.log | tail'
docker compose exec app php artisan tinker --execute="echo DB::table('jobs')->where('queue', 'push')->count();"
```

Baris terakhir adalah jumlah yang menunggu, biasanya 0. `worker` berhenti sendiri tiap jam lalu dinyalakan lagi oleh Docker. Itu wajar.

| Gejala | Periksa |
|---|---|
| Container `app` berhenti dengan "PIKAT_PUSH=true tetapi ... kosong" | Pulihkan kunci dari salinan `.env`. Bila belum pernah ada, jalankan `bin/siapkan-env push` |
| Saklarnya tidak ada di menu | `PIKAT_PUSH`, lalu buat ulang container. Akun ruang demo memang tidak mendapatkannya |
| Saklar menyebut alamatnya bukan HTTPS | PIKAT dibuka lewat `http://`. Lihat [JARINGAN-LOKAL.md](JARINGAN-LOKAL.md#notifikasi-hp) |
| Percobaan tidak sampai, jumlah yang menunggu bertambah | `docker compose ps worker`, dan `push` di `COMPOSE_PROFILES` |
| Log "gagal dikirim setelah 3 kali ... tidak bisa dihubungi" | Koneksi keluar server, atau layanan push itu sedang mati |
| Log "masalah kunci VAPID" | Kunci di `.env` berbeda dengan saat HP mendaftar. Pulihkan kunci lama |
| Log "dibuang karena menunggu lebih dari 1 jam" | `worker` mati lebih dari 1 jam. Kabarnya tetap ada di lonceng |
| Log bersih, tetapi HP diam | Izin notifikasi browser di HP, mode Jangan Ganggu, dan penghemat baterai |
| HP lama masih mendapat kabar padahal sudah tidak dipakai | Atur ulang kata sandi akunnya, atau masuk di HP itu lalu matikan saklarnya |

Notifikasi yang tertunda lebih dari 15 menit di server tidak dikirim. HP yang sedang mati atau tanpa sinyal menerimanya bila tersambung lagi dalam 4 jam.

Sesi yang habis sendiri tidak mematikan notifikasi. Menekan **Keluar** setelah sesinya habis juga tidak, karena servernya tidak lagi tahu siapa yang keluar. Langganan itu dilepas saat akun lain masuk di HP yang sama.

### Mematikan

```bash
bin/siapkan-env push-mati
docker compose --profile push rm -sf worker
docker compose up -d --force-recreate app scheduler
```

Kunci VAPID dan daftar perangkat tetap disimpan, jadi HP tidak perlu mendaftar ulang bila dinyalakan lagi. Selama mati, Keluar dan ganti akun **tidak** melepas langganan. Bila matinya lama atau HP sempat berpindah tangan, kosongkan daftarnya **sebelum** menyalakan lagi. Semua pengguna lalu menyalakan saklarnya sekali lagi:

```bash
docker compose exec app php artisan tinker --execute='App\Models\PushSubscription::query()->delete();'
```

## Memeriksa celah keamanan paket

Sebulan sekali, dan sebelum setiap rilis:

```bash
docker compose exec app composer audit --locked
```

Hasil yang diharapkan: `No security vulnerability advisories found.` Jangan menyembunyikan peringatan lewat `audit.ignore`.

### Memperbarui

Kerjakan di komputer pengembangan, bukan di server. Composer dijalankan dari image app, karena Filament butuh ekstensi `intl`.

**1. Coba di folder sementara.** Ganti `PAKET` dengan nama paket yang disebut audit, dipisah spasi. Jangan menjalankan `composer update` tanpa daftar paket.

```bash
KERJA=$(mktemp -d); cp composer.json composer.lock "$KERJA"/
pakai() { docker run --rm -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer -v "$KERJA":/kerja -w /kerja --entrypoint composer pikat-app "$@"; }
pakai update PAKET --with-all-dependencies --no-install --no-scripts --no-plugins
pakai audit --locked
```

Tanpa `--with-all-dependencies`, sebagian paket bisa tertahan di versi yang masih bercelah. Pastikan tidak ada versi mayor yang naik dan tidak ada paket yang ditambah atau dibuang, lalu baca catatan rilis paket utamanya.

**2. Cadangkan dan pasang.** Tag image lama supaya bisa kembali tanpa build ulang.

```bash
sh scripts/backup.sh
for i in app scheduler reverb; do docker tag pikat-$i:latest pikat-$i:sebelum-pembaruan; done
cp "$KERJA"/composer.lock composer.lock
docker compose up -d --build --wait
docker compose exec app composer audit --locked
docker compose exec app php artisan test
docker compose exec app chown -R www-data:www-data storage/logs
```

Baris terakhir perlu, karena tes berjalan sebagai root dan log hari itu menjadi milik root. Tanpa itu, aplikasi tidak bisa menulis log sampai besok.

Naikkan juga versi `php` (kedua baris `FROM`) dan `composer` di `Dockerfile` bila ada rilis perbaikan, lalu catat di DECISIONS.

**3. Kembali ke versi lama** bila ada yang rusak. Kembalikan juga `composer.lock` dan `Dockerfile` lewat git.

```bash
for i in app scheduler reverb; do docker tag pikat-$i:sebelum-pembaruan pikat-$i:latest; done
docker compose up -d --no-build --force-recreate --wait app scheduler reverb
```

Tanpa real time, buang `reverb` dari ketiga perintah di atas. Bila pembaruannya membawa migrasi, image lama saja tidak cukup: pulihkan juga cadangannya.

### Setelah demo diperbarui: periksa IP pengunjung

Batas login dan audit log di demo memakai IP yang dikirim Cloudflare. Login saja tidak tercatat di audit log, jadi lakukan satu tindakan dari tiap jaringan.

1. Buka demo dari WiFi, masuk sebagai siswa, lalu ajukan satu pinjaman.
2. Ulangi dari ponsel lain dengan data seluler, WiFi dimatikan.
3. Lihat IP keduanya:

```bash
docker compose exec db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT id, action, ip_address, created_at FROM audit_logs ORDER BY id DESC LIMIT 10"'
```

Kedua IP harus berbeda, dan tidak boleh IP internal Docker (`172.16.` sampai `172.31.`, `10.`, atau `192.168.`). Bila sama atau internal, semua pengunjung dianggap satu alamat dan bisa saling menghabiskan batas login: periksa `TRUSTED_PROXIES` di `.env`.
