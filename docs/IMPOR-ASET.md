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
7. Periksa jenis lama yang dilaporkan tanpa unit. Jenis itu **tidak dihapus**. Bila terbuka untuk siswa, jenis itu masih tampil dengan 0 unit sampai ditutup lewat `pikat:izin-siswa` (bagian 5) atau aksi Tutup untuk siswa di menu Katalog.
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

Tambahkan `--status` untuk memindahkan juga unit antara `ready` dan `permanent_placement` mengikuti kolom `operational_status`. Status lain tidak pernah diubah. Laporannya berisi jumlah per tipe untuk tiap arah. Statusnya tidak diubah, dengan alasan di laporan, bila unitnya sedang dialokasikan ke transaksi, pernah diubah atau diverifikasi petugas, rusak, diarsipkan, atau berstatus lain.

Tanda perlu verifikasi hanya boleh naik. Unit yang sudah `ya` tetap `ya` walau berkas menulis `tidak`, dan dilaporkan sebagai "dibiarkan: butuh verifikasi manusia". Yang bisa melepasnya hanya tombol Verifikasi.

`--dry-run` menjalankan pembaruan yang sama lalu membatalkannya, jadi ringkasannya sama dengan eksekusi sungguhan pada data yang sama. Selama berjalan, aset yang bersangkutan terkunci sebentar. Opsi `--buat-*` yang masih kurang disebutkan di akhir.

Nomor inventaris tidak berubah walau kategorinya berubah. Pembatalan hanya lewat cadangan.

## 5. Izin siswa

Jenis baru dari impor, menu Katalog, dan menu Stok **tertutup untuk siswa** sampai dibuka. Membukanya lewat menu Katalog (saklar di formulir, atau aksi massal Buka/Tutup untuk siswa), atau sekaligus dari CSV:

```bash
docker compose exec -T -u www-data app php artisan pikat:izin-siswa - --dry-run < izin_siswa.csv
docker compose exec -T -u www-data app php artisan pikat:izin-siswa - < izin_siswa.csv
```

| Kolom | Isi |
|---|---|
| `kelompok` | Wajib. Untuk `pinjam`, disimpan sebagai nama kartu di katalog siswa. Satu jenis tidak boleh masuk dua kelompok. Untuk `minta`, hanya diperiksa bentuknya |
| `barang` | Wajib. Nama tipe bila `izin` = `pinjam`, nama bahan bila `minta` |
| `pabrikan`, `model`, `spesifikasi` | Kosong berarti semua. Beda huruf besar/kecil dan spasi dianggap sama |
| `izin` | `pinjam` atau `minta` |
| `maks_unit` | Kosong atau bilangan bulat mulai dari 1. Disimpan sebagai "Maksimal unit per siswa" (`pinjam`) atau "Maksimal per permintaan" (`minta`). **Kosong berarti tidak diubah**, jadi batas yang diatur Toolman tetap ada |
| `kelengkapan` | Per unit, misal `1 Adaptor; 1 Kabel USB`. `-` berarti tanpa kelengkapan. **Kosong berarti tidak diubah.** Hanya disimpan untuk `pinjam`. Dua baris yang cocok dengan jenis yang sama tidak boleh berbeda isinya |

- **Berkas ini menentukan seluruh katalog.** Yang cocok dibuka, semua jenis lain ditutup, termasuk yang dibuka manual lewat menu Katalog.
- Hanya jenis aktif yang dicocokkan. Jenis pinjaman tanpa unit aktif tetap ditutup walau cocok.
- Batas satu kelompok adalah angka terkecil di antara jenis yang terisi. Bila semuanya kosong, berlaku `PIKAT_MAKS_UNIT_PER_JENIS` (bawaan 5).
- Baris yang tidak cocok dengan apa pun adalah galat, dan satu galat membatalkan semuanya. Aman diulang.
- `PERINGATAN` menandai jenis yang terbuka tetapi belum ada unit yang bisa dipinjam, beserta sebabnya.
- `PERINGATAN: kelengkapan belum diisi` menyebut jenis terbuka yang kelengkapannya belum diatur. Jenis itu tetap bisa dipinjam, dan Toolman bisa mengetik kelengkapannya saat menyerahkan.
- Pinjaman dan permintaan yang sudah berjalan tetap diproses walau jenisnya ditutup.

> **Cocokkan kelengkapan dengan barang fisiknya sebelum dipakai di server sekolah.** Setelah diimpor, isinya wajib dikembalikan siswa. Di `izin_siswa.csv`, kabel USB tablet, adaptor laptop, dan "Unit utama" serta "Unit remote" LAN Tester masih usulan, belum diperiksa. PC Rakitan sengaja kosong karena belum disurvei. Bila berbeda, ubah CSV-nya dulu.

