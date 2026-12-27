# Panduan Fakta PIKAT

Bahan mentah untuk buku panduan pengguna. Isinya hanya yang ada di kode pada commit `a80b708`. Teks dalam tanda kutip ditulis persis seperti di kode. Bila kode berubah, dokumen ini harus diperiksa ulang.

Catatan umum:
- Nama yang tampil di layar (logo kiri atas) adalah `PIKAT`. Teks di bawah form login: "Pusat Inventaris dan Kontrol Aset TKJ". Sumber: `app/Providers/Filament/PikatPanelProvider.php`, `resources/views/filament/partials/merek.blade.php`, `resources/views/filament/partials/kaki-login.blade.php`.
- Semua waktu ditampilkan dalam WIB (`Asia/Jakarta`). Format pendek: `Sen, 5 Des 2026 13.00 WIB`. Format lengkap: `Senin, 5 Des 2026 pukul 13.00 WIB`. Hitung mundur: `JJ:MM:DD`. Sumber: `app/Support/Waktu.php`, `config/pikat.php`.
- Mode gelap dimatikan. Pencarian global dimatikan. Sumber: `PikatPanelProvider.php`.
- Admin memiliki semua kemampuan Toolman di bawah ini (aturan `isOperator()` = Toolman atau Admin). Sumber: `app/Models/User.php`.
- Teks bawaan Filament (label kolom kata sandi, kotak "ingat saya", tombol kirim login, menu keluar) tidak ada di repo ini. Folder `vendor/` tidak tersedia saat dokumen ini dibuat, jadi teks persisnya belum diverifikasi dan harus dicek di layar.

---

## 1. Login

Sumber: `routes/web.php`, `app/Providers/Filament/StudentPanelProvider.php`, `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/Pages/Auth/Login.php`, `app/Models/User.php` (`canAccessPanel`), `resources/views/filament/partials/kaki-login.blade.php`.

| Peran | Panel | Alamat login | Judul halaman login |
|---|---|---|---|
| Siswa | `student` | `/siswa/login` | "Masuk sebagai siswa" |
| Toolman | `admin` | `/admin/login` | "Masuk sebagai petugas" |
| Kaprog | `admin` | `/admin/login` | "Masuk sebagai petugas" |

- Alamat `/` dialihkan ke `/siswa`.
- Kolom login:
  - "Nama pengguna" (wajib). Huruf besar/kecil dan spasi di awal/akhir diabaikan.
  - Kata sandi (label bawaan Filament).
- Akun siswa hanya bisa masuk lewat `/siswa/login`. Akun Admin, Toolman, dan Kaprog hanya bisa masuk lewat `/admin/login`. Akun yang diarsipkan tidak bisa masuk di panel mana pun.
- Pesan bila gagal: "Nama pengguna atau kata sandi salah, atau akun ini tidak bisa masuk lewat halaman ini."
- Batas percobaan: 5 kali per menit per nama pengguna dari satu alamat IP, dan 60 kali per menit per alamat IP.
- Tautan di bawah form login siswa: "Petugas sekolah? Masuk di sini" (ke `/admin/login`). Di form petugas: "Siswa? Masuk di sini" (ke `/siswa/login`).
- Teks di bawah form: "Belum punya akun? Minta ke Toolman atau Admin."

---

## 2. Siswa

### 2.1 Menu sidebar

Sumber: `app/Filament/Student/Pages/*.php`, `app/Filament/Pages/ProfilSaya.php`.

| Urutan | Teks menu | Fungsi |
|---|---|---|
| 1 | Katalog | Mencari barang dan mengajukan Pinjam atau Minta. |
| 2 | Pinjaman saya | Melihat status dan riwayat semua pengajuan milik sendiri, serta mengajukan tambah waktu. |
| 3 | Pesan | Membaca pesan Kaprog tentang barang yang rusak. Ada angka lencana jumlah pesan belum dibaca. |
| 9 | Profil saya | Melihat data akun, mengubah profil, dan mengganti kata sandi. |

Kaki sidebar: "Lab TJKT / SMKN 1 Katapang" (`resources/views/filament/partials/kaki-sidebar.blade.php`).

### 2.2 Mencari barang

Sumber: `app/Filament/Student/Pages/Katalog.php`, `resources/views/filament/student/katalog.blade.php`, `resources/views/filament/student/katalog-minta.blade.php`, `app/Models/CatalogItem.php`, `app/Services/CatalogStatus.php`.

1. Buka menu "Katalog".
2. Pilih tab "Pinjam" (barang dikembalikan) atau "Minta" (barang habis pakai). Mengganti tab mengosongkan pilihan kategori dan tipe.
3. Kolom penyaring:
   - "Cari barang", placeholder "Tipe, pabrikan, model, atau spesifikasi". Setiap kata harus cocok. Dicari pada nama, model, spesifikasi, dan pabrikan.
   - "Kategori", pilihan pertama "Semua kategori".
   - "Tipe", pilihan pertama "Semua tipe". Hanya tampil bila ada tipe.
4. Hasil 12 barang per halaman. Di tab Pinjam, barang dikelompokkan per tipe; barang tanpa tipe berada di kelompok "Lainnya".
5. Bila tidak ada hasil: "Barang tidak ditemukan" / "Coba kata lain atau pilih semua kategori."

Isi kartu tab Pinjam:
- Foto barang, atau siluet alatnya bila belum ada foto. Lalu nama tipe, merek dan model (kelompok: "N merek dan model"), "Tersedia X dari Y unit", dan tombol "Pinjam".
- "Jatah untuk barang ini sudah penuh." bila batas per siswa tercapai.

Isi "Rincian" di kartu itu:
- Kategori, spesifikasi, dan daftar merek dan model bila kartunya kelompok.
- "Maksimal N unit per siswa." dan "Sudah diajukan atau dipinjam: N unit" beserta nomornya.
- "Sedang dipinjam: N", hanya bila ada.
- Daftar peminjam yang barangnya sudah diserahkan: nama, kelas, "sampai <tenggat>". Bisa dimatikan lewat `PIKAT_SHOW_BORROWER`.
- Bila barang punya batas jam: "Dipinjamkan sampai HH.MM WIB. Lewat jam itu masih bisa diajukan, Toolman yang memutuskan."
- Bila tersedia 0: "Semua unit sedang dipakai atau belum layak dipinjam."

Isi kartu tab Minta:
- Foto atau siluet, nama, pabrikan dan spesifikasi.
- Lencana "Tersedia <jumlah satuan>" atau "Habis".
- Di "Rincian": kategori, spesifikasi, dan bila ada batas: "Maksimal <jumlah> per permintaan".

