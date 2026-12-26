# PIKAT — UI Brief (mudah untuk Toolman)

Tujuan: Toolman menyelesaikan pekerjaan harian dengan sedikit klik dan tanpa istilah teknis. Pengelola (Kaprog) melihat ringkasan dalam beberapa detik. Siswa mengajukan pinjam tanpa dilatih.

## Prinsip

1. **Alur kerja, bukan menu.** Layar awal Toolman menampilkan pekerjaan yang menunggu, bukan daftar tabel.
2. **Satu tombol utama per layar.** Setujui, Serahkan, Terima kembali, Selesai periksa. Hindari formulir panjang. Konfirmasi hanya untuk tindakan yang tidak mudah dibatalkan.
3. **Bahasa sehari-hari.** Nilai enum tidak pernah tampil mentah. Gunakan label di bawah.
4. **Status = teks + ikon + warna.** Jangan hanya warna.
5. **Pencarian ada di mana-mana.** Satu kolom pencarian besar: nama siswa, nomor inventaris, nama barang.
6. **Ramah ponsel.** Toolman memakai HP di lab. Tombol besar, tabel tidak memaksa gulir horizontal untuk kolom penting.
7. **Keadaan kosong dan galat itu bagian dari desain.** Setiap daftar kosong menjelaskan apa yang bisa dilakukan. Setiap penolakan menjelaskan alasannya dalam kalimat biasa.
8. **Jangan menghias terlalu banyak.** Warna utama dan logo sekolah, sisanya bawaan Filament yang rapi.

## Layar prioritas (hanya tiga yang dipoles di versi demo)

### 1. Meja Toolman (halaman awal peran Toolman)
- Kolom pencarian besar di atas.
- Empat antrean, masing-masing dengan jumlah dan tombol aksi di barisnya:
  - **Menunggu persetujuan** → tombol "Tinjau"
  - **Siap diambil** → tombol "Serahkan"
  - **Sedang dipinjam** (urut tenggat terdekat, tampilkan tenggat) → tombol "Terima kembali"
  - **Menunggu pemeriksaan** → tombol "Periksa"
- Setiap baris: nama siswa + kelas, barang, tenggat, label status.

### 2. Layar serah-terima / periksa
- Ringkasan di atas: siapa, apa, kapan tenggat.
- Pilih unit (hanya yang layak, unit tidak layak tampil abu-abu dengan alasannya: "Rusak berat", "Terpasang tetap").
- Satu daftar centang per kelompok, "pilih sampai N unit". Boleh memilih kurang dari yang diminta.
- Satu tombol besar di bawah. Hasil tampil sebagai pesan berhasil yang jelas.

### 3. Katalog siswa
- Pencarian + filter kategori.
- Satu kartu per kelompok barang: nama kelompok, "Tersedia N dari M unit", rincian merek dan model bisa dibuka.
- Tombol "Pinjam", lalu tombol kurang dan tambah untuk jumlahnya, keranjang kecil, lalu formulir singkat (tujuan, tenggat yang diminta).
- Halaman "Pinjaman saya" dengan lini masa: Diajukan → Disetujui → Dipinjam → Dikembalikan → Selesai.

### Kaprog (hanya-baca)
Empat angka: aset tersedia, sedang dipinjam, menunggu pemeriksaan, perlu tindak lanjut. Tanpa tombol aksi.

## Peta label (wajib dipakai)

**Status transaksi**

| Nilai | Tampil |
|---|---|
| `pending_approval` | Menunggu persetujuan |
| `approved` | Disetujui, siap diambil |
| `rejected` | Ditolak |
| `active` | Sedang dipinjam |
| `return_received` | Diterima, belum diperiksa |
| `inspection_pending` | Menunggu pemeriksaan |
| `follow_up` | Perlu tindak lanjut |
| `completed` | Selesai |
| `cancelled` | Dibatalkan |

**Status aset (operasional)**

| Nilai | Tampil |
|---|---|
| `ready` | Tersedia |
| `borrowed` | Sedang dipinjam |
| `pending_inspection` | Menunggu pemeriksaan |
| `charging` | Sedang diisi daya |
| `maintenance` | Dalam perbaikan |
| `unusable` | Tidak dapat dipakai |
| `permanent_placement` | Terpasang tetap, tidak dipinjamkan |

**Kondisi fisik**

| Nilai | Tampil |
|---|---|
| `good` | Baik |
| `fair` | Kurang baik |
| `damaged` | Rusak berat |
| `unknown` | Belum diperiksa |

**Komponen (setelah versi demo):** `pending_verification` tampil "Komponen belum ditemukan, perlu dicek". Jangan pernah menampilkan "hilang" sebelum dikonfirmasi.

## Pesan galat yang baik (contoh)

- "Unit ini tidak bisa dipinjam: kondisinya rusak berat."
- "Unit ini terpasang tetap di R. Administrasi Server."
- "Alasan penolakan wajib diisi supaya siswa tahu langkah berikutnya."
- "Unit ini baru saja dialokasikan ke pengajuan lain. Pilih unit lain."

## Cara menerapkan di Filament

- Label enum lewat kontrak label/warna/ikon bawaan Filament (cek dokumentasi versi yang terpasang).
- Meja Toolman: halaman kustom dengan empat widget tabel. Tombol aksi sebagai action pada baris.
- Pengelompokan navigasi: Operasional (Meja Toolman, Pengajuan), Data (Katalog, Aset), Admin (Pengguna).
- Tema: warna utama + logo sekolah. Jangan menulis CSS kustom yang berat.
- Setelah selesai, periksa tampilan pada lebar ponsel.
