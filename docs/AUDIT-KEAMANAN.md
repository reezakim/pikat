# PIKAT — Audit Keamanan

**Tanggal:** 6 Desember 2026
**Versi kode:** `eb7ccec` (main), ditambah berkas `.env` lingkungan demo di mesin pengembangan
**Jenis:** tinjauan statis kode dan konfigurasi. Tidak ada uji penetrasi langsung ke aplikasi yang berjalan, dan tidak ada kode yang diubah.

## Ringkasan

Tidak ditemukan celah kritis di kode aplikasi. Otorisasi per data, validasi ulang di server, pengolahan foto, dan query database sudah ditulis dengan hati-hati. Risiko terbesar ada di **cara aplikasi dijalankan**, bukan di logikanya:

| # | Temuan | Tingkat |
|---|---|---|
| 1 | Lingkungan demo melayani HTTP tanpa enkripsi di semua antarmuka jaringan | Tinggi |
| 2 | "Ingat saya" dan sesi 2 jam di komputer lab bersama | Sedang |
| 3 | Unggahan sementara Livewire bisa memenuhi disk server | Sedang |
| 4 | Akun bawaan seeder: nama mudah ditebak, sandi polos di `.env`, tidak wajib ganti | Sedang |
| 5 | Aplikasi tersambung ke PostgreSQL sebagai superuser | Sedang |
| 6 | Batas percobaan login bisa dipakai mengunci login satu sekolah atau satu akun | Sedang |
| 7 | Admin bisa mengganti sandinya sendiri tanpa sandi lama lewat Kelola Pengguna | Rendah |
| 8 | Keranjang Livewire bisa diisi sembarang kunci dari browser | Rendah |
| 9 | Berkas kredensial, CSV siswa, dan cadangan tersimpan di direktori home | Rendah |
| 10 | Tidak ada header keamanan HTTP | Rendah |
| 11 | Log dan audit memuat data pribadi tanpa batas simpan | Rendah |
| 12 | Nama host permintaan tidak dibatasi | Rendah |
| 13 | Image container tidak dipin | Rendah |
| 14 | Nama peminjam tampil ke siswa lain | Info (disetujui pemilik) |

`composer audit` (setara): **0 advisory** untuk 162 paket. `npm audit`: tidak berlaku, karena repo tidak memakai npm. Detail ada di bagian akhir.

---

## Temuan

### 1. Lingkungan demo melayani HTTP tanpa enkripsi di semua antarmuka jaringan

**Tingkat:** Tinggi. Tingkat ini berlaku bila lingkungan demo memuat akun atau data siswa sungguhan. Di mesin ini ada `~/kredensial.csv` berisi 15 KB kredensial hasil impor siswa.

**Berkas dan baris**
- `docker-compose.yml:5-6`: `"${APP_PORT:-8080}:80"`, terbuka di `0.0.0.0`.
- `.env` lingkungan demo: `APP_URL=http://192.168.10.2:8080`, `SESSION_ENCRYPT=false`, `SESSION_SECURE_COOKIE` tidak diisi. Pola yang sama ada di `.env.example:5`, `:29`, dan `:40`.
- `config/session.php:172`: `secure` mengikuti env, sehingga kosong berarti cookie juga dikirim lewat HTTP.

**Skenario serangan.** Seorang siswa tersambung ke Wi-Fi sekolah yang sama dengan laptop server. Ia menjalankan penyadap paket, atau ARP spoofing bila jaringannya ter-switch. Saat Toolman login, permintaan Livewire berisi nama pengguna dan kata sandi lewat dalam teks biasa. Cookie sesi Toolman juga bisa disalin langsung. Dengan akun itu siswa bisa mencabut sanksinya sendiri, menyetujui pinjaman, atau mengganti kata sandi siswa lain.

Docker juga menulis aturan iptables sendiri. Port 8080 tetap terbuka walau `ufw` di host menolak port itu.