Unit yang ikut dihitung "Tersedia": aktif, tidak perlu verifikasi, status "Tersedia", kondisi "Baik" atau "Kurang baik", dan tidak sedang dialokasikan ke pengajuan lain. Unit yang perlu verifikasi dan unit "Terpasang tetap" tidak ikut dihitung di total kartu.

### 2.3 Mengajukan Pinjam

Sumber: `Katalog.php` (`tambah`, `ajukanAction`), `katalog.blade.php`, `resources/views/filament/student/isi-keranjang.blade.php`, `app/Filament/Support/IsianTenggat.php`, `app/Services/BorrowingWorkflow.php` (`request`).

1. Di tab "Pinjam", tekan "Pinjam" pada kartu barang. Tombol hanya tampil bila tersedia minimal 1 unit dan barang itu tidak sedang kamu pegang.
2. Kartu berubah: lencana "Di keranjang" dan tombol "Hapus dari keranjang".
3. Bar keranjang menampilkan "Keranjang: N unit" dan tombol "Ajukan pinjaman". Bila kosong: "Keranjang kosong. Pilih barang yang ingin dipinjam."
4. Tekan "Ajukan pinjaman". Jendela "Ajukan pinjaman" menampilkan daftar "Barang" dan kolom:
   - "Tujuan" (wajib, maks. 1000 karakter). Bantuan: "Contoh: praktik konfigurasi jaringan."
   - "Waktu kembali" (wajib, kosong dari awal). Pilihan "1 jam", "2 jam", "3 jam" dihitung dari sekarang. Jamnya bisa digeser per 5 menit, atau ditambah dan dikurangi 15 menit. Di ujung kiri penggeser tertulis jam sekarang. "Tanggal" untuk mengembalikan di hari lain.
   - "Ajukan tetap" (kotak centang). Hanya tampil bila ada barang yang lewat batas jam. Lihat 6.2.
5. Tekan "Ajukan" (atau "Ajukan tetap" bila ada barang lewat batas jam).
6. Bila berhasil: notifikasi "Pengajuan terkirim" / "Tunggu persetujuan Toolman. Kamu bisa memantaunya di Pinjaman saya." Halaman pindah ke "Pinjaman saya". Keranjang dikosongkan.
7. Nomor transaksi Pinjam berformat `PJM-YYYYMMDD-NNNN`. Status awal "Menunggu persetujuan".

Bila barang sudah kamu pegang, kartu menampilkan tombol nonaktif "Sudah kamu pinjam" beserta nomor transaksinya.

### 2.4 Mengajukan Minta

Sumber: `Katalog.php` (`tambahMinta`, `ajukanMintaAction`, `isianJumlah`), `katalog-minta.blade.php`, `app/Services/ConsumableWorkflow.php` (`request`).

1. Di tab "Minta", tekan "Minta" pada kartu barang. Tombol hanya tampil bila stok tersedia lebih dari 0.
2. Kartu berubah: lencana "Akan diminta" dan tombol "Batal minta".
3. Bar menampilkan "Diminta: N jenis barang" dan tombol "Ajukan permintaan". Bila kosong: "Belum ada barang yang diminta. Barang di sini habis dipakai dan tidak dikembalikan."
4. Tekan "Ajukan permintaan". Jendela "Ajukan permintaan" dengan keterangan "Toolman menentukan jumlah yang diberikan. Barang ini tidak perlu dikembalikan." Kolom:
   - Satu kolom jumlah per barang, berlabel nama barang (wajib, bilangan bulat, minimal 1, maksimal sebesar stok tersedia atau batas per permintaan). Bantuan: "Tersedia <jumlah>." dan bila ada batas "Maksimal <jumlah> per permintaan."
   - "Tujuan" (wajib, maks. 1000 karakter).
5. Tekan "Ajukan".
6. Bila berhasil: "Permintaan terkirim" / "Tunggu keputusan Toolman. Kamu bisa memantaunya di Pinjaman saya." Halaman pindah ke "Pinjaman saya".
7. Nomor transaksi Minta berformat `PMT-YYYYMMDD-NNNN`. Tidak ada tenggat dan tidak ada pengembalian.

### 2.5 Melihat status dan riwayat

Sumber: `app/Filament/Student/Pages/PinjamanSaya.php`, `resources/views/filament/student/pinjaman-saya.blade.php`, `app/Support/LiniMasa.php`, `app/Models/Borrowing.php`, `app/Models/DueExtension.php`, `app/Models/FollowUp.php`.

1. Buka menu "Pinjaman saya". Hanya transaksi milik akun sendiri. Terbaru di atas, 10 per halaman.
2. Setiap transaksi menampilkan:
   - Judul: ringkasan barang. Untuk Minta: "<jumlah> <nama barang>".
   - Nomor transaksi.
   - Lencana status (lihat bagian 5).
   - Lini masa. Pinjam: "Diajukan", "Disetujui", "Dipinjam", "Dikembalikan", "Selesai". Minta: "Diajukan", "Disetujui", "Diserahkan". Bila ditolak atau dibatalkan: "Diajukan" lalu "Ditolak" atau "Dibatalkan".
   - "Tujuan".
   - Pinjam: "Tenggat diminta" (sebelum disetujui) atau "Tenggat" (setelah disetujui). Minta: "Jumlah", berisi "<barang>: diminta <jumlah>" dan setelah disetujui ", diberikan <jumlah>".
   - "Perhatian": "Sudah lewat tenggat. Segera kembalikan ke Toolman." Tampil bila tenggat lewat dan masih ada unit yang belum diterima Toolman.
   - "Alasan ditolak", bila ditolak.
   - "Unit": foto, nomor inventaris, dan status per unit, setelah unit dialokasikan.
   - "Kerusakan": kalimat status kasus dan "Pesan Kaprog: …". Kalimat status:
     - "Kerusakan sudah dicatat Toolman."
     - "Laporan kerusakan sudah diteruskan ke Kaprog, menunggu tanggapan."
     - "Kaprog sudah menanggapi laporan kerusakan."
     - "Barang sudah diperbaiki pada <waktu>."
     - "Laporan kerusakan sudah ditutup."
   - "Tambah waktu": "Minta sampai <waktu>, menunggu keputusan Toolman." / "Disetujui sampai <waktu>." / "Ditolak: <alasan>".
