# Panduan impor aset

Untuk operator server. Impor membuat aset dari CSV UTF-8. Aset yang sudah ada tidak diubah, kecuali dengan `--perbarui` (bagian 4).

## 1. Kolom

Semua judul wajib ada. Berkas lama yang memakai `catalog_name` ditolak.

| Kolom | Wajib diisi | Isi |
|---|---|---|
| `inventory_number` | tidak | Kosong berarti dibuatkan `PIKAT-<KODE>-<urut>`. Atur kode di menu Kategori sebelum impor bila tidak ingin ditentukan otomatis |
| `category` | ya | Ditulis persis seperti di menu Kategori |
| `tipe` | ya | Jenis barang tanpa merek dan model, misal `Access Point`. Berada di bawah kategori pada baris yang sama |
| `manufacturer` | tidak | Hanya merek, misal `TP-Link`. Beda huruf besar/kecil dianggap sama |
| `model` | tidak | Misal `EAP110` |
| `specification` | tidak | Keterangan lain |
| `year_acquired` | tidak | Sesuai sumber |
| `location` | ya | Lengkap, `Induk > Anak` |
| `serial_number` | harus kosong | |
| `condition_status` | ya | `good`, `fair`, atau `damaged` |
| `operational_status` | ya | `ready`, `permanent_placement`, atau `unusable`. `damaged` tidak boleh `ready` |
| `source_reference` | ya | Rujukan baris sumber |
| `notes` | tidak | Disimpan apa adanya |
| `perlu_verifikasi` | ya | `ya` atau `tidak` |
| `unit_ke` | ya | Urutan unit di baris sumbernya, mulai dari 1 |

Contoh, dengan data karangan:

```
inventory_number,category,tipe,manufacturer,model,specification,year_acquired,location,serial_number,condition_status,operational_status,source_reference,notes,perlu_verifikasi,unit_ke
,Perangkat Jaringan,Access Point,TP-Link,EAP110,Indoor,2024,Area Contoh > Ruang Contoh,,good,ready,"Ruang Contoh, No. 1",,tidak,1
,Perangkat Jaringan,Access Point,,,,2024,Area Contoh > Ruang Contoh,,good,ready,"Ruang Contoh, No. 2",,tidak,1
,Mebel,Kursi,,,,2020,Area Contoh > Ruang Contoh,,good,permanent_placement,"Ruang Contoh, No. 3",,tidak,1
```

- Nama barang dibentuk otomatis: `Tipe - Model - Pabrikan`. Baris pertama menjadi `Access Point - EAP110 - TP-Link`.
- Baris kedua ditandai perlu verifikasi walau tertulis `tidak`, karena pabrikan dan modelnya kosong. Unitnya masuk antrean Toolman dan tidak tampil ke siswa.
- Baris ketiga tidak ditandai, karena Kursi bukan tipe teknis. Tipe nonteknis: kursi, meja, rak, lemari, dan papan tulis, termasuk yang diawali kata itu.
- Jenis yang sama dikenali dari tipe, pabrikan, model, dan spesifikasi, tanpa beda huruf besar/kecil dan spasi. Dalam satu berkas, ejaan pertama yang dipakai.

## 2. Periksa tanpa menulis

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-aset - --dry-run < aset.csv
```

Baca nomor, kode, dan daftar kategori, lokasi, tipe, dan merek yang akan dibuat. Salah ketik biasanya terlihat di daftar itu. Baris `PERINGATAN` menandai pabrikan yang memuat kode model atau pabrikan ganda di data master.

## 3. Impor

```bash
docker compose exec -T -u www-data app php artisan pikat:impor-aset - --buat-kategori --buat-tipe < aset.csv
```

- `--buat-kategori` membuat kategori, lokasi, dan merek yang belum ada. `--buat-tipe` membuat tipe. Tanpa keduanya, impor ditolak bila ada yang belum ada.
- Satu galat membatalkan semuanya. Aman diulang: tiap `source_reference` + `unit_ke` hanya dibuat sekali.
- Di luar produksi tambahkan `--izinkan-non-produksi`. Bila sudah ada transaksi, cadangkan dulu lalu tambahkan `--yakin`.

## 4. Memperbarui aset yang sudah diimpor

Untuk data yang diimpor dengan struktur lama. Unit dicocokkan lewat `source_reference` + `unit_ke`, jadi isi keduanya **persis sama** dengan impor pertama. Yang diubah hanya tipe, model, pabrikan, spesifikasi, kategori, dan tanda verifikasi.

1. Cadangkan: `sh scripts/backup.sh`, lalu pastikan berkasnya tidak kosong.
2. Jalankan migrasi: `docker compose exec -u www-data app php artisan migrate`.
3. Siapkan CSV lengkap dengan kolom di bagian 1.
4. Periksa, dan baca alasan tiap baris yang dilewati:

   ```bash
   docker compose exec -T -u www-data app php artisan pikat:impor-aset - --perbarui --dry-run < aset.csv
   ```

5. Jalankan:

   ```bash
   docker compose exec -T -u www-data app php artisan pikat:impor-aset - --perbarui --buat-kategori --buat-tipe < aset.csv
   ```

6. Ulangi langkah 4. Semua baris harus `sudah sesuai` atau `dilewati`.
7. Periksa jenis lama yang dilaporkan tanpa unit. Jenis itu **tidak dihapus dan masih tampil di katalog siswa dengan 0 unit**, sampai dimatikan di menu Katalog (Aktif).
8. Pasang ulang foto untuk jenis baru. Foto jenis lama tidak ikut pindah.

Yang dilewati dan dilaporkan:

| Alasan | Yang dilakukan |
|---|---|
| belum pernah diimpor | Tambahkan lewat impor biasa |
| pernah diubah atau diverifikasi petugas | Ubah lewat menu Aset |
| punya riwayat peminjaman | Ubah lewat menu Aset setelah selesai |
| jenis lamanya sedang diajukan siswa | Putuskan pengajuannya, lalu ulangi |
| sudah diarsipkan | Biarkan |
| status operasionalnya bukan dari impor | Selesaikan perbaikan atau peminjamannya |
| jenis lamanya tidak dipinjamkan, jenis tujuannya dipinjamkan | Samakan di menu Katalog |

Tanda perlu verifikasi hanya boleh naik. Unit yang sudah `ya` tetap `ya` walau berkas menulis `tidak`, dan dilaporkan sebagai "dibiarkan: butuh verifikasi manusia". Yang bisa melepasnya hanya tombol Verifikasi.

`--dry-run` menjalankan pembaruan yang sama lalu membatalkannya, jadi ringkasannya sama dengan eksekusi sungguhan pada data yang sama. Selama berjalan, aset yang bersangkutan terkunci sebentar. Opsi `--buat-*` yang masih kurang disebutkan di akhir.

Nomor inventaris tidak berubah walau kategorinya berubah. Pembatalan hanya lewat cadangan.