**Saran perbaikan**
1. Untuk data sungguhan, pakai jalur production: `docker-compose.prod.yml` dengan Cloudflare Tunnel (HTTPS), `SESSION_SECURE_COOKIE=true`, dan `SESSION_ENCRYPT=true`.
2. Bila demo harus di jaringan lokal, ikat port ke antarmuka yang perlu saja, misalnya `APP_PORT=127.0.0.1:8080` untuk presentasi dari laptop itu sendiri. Jangan muat data siswa sungguhan ke lingkungan demo.
3. Risiko ini sudah ditulis di README bagian "Jaringan lokal tanpa HTTPS". Pastikan pemilik menyetujuinya secara tertulis sebelum dipakai dengan data nyata.

---

### 2. "Ingat saya" dan sesi 2 jam di komputer lab bersama

**Tingkat:** Sedang

**Berkas dan baris**
- `app/Filament/Pages/Auth/Login.php:22`: kelas ini tidak menimpa `getRememberFormComponent()`, jadi kotak centang "Ingat saya" bawaan Filament tetap tampil di kedua halaman login.
- `config/session.php:35`: `lifetime` 120 menit.
- `config/session.php:37`: `expire_on_close` bernilai `false`.

**Skenario serangan.** Siswa A login di PC lab dan mencentang "Ingat saya". Cookie remember Laravel berlaku sekitar 400 hari. Siswa B memakai PC yang sama di jam berikutnya, membuka `/siswa`, dan langsung masuk sebagai A. B bisa mengajukan pinjaman atas nama A, membuat A menanggung barang yang tidak ia pegang. B juga bisa mengubah nama dan NIS A, serta membaca pesan tindak lanjut A.

Tanpa centang pun, sesi tetap hidup 120 menit setelah aktivitas terakhir bila A lupa keluar. Akibatnya lebih buruk bila Toolman yang lupa keluar dari PC lab.

Yang sudah baik: ganti kata sandi membutuhkan kata sandi lama, dan `AuthenticateSession` membatalkan cookie remember setelah kata sandi diganti.

**Saran perbaikan**
1. Hilangkan kotak "Ingat saya". Timpa `getRememberFormComponent()` di `Login.php` agar mengembalikan komponen tersembunyi, atau susun ulang skema form tanpa komponen itu.
2. Isi `SESSION_EXPIRE_ON_CLOSE=true` dan perpendek `SESSION_LIFETIME`, misalnya 30 menit.
3. Tambahkan pengingat "Jangan lupa Keluar" di panel siswa. Ini keputusan desain, catat di `DECISIONS.md`.

---

### 3. Unggahan sementara Livewire bisa memenuhi disk server

**Tingkat:** Sedang

**Berkas dan baris**
- Tidak ada `config/livewire.php`, jadi Livewire memakai aturan bawaan: setiap unggahan sementara cukup lolos `file|max:12288` (12 MB), dengan batas `throttle:60,1`. Berkas disimpan di disk `local` (`storage/app/private/livewire-tmp`) dan baru dibersihkan setelah 24 jam.
- `app/Filament/Support/FotoProfil.php:13-22`: aturan 5 MB dan jenis JPG/PNG/WebP baru diperiksa saat formulir disimpan, bukan saat berkas sementara diterima.

**Skenario serangan.** Siswa mana pun yang sudah login membuka Profil saya, yang memuat isian foto. Dari konsol browser atau skrip, ia mengulang permintaan unggah Livewire dengan berkas 12 MB berjenis apa saja, 60 kali per menit. Itu sekitar 720 MB per menit, atau lebih dari 1 TB per hari dari satu akun.

Volume `app-storage` dan `db-data` berada di disk host yang sama. Begitu disk penuh, PostgreSQL berhenti menulis, dan seluruh peminjaman, pengembalian, serta sesi login gagal.

**Saran perbaikan.** Buat `config/livewire.php` dengan:
```php
'temporary_file_upload' => [
    'rules' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
    'middleware' => 'throttle:10,1',
    'max_upload_time' => 5,
],
```
Selain itu, pantau sisa ruang disk host dan beri tahu Admin bila ruang menipis.

---

### 4. Akun bawaan seeder: nama mudah ditebak, sandi polos di `.env`, tidak wajib ganti

**Tingkat:** Sedang