3. Bila ada pesan belum dibaca, spanduk: "Ada N pesan belum dibaca. Buka Pesan".
4. Bila belum ada transaksi: "Kamu belum pernah meminjam atau meminta" / "Buka Katalog, pilih barang, lalu ajukan."

### 2.6 Mengajukan tambah waktu

Sumber: `PinjamanSaya.php` (`tambahWaktuAction`), `pinjaman-saya.blade.php`, `IsianTenggat.php`, `app/Services/DueExtensionService.php`.

1. Di "Pinjaman saya", tekan "Ajukan tambah waktu" pada transaksi. Tombol hanya tampil bila semua syarat di 6.4 terpenuhi.
2. Jendela "Ajukan tambah waktu". Kolom:
   - "Tenggat baru" (wajib). Terisi tenggat sekarang. Pilihan "+30 menit", "+1 jam", dan "+2 jam" menambah dari waktu kembali itu. Bantuan: "Toolman yang memutuskan. Selama belum disetujui, tenggat lama tetap berlaku."
   - "Alasan" (wajib, maks. 1000 karakter).
3. Tekan "Ajukan".
4. Bila berhasil: "Permintaan terkirim" / "Tunggu keputusan Toolman."

### 2.7 Mengganti kata sandi pertama kali

Sumber: `app/Http/Middleware/WajibGantiSandi.php`, `app/Filament/Pages/ProfilSaya.php`, `resources/views/filament/profil-saya.blade.php`, `app/Services/AccountManager.php`.

1. Akun yang dibuat petugas wajib mengganti kata sandi. Selama belum diganti, setiap halaman dialihkan ke "Profil saya" dan jendela "Ganti kata sandi" langsung terbuka. Hanya "Profil saya" dan keluar yang bisa dibuka.
2. Spanduk di Profil saya: "Ganti kata sandi dulu" / "Kata sandi ini dibuat petugas. Tekan Ganti kata sandi di halaman ini. Menu lain terbuka setelah diganti."
3. Tombol "Ubah profil" disembunyikan sampai kata sandi diganti.
4. Kolom di jendela "Ganti kata sandi":
   - "Kata sandi lama" (wajib).
   - "Kata sandi baru" (wajib, minimal 10, maksimal 72 karakter). Bantuan: "Minimal 10 karakter."
   - "Ulangi kata sandi baru" (wajib, harus sama).
5. Tekan "Ganti kata sandi".
6. Bila berhasil: "Kata sandi diganti". Sesi ini tetap masuk. Sesi di perangkat lain keluar.

Langkah yang sama berlaku untuk akun petugas di panel admin.

### 2.8 Mengubah profil

Sumber: `app/Filament/Pages/ProfilSaya.php`, `profil-saya.blade.php`, `app/Filament/Support/FotoProfil.php`, `AccountManager.php`.

1. Buka "Profil saya". Data yang tampil: "Nama lengkap", "Nama pengguna", "NIS" (bila kosong "Belum diisi"), "Kelas" (bila kosong "Belum diisi"), "Peran".
2. Tekan "Ubah profil". Kolom:
   - "Nama lengkap" (wajib, maks. 255 karakter).
   - "NIS" (hanya siswa; hanya angka, maks. 20 digit, tidak boleh dipakai akun lain).
   - "Foto profil". Bantuan: "JPG, PNG, atau WebP, maksimal 5 MB. Kosongkan bila tidak diganti."
3. Tekan "Simpan". Bila berhasil: "Profil disimpan".
4. Teks keterangan untuk siswa: "Kelas dan nama pengguna hanya bisa diubah petugas. Foto profil hanya bisa dilihat kamu, Toolman, Admin, dan Kaprog." Untuk petugas: "Nama pengguna dan peran hanya bisa diubah Admin."

### 2.9 Membaca pesan

Sumber: `app/Filament/Student/Pages/Pesan.php`, `resources/views/filament/student/pesan.blade.php`.

1. Buka "Pesan". Setiap pesan menampilkan nama barang, "Dari <pengirim>, <waktu>", isi, dan lencana "Belum dibaca" atau "Sudah dibaca".
2. Tekan "Tandai sudah dibaca".
3. Siswa tidak bisa membalas. Bila kosong: "Belum ada pesan" / "Pesan dari Kaprog tentang barang yang rusak muncul di sini."

---

## 3. Toolman

### 3.1 Menu sidebar

Sumber: `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/Admin/Pages/*.php`, `app/Filament/Admin/Resources/*Resource.php`, `app/Policies/*.php`.

Urutan grup: Operasional, Data, Admin, Akun. Di dalam grup diurutkan menurut `navigationSort`. Untuk nilai yang sama (Kategori dan Stok = 3; Tipe dan Lokasi = 4) urutannya tidak ditetapkan di kode, jadi cek di layar.

| Grup | Teks menu | Fungsi |
|---|---|---|
| Operasional | Meja Toolman | Halaman kerja harian berisi semua antrean pekerjaan. |
| Operasional | Pengajuan | Daftar semua transaksi Pinjam dan Minta dengan tab status. |
| Operasional | Tindak lanjut | Daftar kasus kerusakan yang sudah diteruskan ke Kaprog (hanya baca untuk Toolman). |
| Barang | Katalog | Mengelola jenis barang. |
| Barang | Aset | Mengelola unit fisik per nomor inventaris, termasuk verifikasi. |
| Data acuan | Kategori | Mengelola kategori barang. |
| Barang | Stok | Mengelola barang habis pakai: tambah jenis, tambah stok, koreksi, riwayat. |
| Data acuan | Tipe | Mengelola tipe barang. |
| Data acuan | Lokasi | Mengelola lokasi. |
| Data acuan | Pabrikan | Mengelola pabrikan. |
| Admin | Pengguna | Melihat dan membuat akun siswa (Toolman hanya melihat akun siswa). |
| Akun | Profil saya | Data akun sendiri dan ganti kata sandi. |

### 3.2 Meja Toolman

Sumber: `app/Filament/Admin/Pages/MejaToolman.php`, `resources/views/filament/admin/meja-toolman.blade.php`, `app/Filament/Admin/Widgets/Antrean*.php`.

- Kolom "Cari pekerjaan", placeholder "Nama siswa, kelas, nomor inventaris, atau barang". Menyaring semua antrean.
- Antrean, berurutan. Judul tampil dengan jumlah, misalnya "Menunggu persetujuan (3)". 10 baris per halaman, diperbarui otomatis tiap 30 detik.

