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
  - **Menunggu pemeriksaan** → tombol "Periksa". Satu baris per transaksi; bila unitnya lebih dari satu, tombol utamanya "Periksa sekaligus" dan "Periksa" memilih satu unit, misalnya yang rusak. Angka di judul tetap jumlah unit.
- Satu tampilan baris untuk semua antrean, tata letaknya mengikuti lebar kotak antrean: foto orangnya (atau gambar barang pertama yang berlaku di baris itu), nama siswa, kelas, dan nomor transaksi; lalu satu baris per barang ("3x Switch DGS-1100-08 D-Link", nomor unit diringkas), paling banyak 3 lalu "+2 barang lain"; lalu waktu kembali. Tombolnya selalu utuh.
- Hanya antrean yang ada isinya yang tampil sebagai kotak. Yang kosong menjadi satu baris: "Kosong: Pemeriksaan, Sanksi", dan kembali menjadi kotak sendiri saat ada isinya.
- Kiri: orangnya sedang menunggu. Kanan (di HP: paling bawah): **Stok menipis** dan **Perlu verifikasi**, bisa dikerjakan saat sepi. Unit yang bisa langsung dipinjam siswa setelah diverifikasi tampil lebih dulu: "Perlu verifikasi (156), 48 teratas untuk siswa".
- Pencarian dibaca per kata: "Switch DGS-1100-08" atau "Budi switch".
- Statusnya adalah judul antreannya, jadi tidak diulang di tiap baris. Yang terlambat merah, dengan ikon dan kata "Terlambat".

### 2. Layar serah-terima / periksa
- Ringkasan di atas: siapa, apa, kapan tenggat.
- Ringkasan hanya menyebut kelompok dan jumlah. Nomor unitnya cukup sekali, di daftar di bawahnya.
- Tinjau: satu bagian lipat per kelompok, "Dipilih 3 dari 5 yang diminta, 8 unit siap". Hanya yang pertama terbuka.
- Isinya daftar centang unit yang siap (nama hanya bila mereknya campur, kondisi hanya bila bukan Baik), dan "Tidak bisa dipinjamkan (N)" yang tertutup dan dikelompokkan menurut alasannya: "Rusak berat", "Terpasang tetap".
- Boleh memilih kurang dari yang diminta. Kelompok tanpa pilihan ditolak, kecuali "Tidak diberikan" dicentang.
- Unit tidak pernah tercentang sendiri saat jendela dibuka. "Pilihkan N unit" mencentangnya atas permintaan Toolman.
- Serahkan: unit yang punya kelengkapan mendapat bagian sendiri berisi jumlahnya, "1 dari 1". Unit lain diringkas di satu daftar dengan keterangan "Kelengkapan belum diatur" atau "Tanpa kelengkapan". Kelengkapan lain ditambah lewat "Tambah kelengkapan".
- Terima kembali: satu bagian per unit, centang kelengkapannya kosong dari awal, dengan tombol "Semua lengkap". Yang tidak dicentang wajib dipilih "Belum kembali" atau "Rusak". Kondisi yang sudah terlihat ditulis lewat "Tambah catatan" dan tampil di Periksa.
- Menunggu pemeriksaan: unit yang tertahan berlencana "Adaptor belum kembali: PIKAT-PERA-063", dan tombolnya "Kelengkapan". Periksa dan Periksa sekaligus menyebut yang tertahan.
- Selesaikan kelengkapan: "Terima susulan", "Tutup tanpa kelengkapan", dan "Rusak, laporkan ke Kaprog". Yang ketiga hanya muncul bila semua yang dicentang rusak. Isiannya: dugaan penyebab tanpa pilihan awal, keterangan siswa, dan catatan kerusakan yang sudah terisi dari Terima kembali.
- Halaman Tindak lanjut menampilkan "Yang rusak", "Dugaan penyebab", dan "Keterangan siswa".
- "Foto kerusakan (opsional)" ada di "Rusak, laporkan ke Kaprog" dan di Periksa dengan hasil rusak. Bantuannya: "Foto barangnya saja, jangan wajah siswa." Di Tindak lanjut tampil sebagai gambar kecil yang membuka ukuran penuh. Tanpa foto, barisnya tidak tampil. Tidak pernah tampil di layar siswa.
- Formulir Aset menanyakan "Unit remote yang rusak, sudah ada penggantinya?" saat kondisinya diubah menjadi Baik atau Kurang baik.
- Periksa sekaligus: unit yang diterima dengan catatan tidak tercentang dari awal.
- Tombol utama menempel di bawah, terlihat tanpa menggulir. Hasil tampil sebagai pesan berhasil yang jelas.