**Berkas dan baris**
- `database/seeders/DatabaseSeeder.php:39-53`: akun `admin`, `toolman`, `kaprog`, dan `siswa` dibuat dengan `User::create` tanpa `must_change_password`.
- `config/pikat.php:10-15` dan `.env.example:46-49`: kata sandi diambil dari `PIKAT_PASSWORD_*` dalam teks biasa.
- `.env` lingkungan demo mengisi keempat variabel itu. Izin berkasnya `640 pikat:www-data`, jadi sudah dibatasi.

**Skenario serangan.** Nama pengguna `admin` dan `toolman` mudah ditebak. Siapa pun yang pernah membaca `.env` tahu kata sandinya, misalnya rekan pengembang, salinan cadangan laptop, atau tangkapan layar terminal. Akun itu tidak pernah dipaksa ganti sandi.

Bila lingkungan demo dipakai dengan data siswa sungguhan (lihat temuan 1), kata sandi lama itu cukup untuk masuk sebagai Admin dari jaringan sekolah. Seeder ditolak di production (`DatabaseSeeder.php:18`), jadi risiko ini hanya berlaku di lingkungan non-production.

**Saran perbaikan**
1. Beri `forceFill(['must_change_password' => true])` pada akun seeder, atau kosongkan `PIKAT_PASSWORD_*` setelah seeding pertama.
2. Sebelum lingkungan demo dipakai dengan data nyata, arsipkan akun `siswa` demo dan ganti kata sandi tiga akun petugas.

---

### 5. Aplikasi tersambung ke PostgreSQL sebagai superuser

**Tingkat:** Sedang. Ini pertahanan berlapis: tidak ada injeksi SQL yang ditemukan.

**Berkas dan baris**
- `docker-compose.yml:26-29` dan `docker-compose.prod.yml:46-49`: `POSTGRES_USER` membuat role superuser.
- Aplikasi memakai role yang sama: `DB_USERNAME` di `.env`, dan `.env.production.example` juga mengisi `DB_USERNAME=pikat`.

**Skenario serangan.** Saat ini aman. Bila kelak ada satu baris query mentah yang menyisipkan masukan pengguna, misalnya `orderByRaw` dengan arah urut dari klien, penyerang tidak hanya membaca data. Superuser bisa menjalankan `COPY ... TO PROGRAM 'sh -c ...'`, yang berarti eksekusi perintah di container database. Ia juga bisa membaca semua tabel termasuk hash kata sandi, atau menghapus database.

CLAUDE.md meminta "least-privilege database credentials".

**Saran perbaikan**
1. Pisahkan dua role. Role pemilik skema dipakai hanya untuk `migrate`. Role aplikasi cukup diberi `CONNECT`, `USAGE` pada skema, `SELECT/INSERT/UPDATE/DELETE` pada tabel, dan `USAGE` pada sequence, tanpa `SUPERUSER`, `CREATEDB`, atau `CREATEROLE`.
2. Buat role aplikasi lewat skrip init (`docker/postgres/`).
3. Perhatikan bahwa `FreshReset` memakai `TRUNCATE ... CASCADE`, dan `AssetImport` memakai `pg_advisory_xact_lock`. Keduanya tetap bisa berjalan dengan hak `TRUNCATE` pada tabel terkait, tanpa superuser.

---

### 6. Batas percobaan login bisa dipakai mengunci login satu sekolah atau satu akun

**Tingkat:** Sedang (ketersediaan)

**Berkas dan baris**
- `app/Filament/Pages/Auth/Login.php:34`: 60 percobaan per menit per alamat IP.
- `app/Filament/Pages/Auth/Login.php:75-80`: 5 percobaan per menit per pasangan nama pengguna dan IP.

**Skenario serangan.** Lewat Cloudflare Tunnel, semua siswa di sekolah terlihat dengan satu IP publik (NAT). Satu siswa menjalankan skrip yang mengirim 60 login salah per menit. Akibatnya semua orang di sekolah, termasuk Toolman, menerima "Terlalu banyak percobaan" selama skrip berjalan.

Versi yang lebih sempit: 5 login salah per menit untuk nama pengguna `toolman` membuat Toolman tidak bisa login dari jaringan sekolah selama jam pelajaran. Serah-terima dan pengembalian ikut berhenti.