| Antrean | Tombol | Teks saat kosong |
|---|---|---|
| Menunggu persetujuan | Tinjau | "Tidak ada pengajuan baru" |
| Tambah waktu menunggu | Setujui, Tolak | "Tidak ada permintaan tambah waktu" |
| Siap diambil | Serahkan | "Tidak ada barang yang menunggu diambil" |
| Sedang dipinjam | Terima kembali | "Tidak ada barang yang sedang dipinjam" |
| Menunggu pemeriksaan | Periksa | "Tidak ada barang yang perlu diperiksa" |
| Rusak, belum diteruskan | Teruskan ke Kaprog | "Tidak ada kerusakan yang perlu diteruskan" |
| Siswa kena sanksi | Cabut sanksi | "Tidak ada siswa yang kena sanksi" |
| Stok menipis | Tambah stok | "Tidak ada stok yang menipis" |
| Perlu verifikasi | Verifikasi | "Tidak ada aset yang perlu diverifikasi" |

Di antrean pengajuan, baris menampilkan tenggat: "Tenggat: <waktu>", "Lewat tenggat: <waktu>", atau untuk Minta "Diminta <waktu>, tanpa tenggat". Pengajuan yang lewat batas jam diberi lencana "Setelah HH.MM".

### 3.3 Menyetujui atau menolak

Sumber: `app/Filament/Admin/Actions/BorrowingActions.php` (`review`, `reject`), `BorrowingWorkflow.php` (`approve`, `reject`), `ConsumableWorkflow.php` (`approve`), `app/Models/Asset.php`.

Tombol "Tinjau" ada di antrean "Menunggu persetujuan" dan di halaman detail Pengajuan.

Pinjam:
1. Tekan "Tinjau". Jendela "Tinjau pengajuan" menampilkan ringkasan transaksi.
2. Untuk setiap barang, pilih satu unit di kolom "Pilih unit <nama barang>" (bila lebih dari satu unit barang yang sama: "(1 dari 2)"). Setiap pilihan bertuliskan "<nomor inventaris>, kondisi <kondisi>" dengan keterangan lokasi. Unit yang tidak layak tampil di bawah, tidak bisa dipilih, dan diberi alasannya.
3. Kolom "Tenggat yang disetujui" (wajib, setelah waktu sekarang). Terisi tenggat yang diminta siswa. Bantuan: "Awalnya sama dengan tenggat yang diminta siswa."
4. Tekan "Setujui". Notifikasi: "Pengajuan disetujui" / "Unit sudah dialokasikan. Serahkan saat siswa datang mengambil."
5. Persetujuan belum mengubah aset menjadi dipinjam.

Minta:
1. Tekan "Tinjau". Untuk setiap barang ada kolom "Jumlah <nama barang> yang diberikan" (bilangan bulat, 0 sampai batas). Terisi jumlah terbesar yang boleh diberikan. Bantuan: "Diminta <jumlah>, tersedia <jumlah>. Isi 0 bila tidak diberikan."
2. Tekan "Setujui". Notifikasi: "Permintaan disetujui" / "Stok berkurang saat barang diserahkan."
3. Bila semua jumlah 0, ditolak dengan pesan "Semua jumlah 0. Gunakan Tolak dan tulis alasannya."

Menolak (Pinjam dan Minta):
1. Tekan "Tolak" (di footer jendela Tinjau atau tombol tersendiri).
2. Jendela "Tolak pengajuan", kolom "Alasan penolakan" (wajib). Bantuan: "Siswa akan membaca alasan ini."
3. Tekan "Tolak pengajuan". Notifikasi: "Pengajuan ditolak" / "Alasannya sudah tercatat dan bisa dibaca siswa."

Alasan unit tidak bisa dipilih (`Asset::eligibilityBlockReason`, `allocationBlockReason`):
- "Unit ini sudah diarsipkan."
- "Unit ini perlu diverifikasi Toolman dulu sebelum bisa dipinjam."
- "Unit ini terpasang tetap di <lokasi>."
- "Unit ini tidak bisa dipinjam: kondisinya rusak berat."
- "Unit ini tidak bisa dipinjam: kondisinya belum diperiksa."
- "Unit ini tidak bisa dipinjam: <status operasional>."
- "Unit ini baru saja dialokasikan ke pengajuan lain. Pilih unit lain."

### 3.4 Serah terima

Sumber: `BorrowingActions.php` (`checkout`), `BorrowingWorkflow.php` (`checkout`), `ConsumableWorkflow.php` (`handover`).

1. Tekan "Serahkan" di antrean "Siap diambil" atau di detail Pengajuan.
2. Jendela "Serahkan barang". Kolom opsional:
   - Pinjam: "Catatan kondisi awal (opsional)". Bantuan: "Kondisi setiap unit saat ini ikut tersimpan otomatis."
   - Minta: "Catatan (opsional)". Bantuan: "Stok langsung berkurang dan permintaan selesai."
3. Tekan "Serahkan". Notifikasi "Barang diserahkan" dengan isi:
   - Pinjam: "Status sekarang: Sedang dipinjam." Aset menjadi "Sedang dipinjam".
   - Minta: "Stok sudah dikurangi, permintaan selesai." Status menjadi "Selesai".
4. Kelayakan unit diperiksa ulang saat serah terima. Bila tidak layak, ditolak dengan alasan "<nomor inventaris>: <alasan>".

### 3.5 Menerima dan memeriksa pengembalian

Sumber: `BorrowingActions.php` (`receive`, `inspect`), `BorrowingWorkflow.php` (`receive`, `inspect`), `app/Enums/InspectionResult.php`, `app/Enums/ConditionStatus.php`.

Menerima:
1. Tekan "Terima kembali" di antrean "Sedang dipinjam" atau di detail Pengajuan.
2. Jendela "Terima kembali", kolom "Unit yang diterima sekarang" (daftar centang, semua tercentang). Bantuan: "Hapus centang pada unit yang belum dikembalikan."
3. Tekan "Terima kembali". Notifikasi: "Barang diterima" / "Unit belum tersedia sampai pemeriksaan selesai."
4. Waktu terima dicatat saat ini juga. Aset menjadi "Menunggu pemeriksaan".
5. Bila ada permintaan tambah waktu yang belum diputuskan, penerimaan ditolak: "Ada permintaan tambah waktu yang belum diputuskan. Putuskan dulu."

Memeriksa (per unit):
1. Tekan "Periksa" di antrean "Menunggu pemeriksaan".
2. Jendela "Periksa barang". Kolom:
   - "Hasil pemeriksaan": "Layak, kembali tersedia" atau "Rusak, perlu tindak lanjut".
   - "Kondisi fisik sekarang": untuk hasil layak "Baik" atau "Kurang baik"; untuk hasil rusak hanya "Rusak berat".
   - "Catatan (opsional)", atau "Catatan kerusakan" (wajib) bila hasilnya rusak.
