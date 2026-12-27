# PIKAT — DESIGN.md

Arah desain untuk antarmuka PIKAT (Filament). File ini adalah data desain: identitas, kepribadian, palet, tipografi, komponen, dial. Status: **usulan awal, perlu dikonfirmasi pemilik** (lihat bagian "Keputusan terbuka").

Dial: ENERGY 2 / RHYTHM 2 / MOTION 1

Alasan dial: PIKAT adalah alat kerja harian Toolman di meja lab, bukan halaman pemasaran, jadi geraknya tetap 1. Energi dan ritme naik dari 1 ke 2 karena tampilan yang serba seragam membuat antrean mendesak setara dengan daftar stok, dan membuat PIKAT mirip panel admin mana pun. Rinciannya di bagian 11.

## 1. Identitas dan kepribadian

- **Identitas:** alat kerja bengkel TKJ SMKN 1 Katapang. Rapi seperti rak peralatan yang tertata.
- **Kepribadian:** jelas, tenang, tegas, ramah. Bicara seperti rekan kerja yang efisien, bukan iklan.
- **Suasana:** terang, matte, padat informasi secukupnya. Tanpa dekorasi yang tidak punya fungsi.
- **Pengguna utama:** Toolman (sering di HP atau layar kecil, banyak tugas berulang), siswa (sekali-sekali), Kaprog (melihat ringkasan).

## 2. Warna

Palet inti: 1 netral (slate) + 1 warna primer (biru turunan logo sekolah) dengan versi tua dan mudanya + warna semantik untuk status. Dua aksen fungsional: amber hanya untuk "perlu tindakan Toolman", dan emas hanya di kepala panel (jumlah notifikasi dan cincin fokus).

| Peran | Nilai | Pemakaian |
|---|---|---|
| Latar halaman | `#FFFFFF` | latar utama, tabel, modal |
| Latar sela | `#F8FAFC` (slate-50) | menu samping, kolom kanan Meja, kotak ringkasan |
| Garis halus | `#E2E8F0` (slate-200) | pemisah baris, tepi kartu |
| Batas input | `#64748B` (slate-500) | tepi input dan kontrol |
| Teks utama | `#0F172A` (slate-900) | isi, judul |
| Teks sekunder | `#475569` (slate-600) | keterangan, label bantu |
| **Primer** | `#0B6BA8` (biru turunan logo) | tombol utama, tautan, cincin fokus |
| Primer hover | `#075E8F` | hover tombol utama |
| Primer lembut | `#EFF6FB` | baris terpilih |
| **Biru tua** | `#064E77` | kepala panel, siluet alat, angka jam, pilihan jam yang aktif |
| Biru muda | `#DCEAF5` | latar siluet, menu dan tab aktif, bilah keranjang |
| **Emas** | `#F2B705` | jumlah notifikasi dan cincin fokus di kepala panel, tidak di tempat lain |

**Status (teks dan latar lembut, selalu disertai ikon dan kata):**

| Makna | Teks | Latar | Dipakai untuk |
|---|---|---|---|
| Berhasil | `#166534` | `#F0FDF4` | Tersedia, Selesai, Disetujui |
| Perlu tindakan | `#78350F` | `#FFFBEB` | Menunggu persetujuan, Diterima belum diperiksa, Menunggu pemeriksaan |
| Bermasalah | `#991B1B` | `#FEF2F2` | Rusak berat, Ditolak, Perlu tindak lanjut |
| Berjalan | `#075985` | `#F0F9FF` | Sedang dipinjam |
| Netral | `#334155` | `#F1F5F9` | Terpasang tetap, Dibatalkan, Dalam perbaikan |

Kontras yang sudah dihitung (rumus WCAG, bukan perkiraan):

| Pasangan | Rasio | Target |
|---|---|---|
| Teks utama / putih | 17,85 | 4,5 teks |
| Teks sekunder / slate-50 | 7,24 | 4,5 teks |
| Putih / primer `#0B6BA8` (tombol utama) | 5,70 | 4,5 teks |
| Putih / `#075E8F` (hover) | 6,98 | 4,5 teks |
| Badge Tersedia / Menunggu / Rusak / Dipinjam / Netral | 6,81 / 8,75 / 7,60 / 7,09 / 9,45 | 4,5 teks |
| Batas input slate-500 / putih | 4,76 | 3,0 komponen |
| Tautan dan cincin fokus `#0B6BA8` / slate-50 dan putih | 5,45 / 5,70 | 4,5 teks, 3,0 komponen |
| Putih / biru tua `#064E77` (kepala panel) | 8,88 | 4,5 teks |
| Biru tua / biru muda `#DCEAF5` | 7,25 | 4,5 teks, 3,0 komponen |
| Primer `#0B6BA8` / biru muda | 4,65 | 4,5 teks |
| Teks utama / emas `#F2B705` (jumlah notifikasi) | 9,82 | 4,5 teks |
| Emas / biru tua (cincin fokus kepala panel) | 4,89 | 3,0 komponen |