Yang sudah baik: perlindungan terhadap tebak kata sandi kuat. Kata sandi awal siswa terdiri dari 10 karakter acak dari 57 simbol, dan pesan galatnya seragam.

**Saran perbaikan**
1. Batas per IP dipakai hanya untuk memperlambat, misalnya dengan jeda bertahap, bukan menolak total.
2. Tambahkan perintah atau tombol Admin untuk menghapus kunci percobaan satu nama pengguna.
3. Catat login gagal beruntun ke audit supaya pelakunya bisa dilacak dari IP lokal di log Apache.
4. Ini menyangkut kebijakan, jadi tanyakan pemilik sebelum mengubah angkanya.

---

### 7. Admin bisa mengganti sandinya sendiri tanpa sandi lama lewat Kelola Pengguna

**Tingkat:** Rendah

**Berkas dan baris**
- `app/Services/AccountManager.php:104-109`: bila Admin menyunting akunnya sendiri di Kelola Pengguna, kata sandi baru diterima tanpa kata sandi lama dan tanpa `must_change_password`.
- Halaman Profil saya (`AccountManager.php:193-218`) justru mewajibkan kata sandi lama.

**Skenario serangan.** Admin lupa keluar dari PC ruang guru. Orang berikutnya membuka Pengguna, menyunting akun Admin itu, dan mengisi kata sandi baru. Admin aslinya kehilangan akses, sementara pelaku memegang akun Admin secara permanen. Audit hanya mencatat `password_changed: true` atas nama akun Admin itu sendiri.

**Saran perbaikan.** Saat `$user->is($actor)`, tolak perubahan kata sandi di `update()` dan arahkan ke Profil saya. Cara lain: wajibkan kata sandi lama juga di jalur ini.

---

### 8. Keranjang Livewire bisa diisi sembarang kunci dari browser

**Tingkat:** Rendah

**Berkas dan baris**
- `app/Filament/Student/Pages/Katalog.php:53-58`: `keranjang` dan `keranjangMinta` adalah properti publik dengan `#[Session]` tanpa `#[Locked]`.
- `app/Filament/Student/Pages/Katalog.php:283` dan `:289`: `whereKey(array_keys(...))`.

**Skenario serangan.** Dari konsol browser, siswa menjalankan `$wire.set('keranjang', {...})` dan melewati pemeriksaan di `tambah()`, yaitu sanksi, barang yang sudah dipegang, dan stok kosong.

Pengajuannya tetap ditolak, karena `BorrowingWorkflow::request()` (`app/Services/BorrowingWorkflow.php:45-157`) memeriksa ulang semuanya di dalam transaksi berkunci: barang terdaftar, maksimal 1 unit, belum dipegang, stok tersedia, dan sanksi. `ConsumableWorkflow::request()` juga sama. Jadi tidak ada pinjaman ilegal.

Dampak yang tersisa:
- Kunci bukan angka, misalnya `{"abc":1}`, membuat PostgreSQL menolak cast ke `bigint`. Halaman siswa itu sendiri menampilkan galat 500.
- Array dengan ribuan kunci tersimpan di baris sesi database dan dikirim ulang di setiap permintaan.

**Saran perbaikan.** Tandai kedua properti `#[Locked]`, karena method `tambah()` dan `hapus()` di server tetap boleh mengubahnya. Saat dibaca, saring kunci dengan `ctype_digit` dan batasi jumlah barang per keranjang.

---

### 9. Berkas kredensial, CSV siswa, dan cadangan tersimpan di direktori home

**Tingkat:** Rendah (operasional)

**Berkas**
- `~/kredensial.csv` (izin 600): kata sandi awal siswa. Setiap baris tetap berlaku sampai siswa itu login pertama kali.
- `~/siswa.csv` (664): nama, kelas, dan NIS siswa.
- `~/cadangan-2026-12-01-1126.sql.gz` (664): dump database, termasuk hash kata sandi dan data siswa.
- Direktori home berizin 750, jadi berkas 664 bisa dibaca anggota grup `pikat`.

**Skenario serangan.** Laptop dipinjamkan, folder home disalin ke flashdisk untuk cadangan, atau ada akun lain di grup `pikat`. Kata sandi awal siswa yang belum login bisa dipakai langsung. Hash di dump bisa dipecahkan secara luring, dan bcrypt hanya memperlambat.