### 3. Katalog siswa
- Pencarian + filter kategori.
- Satu kartu per kelompok barang: nama kelompok, "Tersedia N dari M unit", rincian merek dan model bisa dibuka.
- Tombol "Pinjam", lalu tombol kurang dan tambah untuk jumlahnya, keranjang kecil, lalu formulir singkat (tujuan, tenggat yang diminta).
- Kartu dan jendela Ajukan menyebut "Termasuk: 1 Adaptor. Wajib kembali lengkap." Bila berbeda dalam satu kelompok: "Kelengkapan mengikuti unit yang diberikan."

### 4. Pinjaman saya
Siswa langsung tahu ada apa, barang mana, dan harus melakukan apa.

**Kotak penahanan** (juga di Katalog): judul berupa perintah atau keadaan, lalu satu baris penjelasan. Hitung mundur hanya saat sanksi berjalan.

| Keadaan | Judul |
|---|---|
| Lewat tenggat | "Kembalikan Laptop ACER sekarang" atau "Kembalikan 3 unit sekarang" |
| Kelengkapan belum kembali | "Bawa 2 barang ini ke Toolman" |
| Semua kelengkapannya rusak | "Temui Toolman, 1 kelengkapan rusak" |
| Sanksi berjalan | "Belum bisa pinjam atau minta" |
| Sanksi menunggu | "Sanksi 24 jam menunggu" |

- Kelengkapan: satu kartu masing-masing berisi ikon, "1 Adaptor", nama barang, dan nomor unit. Yang rusak berlencana "Rusak" dan tidak dihitung di "Bawa ...". Lebih dari 4: sisanya di "Lihat 3 lainnya".
- Penutupnya bergembok: "Belum bisa pinjam atau minta sampai ini beres."

**Kartu pinjaman yang berjalan**, dari atas ke bawah:
1. Nama barang dan nomor transaksi.
2. Satu kotak status (`App\Support\StatusSiswa`), misalnya "Kembalikan sebelum 15.00" / "Hari ini, 26 Des, ke Toolman. Bawa 3 adaptornya juga." Bila bukan hari ini, harinya disebut. Urutan bila beberapa berlaku: terlambat, unit belum kembali, kelengkapan kurang, tindak lanjut, status biasa.
3. Bilah kemajuan: Diajukan → Disetujui → Dipinjam → Dikembalikan → Selesai, dengan nama langkah sekarang dan "Langkah 4 dari 5". Pembaca layar mendapat semua langkah. "Disetujui 3 dari 5 unit" ada di bawahnya.
4. Daftar unit (`App\Support\UnitSiswa`): nama, nomor, dan satu lencana. Yang bermasalah paling atas, dan yang sejenis dengan keadaan sama digabung.
5. Kerusakan dan pesan Kaprog, tidak pernah dilipat. Lalu tombol "Ajukan tambah waktu".
6. "Lihat rincian", tertutup dari awal: tujuan, waktu kembali, kelengkapan, dan tambah waktu.

| Lencana unit | Artinya |
|---|---|
| Belum kembali | Unit lain di transaksi itu sudah kembali |
| Adaptor belum | Unitnya kembali, adaptornya belum |
| Adaptor rusak | Adaptornya kembali rusak |
| Rusak | Unitnya sedang ditindaklanjuti |
| Unit remote rusak | Kelengkapannya sudah dilaporkan ke Kaprog. Merah selama ditangani, abu-abu setelah selesai |
| 3 adaptor | Sedang dipegang bersama unitnya |
| Lengkap | Kembali lengkap |
| Tanpa adaptor | Diserahkan tanpa adaptor, jadi tidak ditagih |
| Ditutup Toolman | Kekurangannya ditutup Toolman |