3. Tekan "Selesai periksa". Notifikasi "Pemeriksaan selesai" dengan isi "<nomor inventaris> kembali tersedia." atau "<nomor inventaris> masuk perbaikan dan perlu tindak lanjut."
4. Hasil rusak: aset menjadi "Dalam perbaikan" dan kasus kerusakan baru masuk antrean "Rusak, belum diteruskan".

Meneruskan kerusakan (`app/Filament/Admin/Actions/FollowUpActions.php`, `forward`):
1. Tekan "Teruskan ke Kaprog". Jendela menampilkan "Catatan kerusakan: …".
2. Kolom "Catatan tambahan (opsional)". Bantuan: "Dibaca Kaprog dan Admin. Siswa tidak melihatnya."
3. Tekan "Teruskan". Notifikasi: "Laporan diteruskan" / "Kaprog yang menindaklanjuti."

### 3.6 Memutuskan tambah waktu

Sumber: `app/Filament/Admin/Actions/ExtensionActions.php`, `DueExtensionService.php` (`approve`, `reject`).

1. Di antrean "Tambah waktu menunggu", baris menampilkan "Alasan: …" dan "Tenggat sekarang: …".
2. Jendela keputusan menampilkan "Tenggat sekarang <waktu>, diminta <waktu>. Alasan: <alasan>".
3. Setujui: tekan "Setujui". Jendela "Setujui tambah waktu", kolom "Tenggat baru" (wajib, setelah tenggat sekarang dan setelah waktu sekarang), terisi waktu yang diminta siswa. Bantuan: "Awalnya sama dengan yang diminta siswa." Tekan "Setujui". Notifikasi: "Tambah waktu disetujui" / "Tenggat transaksi sudah berubah."
4. Tolak: tekan "Tolak". Jendela "Tolak tambah waktu", kolom "Alasan penolakan" (wajib). Bantuan: "Siswa akan membaca alasan ini. Tenggatnya tetap." Tekan "Tolak". Notifikasi: "Tambah waktu ditolak" / "Tenggat transaksi tidak berubah."

### 3.7 Mencabut sanksi

Sumber: `app/Filament/Admin/Actions/SanctionActions.php`, `app/Filament/Admin/Widgets/AntreanSanksi.php`, `SanctionService.php` (`releaseAll`), `app/Policies/BorrowingSanctionPolicy.php`.

1. Antrean "Siswa kena sanksi" menampilkan "Terlambat: <barang> (<nomor transaksi>)" dan keadaan: "Mulai saat siswa menekan Pinjam" (belum dimulai) atau "Sisa JJ:MM:DD, sampai <waktu>" (berjalan).
2. Tekan "Cabut sanksi" (juga tersedia di profil siswa pada menu Pengguna).
3. Jendela "Cabut sanksi": "Semua sanksi <nama> yang menunggu atau berjalan dicabut. Siswa langsung bisa meminjam lagi."
4. Kolom "Alasan pencabutan" (wajib). Bantuan: "Tercatat di riwayat siswa dan audit log."
5. Tekan "Cabut sanksi". Notifikasi: "Sanksi dicabut" / "<nama> sudah bisa meminjam lagi."
6. Yang boleh mencabut menurut kode: Toolman dan Admin. Kaprog tidak.

### 3.8 Antrean verifikasi aset

Sumber: `app/Filament/Admin/Widgets/AntreanVerifikasi.php`, `app/Filament/Admin/Actions/AssetActions.php` (`verifikasi`), `app/Services/AssetRegistry.php` (`create`, `verify`), `app/Models/CatalogItem.php` (`requiresVerification`), `app/Filament/Admin/Resources/AssetResource.php`.

- Aset masuk antrean bila ditandai "Perlu verifikasi": dari impor, atau saat aset dibuat untuk jenis bertipe teknis yang pabrikan dan modelnya kosong.
- Aset "Perlu verifikasi" tidak bisa dipinjam dan tidak dihitung di katalog siswa.
- Di menu "Aset" ada saringan "Perlu verifikasi" dan tombol "Verifikasi" yang sama.

Langkah:
1. Tekan "Verifikasi". Jendela "Verifikasi <nomor inventaris>": "<nama barang>. Kondisi tercatat: <kondisi>. Pilih kondisi sesuai pemeriksaan fisik."
2. Kolom "Kondisi fisik sekarang" (wajib): "Baik", "Kurang baik", "Rusak berat". Bantuan: "Unit rusak berat tetap tidak bisa dipinjam."
3. Kolom "Catatan (opsional)". Bantuan: "Ditambahkan di bawah catatan aset yang sudah ada."
4. Tekan "Verifikasi". Notifikasi: "Aset diverifikasi".
5. Bila dipilih "Rusak berat" dan status aset "Tersedia", status diubah menjadi "Tidak dapat dipakai".

### 3.9 Tambah stok

Sumber: `app/Filament/Admin/Actions/StockActions.php` (`tambah`), `app/Filament/Admin/Resources/StockResource.php`, `app/Services/StockService.php` (`add`).

1. Tekan "Tambah stok" di menu "Stok" (per baris) atau di antrean "Stok menipis".
2. Jendela "Tambah stok <nama barang>": "Saldo sekarang <jumlah>."
3. Kolom "Jumlah yang ditambahkan" (wajib, bilangan bulat, 1 sampai 1.000.000) dan "Catatan (opsional)".
4. Tekan "Tambah stok". Notifikasi: "Stok ditambah".

Kolom tabel Stok: "Barang", "Kategori", "Saldo", "Ambang menipis", "Aktif", "Lokasi". Saringan "Stok menipis". Tombol per baris: "Tambah stok", "Koreksi", "Ubah", dan riwayat. Tombol di atas tabel: "Tambah jenis bahan".

---

## 4. Kaprog

### 4.1 Menu sidebar

Sumber: `app/Filament/Admin/Pages/Ringkasan.php`, `app/Policies/*.php`.

| Grup | Teks menu | Fungsi |
|---|---|---|
| (tanpa grup, paling atas) | Ringkasan | Angka ringkas dan grafik keadaan aset. |
| Operasional | Tindak lanjut | Menangani laporan kerusakan yang diteruskan Toolman. |
| Barang | Aset | Melihat unit aset (hanya baca). |
| Barang | Stok | Melihat stok barang habis pakai (hanya baca). |
| Admin | Pengguna | Melihat akun siswa (hanya baca). |
| Akun | Profil saya | Data akun sendiri dan ganti kata sandi. |