**Saran perbaikan**
1. Hapus `kredensial.csv` setelah kartu login dibagikan, atau simpan di tempat terenkripsi.
2. Ubah izin CSV siswa dan cadangan menjadi `chmod 600`, lalu pindahkan ke folder cadangan yang terenkripsi.
3. Tulis langkah ini di `docs/RUNBOOK.md`.

---

### 10. Tidak ada header keamanan HTTP

**Tingkat:** Rendah

**Berkas dan baris**
- `docker/apache.conf:1-10` dan `bootstrap/app.php:13-21`: tidak ada `X-Frame-Options` atau CSP `frame-ancestors`, `Strict-Transport-Security`, `Referrer-Policy`, `X-Content-Type-Options` (kecuali di respons avatar), maupun `Permissions-Policy`.
- Apache memakai `ServerTokens`/`ServerSignature` bawaan image, sehingga versi server terlihat.

**Skenario serangan.** Clickjacking: halaman lain membingkai `/admin` dalam iframe transparan dan memancing Toolman menekan "Cabut sanksi". Saat ini serangan itu sebagian besar tertahan oleh cookie `SameSite=Lax`, karena cookie tidak terkirim ke iframe lintas situs. Tetapi aplikasi lain di domain sekolah yang sama, misalnya `*.sch.id` milik sekolah, dihitung "satu situs" dan tidak tertahan.

Tanpa HSTS, kunjungan pertama ke `http://` bisa dibelokkan sebelum Cloudflare mengalihkan ke HTTPS.

**Saran perbaikan.** Tambahkan middleware global, atau `Header always set` di Apache, dengan:
- `X-Frame-Options: DENY`
- `Content-Security-Policy: frame-ancestors 'none'`
- `Referrer-Policy: same-origin`
- `X-Content-Type-Options: nosniff`
- `Strict-Transport-Security: max-age=31536000` (hanya di production HTTPS)

Tambahkan juga `ServerTokens Prod` dan `ServerSignature Off`.

---

### 11. Log dan audit memuat data pribadi tanpa batas simpan

**Tingkat:** Rendah

**Berkas dan baris**
- `app/Services/AuditLogger.php:17-25`: `before_data`/`after_data` memuat nama, username, NIS, dan kelas (`AccountManager.php:41`), ditambah `ip_address`. Datanya disimpan selamanya. Kata sandi tidak ikut tercatat, dan itu sudah benar.
- `docker/apache.conf:9`: log akses Apache (IP dan URL) ditulis ke stdout. `docker-compose.yml` tidak membatasi ukuran log container, sedangkan `docker-compose.prod.yml:8-12` membatasinya 5 × 10 MB.

**Skenario.** Siswa yang sudah lulus dan diarsipkan tetap tercatat bertahun-tahun di audit lengkap dengan NIS dan IP. Di lingkungan demo, log Docker tumbuh tanpa batas dan ikut menghabiskan disk (lihat temuan 3).

**Saran perbaikan**
1. Tetapkan masa simpan audit bersama pemilik, misalnya hapus atau samarkan IP setelah 1 tahun.
2. Salin blok `logging` dari compose production ke `docker-compose.yml`.

---

### 12. Nama host permintaan tidak dibatasi

**Tingkat:** Rendah

**Berkas dan baris**
- `bootstrap/app.php:13-21`: tidak ada `trustHosts()`. URL buatan Laravel (`url()`, `route()`, `redirect()->guest()`) memakai header `Host` dari permintaan.

**Skenario.** Di jaringan lokal, permintaan dengan `Host: situs-jahat.test` menghasilkan tautan dan alamat `url.intended` yang menunjuk host itu. Dampaknya kecil: tidak ada email reset kata sandi atau cache bersama yang bisa diracuni. Sejak P26, alamat tujuan setelah login juga dibatasi ke panel milik akun. Di belakang Cloudflare Tunnel, `Host` ditentukan Cloudflare.

**Saran perbaikan.** Aktifkan `$middleware->trustHosts(at: [parse_url(config('app.url'), PHP_URL_HOST)])`.

---

### 13. Image container tidak dipin