## 6. Langkah untuk server sekolah (dari v8 ke v9)

Jalankan berurutan. Baca laporan tiap `--dry-run` sebelum menjalankan yang sungguhan. CSV tidak disimpan di repo.

1. **Cadangkan**: `sh scripts/backup.sh`, lalu pastikan berkasnya tidak kosong. Setelah itu pasang versi baru.
2. **Rapikan aset dan status penempatannya.** Harus sebelum langkah 6, karena `--perbarui` melewati unit yang pindah dari jenis tertutup ke jenis terbuka. `--yakin` diperlukan bila sudah ada transaksi.

   ```bash
   docker compose exec -T -u www-data app php artisan pikat:impor-aset - --perbarui --status --buat-kategori --buat-tipe --yakin --dry-run < aset_sekolah_v9.csv
   docker compose exec -T -u www-data app php artisan pikat:impor-aset - --perbarui --status --buat-kategori --buat-tipe --yakin < aset_sekolah_v9.csv
   ```

3. **Tambahkan unit baru** dengan berkas yang sama, tanpa `--perbarui` dan `--status`:

   ```bash
   docker compose exec -T -u www-data app php artisan pikat:impor-aset - --buat-kategori --buat-tipe --yakin --dry-run < aset_sekolah_v9.csv
   docker compose exec -T -u www-data app php artisan pikat:impor-aset - --buat-kategori --buat-tipe --yakin < aset_sekolah_v9.csv
   ```

4. **Ganti ejaan merek** di menu Data > Pabrikan, aksi Ubah, menurut `merek_ganti_ejaan.csv`, misal `Mikrotik` menjadi `MikroTik`. Impor memakai ejaan yang sudah tercatat, jadi ejaannya tidak berganti sendiri. Nama barang ikut berubah otomatis. Pencocokan tidak membedakan huruf besar/kecil, jadi langkah ini boleh dilakukan kapan saja.
5. **Stok kabel dan konektor.**
   - Bila bahan lama **belum pernah** diimpor: impor `stok_siswa_v2.csv` dengan `pikat:impor-stok`.
   - Bila **sudah** pernah: jangan impor v2, karena rujukan barisnya sama dan semuanya akan dilewati. Lakukan di menu Stok:
     1. Tambah jenis bahan `Konektor RJ45`, satuan `pcs`, stok awal 0.
     2. Cari `Kabel UTP` tanpa merek dan spesifikasi. Pastikan saldonya 0, lalu Ubah (menu titik tiga): satuan `meter`, keterangan kemasan dikosongkan.
     3. Pada tiap jenis lama, buka menu titik tiga, pilih "Gabungkan ke jenis lain", dan isi `isi_per_satuan` dari `konversi_stok_v1_v2.csv`. Jenis lama diarsipkan otomatis.
     4. Penggabungan ditolak selama jenis lama masih punya permintaan yang belum selesai. Selesaikan dulu.
6. **Buka izin siswa** dengan `izin_siswa.csv` (bagian 5). Bila sudah pernah dijalankan sebelum versi P42, jalankan sekali lagi segera setelah memasang versi baru, supaya kelompok dan kelengkapannya terisi. Cocokkan kelengkapannya dengan barang fisik lebih dulu (catatan di bagian 5).
7. **Verifikasi unit.** Unit yang masih bertanda perlu verifikasi diperiksa satu per satu dengan tombol Verifikasi. Tidak ada perintah yang melepas tanda ini.

Hasil latihan di stack sementara, 25 Desember 2026, dari v8 (971 unit, 192 jenis) dengan stok lama tiruan menurut `konversi_stok_v1_v2.csv`:

| Yang diperiksa | Hasil |
|---|---|
| Langkah 2 | 729 unit diperbarui, 242 sudah sesuai, 2 belum pernah diimpor |
| Perpindahan status | 53 menjadi Tersedia (Obeng 20, PC Desktop 20, Tang Kombinasi 13), 5 PC Desktop menjadi Terpasang tetap |
| Langkah 3 | 2 unit baru: 1 monitor, 1 multitester |
| Stok | Kabel UTP 2.135 meter, Konektor RJ45 3.174 pcs |
| Unit Tersedia pada jenis yang terbuka | 196, 51 di antaranya perlu verifikasi (Wire Stripper 25, Obeng 20, LAN Tester 3, PC Desktop 3) |

Angka di server sekolah bisa berbeda bila ada unit yang sudah dipinjam atau diubah petugas. Alasannya ada di laporan.