Emas tidak dipakai di atas putih (rasio 1,82, gagal).

Jangan pakai slate-400 untuk batas input (rasio 2,56, gagal). Palet lain di luar tabel ini perlu dihitung dulu.

**Asal warna primer.** Biru diambil dari logo (sekolah `#0090DE`, pita TJKT `#3A7FA8`, keduanya bernada sekitar 201°). Biru logo asli tidak dipakai langsung untuk tombol: dengan teks putih rasionya 3,47 (sekolah) dan 4,39 (TJKT), keduanya di bawah 4,5. Primer memakai biru yang sama dengan nada lebih gelap (`#0B6BA8`, 5,70). Biru "Berjalan" dan biru primer berdekatan; keduanya dibedakan oleh bentuk (lencana pil dengan ikon vs tombol solid) dan tidak pernah dipakai bersebelahan sebagai pengganti satu sama lain.

Terlarang sebagai bawaan: gradien biru-ungu, kilau (glow), glassmorphism, grid latar, mode gelap tanpa alasan. Alasan: tidak membantu membaca status dan menambah keadaan yang harus diuji. **Versi demo: hanya mode terang** (ruang lab terang, dan satu tema lebih sedikit untuk diverifikasi). Mode gelap menyusul bila diminta.

## 3. Tipografi

- **Keluarga utama: Plus Jakarta Sans** (lisensi OFL, dirancang di Indonesia, terbaca baik pada ukuran kecil). Satu keluarga untuk judul dan isi.
- **Monospace: font sistem** (`ui-monospace, Consolas, monospace`) khusus untuk nomor inventaris dan nomor transaksi, supaya `0` dan `O` mudah dibedakan.
- **Hosting font: lokal (self-host), bukan CDN.** Alasan: demo di sekolah bisa tanpa internet yang stabil. Siapkan fallback `system-ui, sans-serif`.
- **Skala (px):** 12 keterangan, 14 tabel dan teks sekunder, **16 isi dan input**, 18 judul antrean, 20 judul bagian, 28 judul halaman, 40 angka besar (ringkasan Kaprog dan jam kembali).
- **Bobot:** 400, 500, 600 untuk isi. 700 untuk nama orang, nama barang, dan judul antrean. 800 hanya untuk judul halaman dan angka besar. Tinggi baris 1,5 untuk isi.
- **Input 16px** supaya HP tidak memperbesar layar otomatis saat mengetik.
- Huruf kapital semua tidak dipakai untuk label. Nomor inventaris ditulis persis seperti di data.

## 4. Spasi, sudut, elevasi, gerak

- **Spasi (kelipatan 4):** 4, 8, 12, 16, 24, 32. Jarak antar bagian 24, di dalam kartu 16.
- **Radius:** 6 untuk kontrol (tombol, input), 8 untuk kartu dan modal, penuh (pill) hanya untuk badge status. Tidak ada radius lain.
- **Elevasi:** datar. Bayangan hanya untuk modal dan menu dropdown, supaya jelas mana yang berada di atas halaman.
- **Gerak:** hanya transisi bawaan Filament. Hormati `prefers-reduced-motion`. Tidak ada animasi dekoratif.
- **Ikon:** satu set, Heroicons (bawaan Filament), supaya konsisten. Ikon dipilih karena relevan dengan makna status: centang untuk Tersedia, jam untuk Menunggu, kunci inggris untuk Perbaikan. Tidak ada ikon "AI", kilau, atau roket. Tidak ada emoji di antarmuka.

## 5. Komponen

Setiap komponen punya keadaan: normal, hover, fokus (`focus-visible` jelas), nonaktif (dengan alasan), memuat, galat.