**Tingkat:** Rendah (rantai pasok)

**Berkas dan baris**
- `docker-compose.tunnel.yml:3`: `cloudflare/cloudflared:latest`.
- `Dockerfile`: `php:8.4-apache`, `composer:2`, dan `mlocati/php-extension-installer:2`.
- `docker-compose*.yml`: `postgres:17-alpine`.

**Skenario.** `docker compose up --build` di hari demo menarik versi baru yang berbeda dari yang diuji. Bila salah satu image dibobol di registry, versi itu ikut terpasang.

**Saran perbaikan.** Pin ke versi tepat, misalnya `cloudflared:2026.x.y`, atau ke digest `@sha256:...`. Perbarui secara sadar setelah diuji.

---

### 14. Nama peminjam tampil ke siswa lain

**Tingkat:** Info. Ini sudah disetujui pemilik (`docs/CLAUDE-v2-addendum.md:13`, FEATURES-v2 A8).

**Berkas dan baris**
- `app/Services/CatalogStatus.php:37-60`: katalog siswa menampilkan nama, kelas, dan waktu kembali peminjam.

Implementasinya sudah sesuai batasan. Data dikirim sebagai teks dari server, bukan disimpan di properti Livewire. Foto, NIS, dan username tidak pernah ikut. Fitur ini bisa dimatikan dengan `PIKAT_SHOW_BORROWER=false` bila sekolah keberatan.

---

## Area yang diperiksa tanpa temuan

| Area | Yang diperiksa | Hasil |
|---|---|---|
| IDOR panel siswa | `PinjamanSaya::pinjamanSendiri()` (`whereBelongsTo` + `findOrFail`), `Pesan::tandaiDibaca()` (`forStudent`), daftar pinjaman dan pesan selalu dibatasi ke pemilik | Aman. ID yang dimanipulasi menghasilkan 404 |
| IDOR panel admin | `strictAuthorization()` di panel admin, Policy untuk semua model, layanan memanggil `Gate::forUser()->authorize()` sendiri (BorrowingWorkflow, ConsumableWorkflow, DueExtensionService, PhotoManager, AccountManager) | Aman. Kaprog dan Toolman dibatasi di layanan, bukan hanya di tombol |
| ID unit dan jumlah dari klien | `approve()` memeriksa unit milik jenis barang yang sama, tidak dipilih dua kali, dan layak dialokasikan, di bawah `lockForUpdate`. Jumlah Minta dibatasi stok dan `max_per_request` di server. `receive()` memeriksa item milik transaksi itu | Aman |
| Foto profil | Disk privat `local`, diakses lewat `AvatarController` dengan `Gate::authorize('viewAvatar')`, header `no-store` dan `nosniff` | Aman |
| Foto barang | Jenis dibaca dari isi berkas (`finfo`), batas 5 MB dan 40 MP, diolah ulang menjadi JPEG baru (EXIF/GPS terbuang), nama berkas acak 40 karakter, disk publik khusus foto barang | Aman |
| Injeksi rumus CSV | Satu-satunya CSV keluaran adalah kredensial `pikat:impor-siswa`. `plainCell()` (`ImporSiswa.php:96-100`) memberi petik pada awalan `= + - @`. Tab dan CR di awal sudah terbuang oleh `CsvBerkas::rapikan()`. Username berasal dari NIS (angka) atau slug `[a-z0-9.]`, dan kata sandi dari alfabet tanpa simbol. Tidak ada fitur ekspor di layar | Aman |
| Query mentah | Semua `*Raw` memakai binding `?` atau nilai internal (enum, arah urut yang di-whitelist `asc`/`desc`, ID integer dari database, zona waktu dari config) | Aman |
| Blade | Tidak ada `{!! !!}`. `HtmlString` hanya di `FotoBarang::label()`, dengan `e()` pada setiap nilai. Notifikasi Filament menyaring HTML (`sanitizeHtml`) | Aman |
| Mass assignment | Semua model memakai `$fillable`. Kolom sensitif (`must_change_password`, `avatar_path`, `archived_*`, `needs_verification`) sengaja tidak fillable. Toolman dibatasi `TOOLMAN_EDITABLE`, dan profil sendiri dibatasi `Arr::only` | Aman |
| CSRF | `PreventRequestForgery` di kedua panel. Livewire mengirim token. Logout memakai POST | Aman |
| Sesi | Session ID diregenerasi saat login. `AuthenticateSession` mengeluarkan sesi lain setelah kata sandi diganti. Arsip mencabut sesi dan mengganti token remember | Aman, kecuali temuan 2 |
| Wajib ganti sandi | `WajibGantiSandi` persisten (ikut permintaan Livewire), hanya Profil dan Keluar yang terbuka. Reset oleh petugas menyalakan penanda lagi | Aman |
| Arsip akun | `canAccessPanel()` menolak akun arsip, login ditolak dengan pesan seragam, sesi berjalan menerima 403 | Aman |
| Login | Pesan galat seragam, `Timebox` dari Filament, tidak membuka open redirect (P26) | Aman, kecuali temuan 6 |
| APP_DEBUG | `false` di `.env` demo dan contoh. Compose production memaksa `APP_DEBUG=false` dan `APP_ENV=production` | Aman |
| TRUSTED_PROXIES | Kosong di LAN. Di production hanya subnet tetap compose (`172.30.80.0/24`). Hanya `X-Forwarded-For` dan `-Proto` yang dipercaya, bukan `Host` | Aman |
| Izin `.env` | `640 pikat:www-data`, dipasang read-only ke container, tidak ikut ke image (`.dockerignore`) maupun Git (`.gitignore`) | Aman |
| Port database | Compose demo dan production tidak membuka port PostgreSQL | Aman |
| Rahasia di repo | `.env`, CSV siswa, kredensial, dan `backups/` ada di `.gitignore` | Aman |