Kaprog tidak melihat Meja Toolman, Pengajuan, Katalog, Kategori, Tipe, Lokasi, dan Pabrikan.

### 4.2 Laporan kerusakan dan tindak lanjutnya

Sumber: `app/Filament/Admin/Resources/FollowUpResource.php`, `app/Filament/Admin/Resources/FollowUpResource/Pages/ViewFollowUp.php`, `resources/views/filament/admin/tindak-lanjut.blade.php`, `FollowUpActions.php`, `app/Services/FollowUps.php`, `app/Enums/FollowUpStatus.php`.

1. Buka "Tindak lanjut". Hanya kasus yang sudah diteruskan Toolman. Kolom: "Siswa" (dengan kelas), "Barang" (dengan nomor inventaris), "Catatan Toolman", "Diteruskan", "Status". Saringan "Status". Terbaru di atas.
2. Bila kosong: "Tidak ada tindak lanjut" / "Laporan kerusakan yang diteruskan Toolman muncul di sini."
3. Tekan "Lihat". Halaman detail menampilkan: nama barang, nomor inventaris, status, foto dan nama siswa, kelas, "Transaksi", "Saat diserahkan", "Saat kembali", "Catatan Toolman", "Catatan tambahan" (bila ada), "Diteruskan", "Riwayat", dan bagian "Pesan ke siswa" (dengan "Dibaca <waktu>" atau "Belum dibaca").
4. Tombol di halaman detail (hanya untuk status "Menunggu Kaprog" atau "Siswa sudah dikirimi pesan"):
   - "Kirim pesan": jendela "Kirim pesan ke <nama siswa>", kolom "Pesan" (wajib, maks. 2000 karakter). Bantuan: "Siswa membaca pesan ini di menu Pesan dan tidak bisa membalas." Tekan "Kirim". Notifikasi: "Pesan terkirim". Status menjadi "Siswa sudah dikirimi pesan".
   - "Tutup tanpa perbaikan": "Aset menjadi tidak dapat dipakai dan kasus ditutup. Riwayatnya tetap tersimpan." Kolom "Alasan penutupan" (wajib). Tekan "Tutup kasus". Notifikasi: "Kasus ditutup". Status menjadi "Ditutup tanpa perbaikan". Aset menjadi "Tidak dapat dipakai".
5. Status "Sudah diperbaiki" tidak diatur Kaprog. Status itu terpasang otomatis saat Toolman atau Admin mengubah kondisi aset kembali menjadi "Baik" atau "Kurang baik" (`AssetRegistry` memanggil `FollowUps::resolve`).

Label status kasus:

| Label | Arti menurut kode |
|---|---|
| Belum diteruskan | Dicatat Toolman, belum dikirim ke Kaprog. Tidak tampil di menu Tindak lanjut. |
| Menunggu Kaprog | Sudah diteruskan Toolman. |
| Siswa sudah dikirimi pesan | Kaprog atau Admin sudah mengirim minimal satu pesan. |
| Sudah diperbaiki | Kondisi aset sudah kembali layak. |
| Ditutup tanpa perbaikan | Ditutup Kaprog atau Admin dengan alasan; aset tidak dapat dipakai. |

### 4.3 Ringkasan dan grafik aset

Sumber: `app/Filament/Admin/Pages/Ringkasan.php`, `resources/views/filament/admin/ringkasan.blade.php`, `app/Filament/Admin/Widgets/RingkasanAset.php`, `app/Filament/Admin/Widgets/Grafik*.php`.

- Subjudul: "Keadaan aset TKJ saat ini, dihitung langsung dari data."
- Keterangan: "\"Aset tersedia\" hanya menghitung unit yang layak dan tidak sedang dialokasikan. Unit terpasang tetap dan unit rusak tidak dihitung."
- Angka ringkas:

| Judul | Keterangan |
|---|---|
| Aset tersedia | Siap dipinjam dan layak |
| Sedang dipinjam | Sudah diserahkan ke siswa |
| Menunggu pemeriksaan | Sudah diterima, belum diperiksa |
| Perlu tindak lanjut | Rusak, sudah diteruskan Toolman |

- Grafik (semua grafik batang, diperbarui tiap 60 detik):

| Judul | Keterangan |
|---|---|
| Aset per status | Jumlah unit aktif. |
| Aset per kondisi | Jumlah unit aktif. |
| Peminjaman per bulan | Transaksi yang disetujui, 6 bulan terakhir. |
| 5 barang paling sering dipinjam | Unit pada transaksi yang disetujui, sejak awal. |
| Keterlambatan dan kerusakan per bulan | Unit menurut bulan diterima kembali, 6 bulan terakhir. Dua seri: "Terlambat" dan "Rusak". |

- Halaman ini hanya baca. Bisa dibuka Kaprog dan Admin.

---

## 5. Status peminjaman

Sumber: `app/Enums/BorrowingStatus.php`, `app/Enums/BorrowingItemStatus.php`, `app/Models/Borrowing.php` (`refreshStatus`), `app/Support/LiniMasa.php`.

Status transaksi (lencana di "Pinjaman saya" dan "Pengajuan"):

| Label | Arti menurut kode |
|---|---|
| Menunggu persetujuan | Sudah diajukan siswa, belum diputuskan Toolman. |
| Disetujui, siap diambil | Disetujui. Pinjam: unit sudah dialokasikan. Minta: jumlah sudah ditetapkan. Barang belum diserahkan. |
| Ditolak | Ditolak Toolman dengan alasan. |
| Sedang dipinjam | Minimal satu unit sudah diserahkan dan belum diterima kembali. |
| Diterima, belum diperiksa | Semua unit sudah diterima Toolman, minimal satu belum diperiksa. |
| Menunggu pemeriksaan | Ada unit yang menunggu pemeriksaan (status item ini tidak pernah diisi oleh alur sekarang). |
| Perlu tindak lanjut | Semua unit sudah diperiksa, minimal satu rusak dan kasusnya belum selesai. |
| Selesai | Pinjam: semua unit sudah diperiksa layak atau kasusnya selesai. Minta: barang sudah diserahkan. |
| Dibatalkan | Ada di daftar status, tetapi tidak ada kode yang mengisinya. |

