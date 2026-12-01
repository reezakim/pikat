# Panduan impor akun siswa

Untuk operator server. Impor membuat akun siswa baru dari CSV. Akun yang sudah ada tidak diubah, termasuk kata sandinya. Peran lain (Toolman, Kaprog, Admin) tetap dibuat lewat menu Pengguna.

## 1. Siapkan CSV

Baris pertama berisi judul kolom:

| Kolom | Wajib | Isi |
|---|---|---|
| `nama_lengkap` | ya | Nama seperti di data resmi sekolah |
| `kelas` | ya | Maksimal 50 karakter |
| `nis` | tidak | Angka saja, maksimal 20 digit |

```
nama_lengkap,kelas,nis
<NAMA SISWA>,<KELAS>,<NIS>
<NAMA SISWA LAIN>,<KELAS>,
```

- Pemisah koma atau titik koma dikenali otomatis. Nama yang memuat pemisah harus diapit tanda kutip ganda.
- Baris kosong dilewati. Kolom lain, misalnya nomor urut, harus dihapus.
- Yang dirapikan hanya spasi di ujung dan spasi ganda. Huruf besar/kecil dan ejaan disimpan apa adanya.
- **Tulis kelas seperti `XI TKJ 1`** (atau `11 TKJ 1`), supaya masuk filter dan urutan kelas di menu Pengguna. Kelas yang tidak terbaca tetap diimpor, lalu ditandai "Kelas belum rapi".
- **Kelas harus seragam.** Dua ejaan untuk kelas yang sama menjadi dua kelas berbeda. Pakai ejaan yang sudah ada di menu Pengguna.

**Isi NIS bila ada.** Nama pengguna siswa adalah NIS-nya. Tanpa NIS, nama pengguna dibuat dari nama, dan siswa hanya dikenali dari nama dan kelas: bila salah satunya berubah di aplikasi, impor ulang akan membuat akun kedua.

## 2. Simpan dari Excel

1. Sebelum mengisi NIS, pilih kolomnya lalu ubah format sel menjadi **Text**. Format biasa membuang angka nol di depan dan mengubah angka panjang menjadi bentuk seperti `1,2E+10`. Mengubah format setelah angkanya rusak tidak mengembalikannya, jadi isi ulang dari sumber.
2. Simpan lewat **Save As**, pilih **CSV UTF-8 (Comma delimited) (*.csv)**, dengan nama `siswa.csv`.
3. Jangan membuka lalu menyimpan ulang CSV itu di Excel, karena NIS-nya rusak lagi. Periksa dengan penyunting teks.

## 3. Periksa tanpa menulis (dry-run)

Salin `siswa.csv` ke server, lalu dari direktori aplikasi jalankan:

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-siswa - --dry-run < siswa.csv
```

Tiap baris ditampilkan sebagai `baru` (dengan nama pengguna yang akan dibuat), `sudah ada`, atau `GALAT`. Nomor baris mengikuti berkas, dan judul kolom adalah baris 1. Baca seluruh pratinjau, terutama baris `sudah ada` dan nama pengguna berakhiran angka.

## 4. Impor sungguhan

```bash
umask 077
docker compose exec -T -u www-data app php artisan pikat:impor-siswa - < siswa.csv > kredensial.csv
```

- `umask 077` membuat `kredensial.csv` hanya bisa dibaca akun Anda.
- Laporan tampil di layar. Kredensial (nama, kelas, nama pengguna, kata sandi awal) hanya masuk ke `kredensial.csv`.
- **Kata sandi awal dicetak sekali.** Bila `kredensial.csv` hilang, setel ulang kata sandi siswa lewat menu Pengguna. Impor ulang tidak mencetaknya lagi dan akan mengganti `kredensial.csv` lama dengan berkas kosong, jadi amankan dulu berkasnya.
- Di Excel, buka `kredensial.csv` lewat **Data > From Text/CSV** dengan semua kolom sebagai **Text**, supaya nol di depan nama pengguna tidak hilang.
- Nama atau kelas yang diawali `=`, `+`, `-`, atau `@` ditampilkan dengan petik di depan, hanya di `kredensial.csv`.

Bagikan kredensial ke tiap siswa secara terpisah, jangan di grup. Saat pertama masuk, siswa wajib mengganti kata sandi sebelum menu lain terbuka.

## 5. Bila ada galat

Satu galat membatalkan seluruh impor. Perbaiki di berkas sumber, simpan ulang, lalu ulangi dry-run.

| Pesan | Yang dilakukan |
|---|---|
| nama kosong, kelas kosong | Lengkapi barisnya |
| NIS hanya boleh berisi angka, NIS lebih dari 20 digit | Periksa format Text di Excel (bagian 2) |
| NIS ganda di berkas | Cocokkan kedua baris dengan data resmi |
| NIS sudah dipakai akun lain di database | Ada akun ber-NIS sama dengan nama berbeda. Periksa di menu Pengguna |
| nama pengguna (NIS) sudah dipakai akun lain | Ada akun lain dengan nama pengguna itu. Periksa di menu Pengguna |
| sudah ada akun ... tanpa NIS | Bila orangnya sama, isi NIS di akun itu. Bila berbeda, bedakan dulu datanya |
| nama dan kelas sama dengan baris lain tanpa pembeda | Isi NIS di baris itu |
| ada beberapa akun dengan nama dan kelas ini | Isi NIS di baris itu |
| nama pengguna tidak bisa dibuat dari nama ini | Isi NIS |
| jumlah kolom melebihi judul | Apit nama yang memuat pemisah dengan tanda kutip ganda |
| ada baris baru di dalam isian | Cari tanda kutip ganda yang tidak ditutup |
| Berkas bukan UTF-8 | Simpan ulang sebagai CSV UTF-8 |
| Kolom tidak dikenal, Kolom wajib tidak ada | Samakan judul kolom dengan bagian 1 |
| Database menolak impor | Ada akun yang dibuat bersamaan. Ulangi dry-run |

Impor aman diulang dengan berkas yang sama: akun yang sudah ada dilewati.

## 6. Setelah selesai

Kedua berkas memuat data pribadi siswa dan kata sandi awal.

1. Pastikan kredensial sudah dibagikan.
2. Hapus di server: `shred -u siswa.csv kredensial.csv`
3. Hapus juga salinannya di laptop, flashdisk, folder unduhan, Recycle Bin, dan pesan.