---

## Hasil audit dependensi

### composer audit

PHP dan Composer tidak terpasang di mesin pengaudit, dan akses Docker tidak tersedia. Jadi `composer audit` tidak bisa dijalankan apa adanya. Sebagai gantinya, `composer.lock` dicocokkan ke sumber data yang sama dengan yang dipakai `composer audit`, yaitu API advisory Packagist (`https://packagist.org/api/security-advisories/`). Pencocokannya dilakukan pada 2026-12-06 10.51 UTC.

```
Paket diperiksa : 162 (112 produksi, 50 dev)
Advisory dimuat : 210 entri untuk paket-paket tersebut
Cocok dengan versi terpasang : 0
```

Pencocok sudah diuji dengan versi lama sebagai kontrol positif. `filament/filament 5.5.0` terdeteksi terkena 13 advisory, dan `livewire/livewire 3.4.0` terkena 4. Versi kunci yang terpasang:

| Paket | Versi | Catatan |
|---|---|---|
| laravel/framework | v13.44.1 | tidak ada advisory yang berlaku |
| filament/filament | v5.12.2 | advisory terbaru (login mengungkap email, verifikasi email antre) diperbaiki di 5.12.1 |
| livewire/livewire | v4.4.10 | tidak ada advisory yang berlaku |
| symfony/http-foundation | v8.2.0 | tidak ada advisory yang berlaku |

Untuk keluaran resmi, jalankan di container:
```
docker compose exec app composer audit
```

### npm audit

Tidak berlaku. Repo tidak punya `package.json` atau `package-lock.json`. Aset Filament diterbitkan lewat `php artisan filament:assets`, dan CSS proyek ditulis langsung di `public/css/pikat.css`.

### Di luar cakupan

Kerentanan paket sistem operasi di image dasar (`php:8.4-apache`, `postgres:17-alpine`, `cloudflared`) tidak diperiksa. Gunakan pemindai image seperti `docker scout cves` atau `trivy image` di mesin yang punya akses Docker.

---

## Urutan perbaikan yang disarankan

1. Temuan 1 dan 4 sebelum data siswa sungguhan dipakai: pindah ke compose production + tunnel, lalu ganti sandi akun bawaan.
2. Temuan 2 dan 3: perubahan kecil (form login dan `config/livewire.php`) dengan dampak besar di lab.
3. Temuan 5: pemisahan role database, saat menyiapkan server production.
4. Temuan 6 dan 7: perlu keputusan pemilik soal kebijakan login.
5. Sisanya bisa dicicil.