1. **Lencana status.** Ikon + kata + warna semantik. Peta label ada di `docs/UI-BRIEF.md`. Tidak pernah hanya warna.
2. **Tombol.** Satu tombol utama per layar (primer solid). Di Meja Toolman, satu per baris dan hanya untuk orang yang sedang menunggu (bagian 11). Sekunder: garis tepi. Berbahaya (Tolak, Batalkan): merah, selalu lewat modal konfirmasi dengan alasan wajib. Label berupa kata kerja: "Setujui", "Serahkan", "Terima kembali", "Selesai periksa".
3. **Pencarian.** Kolom besar di Meja Toolman dan katalog. Mencari nama, kelas, nomor inventaris.
4. **Antrean (Meja Toolman).** Daftar tanpa kotak dengan jumlah di judul dan tombol aksi di baris. Orang yang menunggu di kiri, stok dan verifikasi di kanan (di HP: di bawah). Gambar barisnya foto orangnya, atau gambar barang pertama yang berlaku di baris itu. Daftar kosong menjelaskan apa yang bisa dilakukan.
5. **Pemilih unit.** Daftar unit layak. Unit tidak layak ada di daftar tertutup "Tidak bisa dipinjamkan (N)", dikelompokkan menurut alasannya ("Rusak berat", "Terpasang tetap"), tidak bisa dipilih.
6. **Pita angka (Kaprog).** Angka 40px + label, dipisah garis atas, tanpa kotak dan ikon. Tanpa grafik mini, tanpa persentase tren, tanpa angka karangan.
7. **Bilah kemajuan (siswa).** Diajukan → Disetujui → Dipinjam → Dikembalikan → Selesai. Satu potongan per langkah, dengan nama langkah aktif dan "Langkah 4 dari 5".
8. **Keadaan kosong dan galat.** Kalimat biasa yang menyebut penyebab dan langkah berikutnya.
9. **Modal.** Menutup dengan `Esc` dan tombol Batal. Fokus kembali ke pemicu.
10. **Formulir.** Label di atas input, teks bantu di bawah, tanda wajib jelas, galat di dekat kolomnya.
11. **Pengatur jam.** Pilihan lama, angka jam 40px, tombol 15 menit, penggeser setinggi 44px, dan tanggal. Tanggal lampau atau belum lengkap diabaikan tanpa menggeser jamnya.
12. **Siluet alat.** Bentuk padat biru tua di atas biru muda, kanvas 160 x 120, bagian penting di 120 x 120 tengah. Dipilih dari nama tipe saja. Tipe tanpa siluet menampilkan namanya.

Kontrol yang belum berfungsi disembunyikan atau berlabel "Segera hadir". Tidak ada tombol mati.

## 6. Aksesibilitas

- Teks 4,5:1, komponen dan fokus 3:1 (angka di atas).
- Cincin fokus selalu terlihat.
- Target sentuh tombol utama di HP minimal 44 × 44 px.
- Semua aksi dapat dijalankan dengan keyboard.
- Informasi tidak bergantung pada warna saja.
- Uji pada lebar HP sebelum dianggap selesai.

## 7. Bahasa dan nada (Indonesia)

- Kalimat aktif dan pendek. Hindari jargon database. Nilai enum tidak pernah tampil mentah.
- Tombol = kata kerja. Hindari "Submit", "OK".
- Galat menjelaskan penyebab dan jalan keluar. Contoh: "Unit ini terpasang tetap di R. Administrasi Server, jadi tidak bisa dipinjam."
- "Komponen belum ditemukan, perlu dicek" untuk komponen tidak ditemukan, bukan "hilang".
- Tidak ada angka, testimoni, atau klaim yang tidak berasal dari data nyata.

## 8. Penerapan di Filament

- Warna primer dan palet lewat konfigurasi warna panel. Font lokal lewat penyedia font panel. Logo PIKAT di brand panel. Cek dokumentasi versi yang terpasang (jangan menebak API).
- Peta label, warna, dan ikon enum lewat kontrak label/warna/ikon bawaan Filament agar konsisten di tabel, filter, dan form.
- Panel `student` memakai palet yang sama. Hanya menu yang berbeda.
- Jangan menulis CSS kustom besar. Jika perlu, simpan di satu berkas tema dan catat alasannya di `docs/DECISIONS.md`.

## 9. Logo dan merek

Berkas yang dipakai aplikasi ada di `public/brand/`: `pikat-logo.svg` (ikon dan tulisan), `pikat-ikon.svg` (ikon colokan RJ45 berbentuk P), varian `-putih` keduanya untuk latar gelap, `favicon.ico`, `favicon-32.png`, `favicon-16.png`, `apple-touch-icon.png`, `logo-smkn1katapang.png` (253 x 254 px), dan `logo-tjkt.png` (421 x 512 px). `docs/brand/` menyimpan logo sekolah dan TJKT semula.