Status transaksi Pinjam mengikuti unit yang paling belum selesai, dengan urutan: Sedang dipinjam, Diterima belum diperiksa, Menunggu pemeriksaan, Perlu tindak lanjut, Selesai.

Status per unit (`BorrowingItemStatus`) memakai label yang sama dengan status transaksi: "Menunggu persetujuan", "Disetujui, siap diambil", "Sedang dipinjam", "Diterima, belum diperiksa", "Menunggu pemeriksaan", "Selesai", "Perlu tindak lanjut", "Ditolak", "Dibatalkan". Pada Minta, barang yang diberi jumlah 0 saat disetujui berstatus "Ditolak", walau transaksinya disetujui.

Status tambah waktu (`app/Enums/ExtensionStatus.php`): "Menunggu keputusan", "Disetujui", "Ditolak".

Status sanksi di profil siswa (`app/Models/BorrowingSanction.php`): "Menunggu dimulai", "Berjalan", "Selesai", "Dicabut".

Status operasional aset (`app/Enums/OperationalStatus.php`): "Tersedia", "Sedang dipinjam", "Menunggu pemeriksaan", "Sedang diisi daya", "Dalam perbaikan", "Tidak dapat dipakai", "Terpasang tetap, tidak dipinjamkan".

Kondisi aset (`app/Enums/ConditionStatus.php`): "Baik", "Kurang baik", "Rusak berat", "Belum diperiksa". Hanya "Baik" dan "Kurang baik" yang bisa dipinjam.

---

## 6. Aturan bisnis yang dilihat pengguna

### 6.1 Batas 1 unit per jenis

Sumber: `BorrowingWorkflow.php` (`request`, `createRequest`, `refuseHeld`), `app/Services/CatalogStatus.php` (`heldBy`), `app/Enums/BorrowingItemStatus.php` (`heldValues`), `Katalog.php` (`tambah`).

- Satu siswa paling banyak memegang 1 unit per jenis barang (tab Pinjam).
- "Memegang" berarti unit jenis itu ada di transaksi Pinjam milik siswa dengan status unit "Menunggu persetujuan", "Disetujui, siap diambil", atau "Sedang dipinjam". Begitu Toolman menekan "Terima kembali", jenis itu boleh dipinjam lagi.
- Batas ini juga dijaga indeks unik di database untuk dua klik bersamaan.
- Beberapa transaksi aktif untuk jenis yang berbeda tetap boleh.
- Tab Minta tidak memakai batas ini. Batasnya "Maksimal <jumlah> per permintaan" bila diatur pada jenis barang, dan stok yang tersedia.

### 6.2 Batas jam pengajuan

Sumber: `app/Models/CatalogItem.php` (`isAfterCutoff`, `cutoffWarning`, `cutoffLabel`), `Katalog.php` (`ajukanAction`), `BorrowingWorkflow.php` (`createRequest`), `app/Models/BorrowingItem.php` (`cutoffLabel`).

- Batas jam diatur per jenis barang (kolom `borrow_cutoff_time`). Tidak semua barang punya batas.
- Dibandingkan dengan jam WIB saat pengajuan dikirim.
- Lewat batas jam, pengajuan tetap bisa dikirim bila kotak "Ajukan tetap" dicentang. Peringatan: "<nama barang> biasanya tidak dipinjamkan setelah HH.MM WIB supaya tidak terlambat dikembalikan. Pengajuanmu tetap dikirim, tapi bisa ditolak."
- Pengajuan itu ditandai lencana "Setelah HH.MM" bagi Toolman. Toolman yang memutuskan. Tidak ada penolakan otomatis karena batas jam.
- Batas jam hanya berlaku untuk tab Pinjam.

### 6.3 Tenggat

Sumber: `IsianTenggat.php`, `BorrowingWorkflow.php` (`request`, `approve`), `Borrowing.php` (`dueAt`, `isPastDue`).

- Siswa mengisi "Waktu kembali". Harus setelah waktu sekarang.
- Toolman menetapkan "Tenggat yang disetujui" saat menyetujui. Harus setelah waktu sekarang. Tenggat inilah yang berlaku.
- Pilihan lama pinjam dihitung dari jam server yang dibulatkan ke atas ke 5 menit, walau jam HP-nya salah.
- Transaksi Minta tidak punya tenggat.
- "Lewat tenggat" berarti tenggat yang disetujui sudah lewat dan masih ada unit yang belum diterima Toolman.

### 6.4 Tambah waktu

Sumber: `DueExtensionService.php` (`blockReason`, `request`, `approve`, `reject`), `BorrowingWorkflow.php` (`receive`).

Tombol "Ajukan tambah waktu" hanya tampil bila semua ini benar:
- status transaksi "Sedang dipinjam";
- tenggat belum lewat;
- tidak ada permintaan tambah waktu yang masih menunggu;
- permintaan tambah waktu terakhir tidak ditolak.

Lainnya:
- Tenggat baru harus setelah tenggat sekarang.
- Selama belum disetujui, tenggat lama tetap berlaku.
- Setelah satu permintaan ditolak, transaksi itu tidak bisa mengajukan tambah waktu lagi.
- Setelah disetujui, permintaan berikutnya boleh diajukan selama syarat di atas terpenuhi. Tidak ada batas jumlah di kode.
- Toolman tidak bisa menerima kembali barang selama ada permintaan tambah waktu yang menunggu.

### 6.5 Sanksi 24 jam

Sumber: `app/Services/SanctionService.php`, `app/Support/BlokirPinjam.php`, `resources/views/filament/student/spanduk-sanksi.blade.php`, `Katalog.php` (`tambah`, `tambahMinta`), `BorrowingWorkflow.php` (`receive`).

Tiga keadaan yang memblokir Pinjam dan Minta:

1. Lewat tenggat, barang belum kembali. Siswa masih memegang unit Pinjam yang tenggatnya sudah lewat. Diblokir tanpa hitung mundur sampai barang diterima Toolman. Sanksi 24 jam belum dimulai.
2. Sanksi menunggu. Terdaftar saat Toolman menerima unit setelah tenggat yang disetujui. Satu sanksi per transaksi. Belum berjalan.
3. Sanksi berjalan. Dimulai saat siswa menekan "Pinjam" atau "Minta" di katalog, atau mengirim pengajuan. Lama 24 jam sejak saat itu. Semua sanksi yang menunggu dimulai bersama dalam satu jendela 24 jam. Bila sudah ada sanksi berjalan, sanksi baru tetap menunggu sampai jendela itu selesai.