- Selesai, ditolak, dan dibatalkan: satu baris yang bisa dibuka, tanpa bilah kemajuan. Alasan ditolak, kerusakan, dan pesan Kaprog tetap di luar lipatan.
- Ikon kelengkapan dipilih dari namanya di `App\Support\Kelengkapan::ikon()`: petir untuk adaptor, tautan untuk kabel, sinyal untuk unit utama dan remote, keping puzzle untuk lainnya.
- Jangan menulis "hilang" sebelum Toolman menutup kasusnya.
- Kelengkapan yang sudah dilaporkan: "Unit remote LAN Tester rusak. Sudah dilaporkan ke Kaprog." Dugaan penyebab, keterangan siswa, dan catatan petugas tidak pernah tampil di sini.

### Kaprog (hanya-baca)
Empat angka: aset tersedia, sedang dipinjam, menunggu pemeriksaan, perlu tindak lanjut. Tanpa tombol aksi.

## Tabel petugas (Pengajuan, Katalog, Aset, Stok, Tindak Lanjut)

- Tanpa gulir menyamping di laptop. Di HP tiap baris menjadi satu blok berlabel, dan tautan aksinya setinggi 44 px.
- Kolom yang mengulang kolom lain disembunyikan, tetapi tetap ada di pemilih kolom: Jenis di Pengajuan; Tipe, Pabrikan, dan Model di Katalog; ditambah Spesifikasi dan Bisa dipinjam di Aset.
- Rincian Pengajuan: satu tabel per kelompok berisi unit, status, kelengkapan, diterima, diperiksa, dan catatan. Kolom yang seluruhnya kosong tidak tampil. Unit yang tidak diberikan cukup satu baris: "2 unit tidak diberikan". Riwayat kerusakan ada di bawah unitnya.

## Nama dan nomor ringkas

- Nama jenis: "Switch DGS-1100-08 D-Link". Bagian "Tanpa model" dan "Tanpa pabrikan" tidak ditulis. Dua jenis yang namanya kembar di satu daftar diberi spesifikasinya.
- Nomor unit: "PIKAT-PERA-063–065, 070". Nomor yang bentuknya tidak dikenali ditulis utuh.
- Berlaku di semua layar kecuali menu Katalog dan Aset. Sumbernya satu: `App\Support\Ringkas`.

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

**Kelengkapan** (`borrowing_components.verification_status`):

| Kode | Tampil |
|---|---|
| `pending` | Hanya jumlah dan namanya, misal "1 Adaptor" |
| `matched` | Kembali lengkap |
| `pending_verification` | Belum kembali, perlu dicek |
| `damaged` | Rusak, perlu dicek |
| `missing_confirmed` | Ditutup tanpa kelengkapan |
| `damaged_confirmed` | Rusak, dilaporkan ke Kaprog |

Jangan pernah menampilkan "hilang".

## Pesan galat yang baik (contoh)

- "Unit ini tidak bisa dipinjam: kondisinya rusak berat."
- "Unit ini terpasang tetap di R. Administrasi Server."
- "Alasan penolakan wajib diisi supaya siswa tahu langkah berikutnya."
- "Unit ini baru saja dialokasikan ke pengajuan lain. Pilih unit lain."

## Cara menerapkan di Filament

- Label enum lewat kontrak label/warna/ikon bawaan Filament (cek dokumentasi versi yang terpasang).
- Meja Toolman: halaman kustom dengan empat widget tabel. Tombol aksi sebagai action pada baris.
- Pengelompokan navigasi: Operasional (Meja Toolman, Pengajuan), Barang (Katalog, Aset, Stok), Laporan, Admin (Pengguna), Data acuan (Kategori, Tipe, Lokasi, Pabrikan; terlipat).
- Tema: warna utama + logo sekolah. Jangan menulis CSS kustom yang berat.
- Setelah selesai, periksa tampilan pada lebar ponsel.
