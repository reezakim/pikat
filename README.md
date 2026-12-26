<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/brand/pikat-logo-putih.svg">
    <img src="public/brand/pikat-logo.svg" alt="PIKAT" width="260">
  </picture>
</p>

<p align="center">
  <b>Peminjaman Inventaris dan Kelola Aset TKJ</b><br>
  Aplikasi web peminjaman alat untuk bengkel TKJ SMKN 1 Katapang.
</p>

<p align="center">
  <a href="https://pikat.reezakim.my.id"><b>Coba demo</b></a> ·
  <a href="#jalankan-sendiri">Jalankan sendiri</a> ·
  <a href="#dokumen">Dokumen</a>
</p>

<p align="center">
  <img src="docs/gambar/alur-pinjam.svg" alt="Alur peminjaman PIKAT: ajukan, setujui, serahkan, kembalikan, periksa" width="100%">
</p>

Siapa yang membawa router nomor 3, kapan kembalinya, dan adaptornya masih ada atau tidak? PIKAT mencatat jawabannya untuk setiap unit. Barang yang sudah kembali baru bisa dipinjam lagi setelah diperiksa Toolman.

## Tampilan

<p align="center">
  <img src="docs/gambar/meja-toolman.png" alt="Meja Toolman: antrean persetujuan, tambah waktu, dan barang yang sedang dipinjam" width="72%">
  <img src="docs/gambar/pinjaman-siswa.png" alt="Pinjaman saya di HP siswa: status pengajuan dan langkah berikutnya" width="22.5%">
</p>

<p align="center">Meja Toolman di laptop dan Pinjaman saya di HP siswa. Semua isinya data contoh.</p>

## Yang bisa dilakukan

| Peran | Tugasnya di PIKAT |
|---|---|
| **Siswa** | Meminjam alat, meminta barang habis pakai, meminta tambah waktu, dan melihat status pinjamannya |
| **Guru** | Meminjam seperti siswa, tanpa batas unit per kelompok dan tanpa sanksi, termasuk barang khusus Guru |
| **Toolman** | Menyetujui, memilih unit, menyerahkan, menerima kembali, memeriksa, serta mengelola aset, stok, serta akun siswa dan Guru |
| **Kaprog** | Melihat ringkasan, menindaklanjuti kerusakan, dan meminjam seperti Guru |
| **Admin** | Semua wewenang Toolman, ditambah akun semua peran |

Yang dijaga di server, bukan hanya di tampilan:

- **Satu unit, satu peminjam.** Unit yang sama tidak bisa masuk ke dua pinjaman aktif.
- **Kelengkapan ikut dicatat.** Adaptor dan kabel dicek satu per satu saat barang kembali.
- **Stok tidak pernah minus**, dan setiap perubahannya punya catatan yang tidak bisa diubah.
- **Ada jejaknya.** Serah-terima, pengembalian, sanksi, dan perubahan akun masuk log audit.

Aturan lengkapnya ada di [BUSINESS-RULES](docs/BUSINESS-RULES.md).

## Jalankan sendiri

Butuh Docker dengan plugin Compose dan bash (Linux, macOS, atau Git Bash).

```bash
git clone https://github.com/reezakim/pikat.git && cd pikat
bin/siapkan-env demo                      # jawab "t" untuk pertanyaan Cloudflare
docker compose up -d --build --wait
docker compose exec app php artisan db:seed
```

Buka http://localhost:8080. Perintah terakhir mencetak kata sandi akun `siswa`, `guru`, `toolman`, `kaprog`, dan `admin` satu kali, jadi simpan dulu.

Untuk server sungguhan, impor data, dan cadangan, ikuti [panduan pengoperasian](docs/PENGOPERASIAN.md).

## Dibangun dengan

PHP 8.4, Laravel 13, Filament 5, Livewire 4, PostgreSQL 17, dan Docker Compose. Notifikasi real time memakai Laravel Reverb dan bersifat opsional. Notifikasi HP memakai Web Push, juga opsional. Akses dari internet lewat Cloudflare Tunnel. Tes memakai Pest.

| Folder | Isi |
|---|---|
| `app/Services` | Aturan bisnis: peminjaman, stok, sanksi, tindak lanjut |
| `app/Policies` | Izin per peran |
| `app/Filament` | Layar petugas (`Admin`) dan layar siswa (`Student`) |
| `app/Console/Commands` | Perintah `pikat:...` untuk impor, pemeriksaan, dan demo |
| `docker`, `scripts`, `bin` | Container, cadangan, pemulihan, dan penyiapan `.env` |
| `tests/Feature` | Tes otomatis |

## Tes

```bash
docker compose exec app php artisan test
docker compose exec app chown -R www-data:www-data storage/logs
```

Baris kedua perlu karena tes berjalan sebagai root. Tanpa itu, aplikasi tidak bisa menulis log sampai besok.

Tes butuh build lokal, bukan image production. Tes selalu memakai database `pikat_test` dan menolak berjalan di database lain.

## Dokumen

| Mau apa | Baca |
|---|---|
| Memasang di server, impor data, cadangan | [PENGOPERASIAN](docs/PENGOPERASIAN.md) |
| Merawat server dan mengatasi masalah | [RUNBOOK](docs/RUNBOOK.md) |
| Mengimpor aset atau akun siswa | [IMPOR-ASET](docs/IMPOR-ASET.md), [IMPOR-SISWA](docs/IMPOR-SISWA.md) |
| Pindah server atau memakai jaringan lokal | [RESTORE-LINUX](docs/RESTORE-LINUX.md), [JARINGAN-LOKAL](docs/JARINGAN-LOKAL.md) |
| Memahami kebutuhan dan struktur data | [SRS](docs/SRS.md), [ERD](docs/ERD.md) |
| Tahu alasan di balik sebuah keputusan | [DECISIONS](docs/DECISIONS.md) |

## Keamanan

- Jangan commit `.env`, CSV siswa, kredensial, isi `backups/`, atau `storage/app`. Cadangan memuat hash kata sandi dan foto siswa.
- Pakai `APP_KEY` dan `DB_PASSWORD` baru untuk setiap instalasi.
- Foto profil hanya bisa dibuka lewat rute berizin. Foto barang bersifat publik, jadi jangan mengunggah foto yang memuat orang.
- Katalog menampilkan nama, kelas, dan waktu kembali peminjam ke siswa lain. Matikan dengan `PIKAT_SHOW_BORROWER=false`.
- Port yang dibuka Docker melewati aturan ufw.
- Menemukan celah? Laporkan secara privat lewat [halaman Security](https://github.com/reezakim/pikat/security/advisories/new), bukan issue publik.

## Pembuat dan lisensi

Dibuat oleh [Reza Hakim Arafah](https://github.com/reezakim), alumni TKJ SMKN 1 Katapang.

Belum ada lisensi, jadi hak cipta kodenya masih sepenuhnya milik pembuat. Font Plus Jakarta Sans memakai [lisensi OFL](public/fonts/OFL-LICENSE.txt). Logo sekolah dan jurusan adalah milik pemiliknya masing-masing.