- **Tempat:** logo PIKAT di kepala panel, di atas form login, dan di halaman galat. Saat menu samping diciutkan hanya ikonnya. Logo sekolah dan TJKT di kaki halaman login, logo TJKT di kaki sidebar. Favicon dari ikon PIKAT.
- **Jangan diubah:** tidak diwarnai ulang, tidak diberi bayangan atau efek, tidak diregangkan. Latar di belakangnya terang, kecuali varian putih.
- **Ukuran:** logo PIKAT 40 px tinggi di kepala panel, 56 px di halaman login dan galat. Logo sekolah hanya 253 px lebar, jadi tampilkan paling besar sekitar 120 px lebar (agar tajam di layar 2x); di kaki login 40 px.
- **Merah dan kuning logo tidak menjadi warna merek aplikasi.** Merah logo bisa tertukar dengan status "Bermasalah", jadi merah hanya dipakai untuk status. Emas logo hanya dipakai di kepala panel, untuk jumlah notifikasi dan cincin fokus (bagian 11). Biru adalah satu-satunya warna merek.

## 10. Keputusan terbuka (milik pemilik)

1. **Warna primer** sudah diturunkan dari logo sekolah dan TJKT (lihat bagian 2). Tanyakan ke sekolah apakah ada panduan warna resmi. Jika ada, ganti nilai primer lalu hitung ulang kontrasnya.
   - **Izin logo.** Pastikan sekolah mengizinkan pemakaian logo di aplikasi ini.
2. **Sapaan.** "Anda" (formal) atau "kamu" (akrab). Usulan: "Anda" untuk Toolman dan Kaprog, "kamu" untuk siswa.
3. **Plus Jakarta Sans** dipakai bila bisa disajikan lokal. Jika sulit di versi demo, pakai font sistem dulu dan catat sebagai keputusan.
4. **Mode gelap** ditunda sampai setelah demo.

## 11. Tampilan bengkel

Gagasannya papan alat di bengkel: tiap alat punya bayangan, jadi yang hilang langsung ketahuan. Orang mengenali barang dari bentuknya sebelum membaca namanya.

| Keputusan | Alasan |
|---|---|
| Kepala panel biru tua `#064E77` | Satu bidang warna merek di semua halaman. Putih di atasnya 8,88:1 |
| Emas `#F2B705` hanya di kepala panel: jumlah notifikasi dan cincin fokus | Satu aksen di satu tempat, jadi langsung terlihat. Cincin fokus biru tidak terbaca di atas biru tua, emas 4,89:1 |
| Siluet alat bila belum ada foto | Bentuk alat memberi informasi. Foto asli selalu didahulukan. Alat tanpa siluet menampilkan namanya |
| Meja: orang menunggu di kiri, stok dan verifikasi di kanan | Pareto: pekerjaan yang ditunggu orang mendapat ruang terbesar |
| Tombol solid hanya untuk yang ditunggu orang atau terlambat | Hick: makin sedikit yang menonjol, makin cepat memilih |
| Daftar tanpa kotak, dipisah jarak dan garis | Kedekatan sudah mengelompokkan. Kotak di dalam kotak hanya menambah garis |
| Kartu Katalog hanya memuat gambar, nama, merek dan model, jumlah, dan tombol | Itu yang dipakai untuk memilih. Kategori, spesifikasi, batas, peminjam, dan nomor pinjaman ada di "Rincian". Kartu jadi sama tinggi |
| Data acuan tertutup di menu | Kategori, tipe, lokasi, dan pabrikan jarang dibuka |
| Waktu kembali diatur dengan pilihan 1, 2, 3 jam, penggeser, dan tombol 15 menit | Lama pinjam di lab hampir selalu 2 atau 3 jam, jadi cukup satu ketukan. Jam sekarang tertulis di ujung penggeser, jadi tombol "Sekarang" tidak perlu |
| Keadaan biasa (Baik, Tersedia) tidak ditulis di daftar Toolman | Yang perlu dilihat hanya penyimpangannya |
| Waktu dekat ditulis "hari ini 21.49" | Hampir semua pinjaman kembali di hari yang sama |
| Kabel T568B di login layar lebar | Urutan delapan kabel yang dihafal anak TKJ. Tidak tampil di HP |

Siluet ada di `app/Filament/Support/SiluetAlat.php`, kabel di `public/brand/kabel-t568b.svg`.