- Keterlambatan dinilai dari waktu barang diterima Toolman, bukan waktu pemeriksaan. Pemeriksaan yang terlambat tidak menimbulkan sanksi.
- Spanduk di "Katalog" dan "Pinjaman saya" menampilkan pesan keadaan dan, untuk sanksi berjalan, "Sisa waktu JJ:MM:DD".
- Sanksi hanya bisa dicabut lebih awal oleh Toolman (atau Admin), dengan alasan wajib.
- Tidak ada denda di kode.

### 6.6 Kapan pengajuan ditolak otomatis

Sumber: `routes/console.php` (kosong), `app/Enums/BorrowingStatus.php`, pencarian `BorrowingStatus::Cancelled` di `app/`.

- Tidak ada penolakan atau pembatalan otomatis setelah pengajuan terkirim. Tidak ada tugas terjadwal. Pengajuan tetap "Menunggu persetujuan" sampai Toolman memutuskan.
- Status "Dibatalkan" ada, tetapi tidak ada kode yang mengisinya.
- Yang ada adalah penolakan oleh sistem saat pengajuan dikirim, sehingga pengajuan tidak tersimpan. Pesannya di bagian 7.

---

## 7. Pesan galat dan peringatan yang mungkin ditemui siswa

Pesan dari layanan tampil sebagai notifikasi merah berjudul "Belum bisa diproses" dengan isi pesan di bawah (`app/Filament/Support/Jalankan.php`). Pesan validasi kolom tampil di bawah kolomnya.

### 7.1 Saat menekan Pinjam atau Minta di katalog

Sumber: `Katalog.php`, `SanctionService.php`.

Judul notifikasi "Belum bisa meminjam" (tombol Pinjam) atau "Belum bisa meminta" (tombol Minta), dengan isi salah satu:
- "Kembalikan <nama barang> dulu, tenggatnya sudah lewat."
- "Kamu tidak bisa meminjam karena pernah terlambat mengembalikan <barang> (<nomor transaksi>). Tunggu JJ:MM:DD lagi, sampai <waktu lengkap>. Hanya Toolman yang bisa mencabutnya."

Spanduk sanksi menunggu (sebelum menekan Pinjam/Minta):
- "Sanksi menunggu karena terlambat mengembalikan <barang> (<nomor transaksi>). Mulai berlaku 24 jam saat kamu menekan Pinjam atau Minta."

### 7.2 Saat mengajukan Pinjam

Sumber: `Katalog.php`, `IsianTenggat.php`, `BorrowingWorkflow.php`.

Validasi kolom:
- "Tulis untuk apa barang ini dipinjam."
- "Isi kapan barang akan dikembalikan."
- "Tenggat harus setelah waktu sekarang."
- "Centang \"Ajukan tetap\" bila tetap ingin mengajukan."

Dari layanan:
- "Tujuan peminjaman wajib diisi."
- "Tenggat pengembalian harus setelah waktu sekarang."
- "Keranjang masih kosong. Pilih minimal satu barang."
- "Ada barang yang sudah tidak dapat dipinjam. Muat ulang katalog."
- "Maksimal 1 <nama barang> per siswa. Hapus dari keranjang, lalu pilih lagi."
- "Kamu masih meminjam <nama barang> (<nomor transaksi>). Kembalikan dulu sebelum meminjam lagi."
- "Barang ini baru saja kamu ajukan. Maksimal 1 unit per barang."
- "<nama barang> hanya tersedia N unit."
- "<nama barang> biasanya tidak dipinjamkan setelah HH.MM WIB supaya tidak terlambat dikembalikan. Centang \"Ajukan tetap\" bila tetap ingin mengajukan."
- Dua pesan sanksi di 7.1.

### 7.3 Saat mengajukan Minta

Sumber: `Katalog.php` (`ajukanMintaAction`, `isianJumlah`), `ConsumableWorkflow.php`.

Validasi kolom:
- "Isi jumlahnya."
- "Jumlah minimal 1."
- "Paling banyak <jumlah>."
- "Tulis untuk apa barang ini diminta."

Dari layanan:
- "Tujuan permintaan wajib diisi."
- "Belum ada barang yang diminta. Pilih minimal satu barang."
- "Ada barang yang sudah tidak dapat diminta. Muat ulang katalog."
- "Jumlah <nama barang> minimal 1."
- "<nama barang> maksimal <jumlah> per permintaan."
- "<nama barang> habis."
- "<nama barang> hanya tersedia <jumlah>."
- Dua pesan sanksi di 7.1.

### 7.4 Saat mengajukan tambah waktu

Sumber: `PinjamanSaya.php`, `IsianTenggat.php`, `DueExtensionService.php`.

- "Isi kapan barang akan dikembalikan."
- "Tenggat harus setelah waktu sekarang."
- "Tenggat baru harus setelah tenggat sekarang, <waktu>."
- "Alasan tambah waktu wajib diisi."
- "Tambah waktu hanya untuk barang yang sedang dipinjam."
- "Tenggat sudah lewat, jadi tambah waktu tidak bisa diajukan lagi."
- "Masih ada permintaan tambah waktu yang menunggu keputusan."
- "Permintaan tambah waktu sebelumnya ditolak, jadi tenggat tetap."

### 7.5 Profil dan kata sandi

Sumber: `app/Filament/Pages/ProfilSaya.php`, `AccountManager.php`, `Login.php`.

- "Nama pengguna atau kata sandi salah, atau akun ini tidak bisa masuk lewat halaman ini."
- "Kata sandi baru tidak sama."
- "Kata sandi lama salah."
- "Kata sandi baru minimal 10 dan maksimal 72 karakter."
- "Kata sandi baru harus berbeda dari kata sandi lama."
- "Nama wajib diisi, maksimal 255 karakter."
- "NIS hanya boleh berisi angka, maksimal 20 digit."
- "NIS ini sudah dipakai akun lain, hubungi Toolman."
- "Foto gagal disimpan. Coba lagi."

---

## 8. Hal yang perlu dicek di layar sebelum dipakai di buku panduan

- Teks bawaan Filament: label kolom kata sandi, kotak "ingat saya", tombol kirim login, menu keluar, dan pesan batas percobaan login.
- Urutan menu untuk nilai `navigationSort` yang sama (Kategori/Stok, Tipe/Lokasi).
- Nama aplikasi: layar menampilkan `PIKAT`, bukan `PIKAJE`.
- Menurut `CLAUDE.md`, hanya Toolman yang boleh mencabut sanksi. Kode mengizinkan Toolman dan Admin (`BorrowingSanctionPolicy::release` memakai `isOperator()`).
