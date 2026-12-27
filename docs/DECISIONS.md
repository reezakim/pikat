# PIKAT — Log Keputusan

Catat keputusan yang diambil selama pengerjaan. Satu baris per keputusan.

Format: `YYYY-MM-DD | keputusan | alasan | dampak/perlu persetujuan pemilik? (ya/tidak)`

Keputusan awal proyek dicatat di bawah.

<!-- tambahkan di bawah -->

**Lingkungan**

2026-11-30 | Laravel 13.44, Filament 5.12, Livewire 4.4, Pest 5.3, PHP 8.4, PostgreSQL 17 | Versi stabil terbaru yang saling kompatibel menurut Packagist | tidak
2026-11-30 | Docker Compose ditulis tetapi BELUM dijalankan. Pengembangan dan tes memakai PHP 8.4.28 dan PostgreSQL 17.10 portabel di luar repo | Docker tidak ditemukan di laptop pengerjaan, dan memasangnya butuh hak admin | ya: jalankan `docker compose up --build` sebelum demo
2026-11-30 | Tanpa Node/Vite. Filament memakai CSS bawaan, ditambah satu berkas `public/css/pikat.css` | Build lebih sederhana dan demo tidak bergantung internet. Berkas ini perlu karena palet lencana, radius, batas input, dan pemilih unit di DESIGN.md tidak bisa diatur lewat konfigurasi panel | tidak
2026-11-30 | Plus Jakarta Sans disajikan lokal dari `public/fonts` (lisensi OFL disertakan) | DESIGN.md bagian 3 | tidak
2026-11-30 | Avatar inisial dibuat lokal | Bawaan Filament mengirim inisial nama ke ui-avatars.com | tidak
2026-11-30 | `.env` dipasang sebagai berkas di container, dan `TestCase` menolak database selain `*_test` | Tes menghapus isi database, jadi tidak boleh mengenai data demo | tidak

**Akun dan akses**

2026-11-30 | Login memakai nama pengguna (`username`), bukan email | ERD membolehkan keduanya, siswa belum tentu punya email | ya
2026-11-30 | Admin ikut boleh approve, serah-terima, terima, periksa | Aturan bahwa hanya Toolman dan Admin yang memproses peminjaman. SRS hanya menyebut Toolman | ya: sahkan atau cabut
2026-11-30 | Toolman hanya membuat akun siswa. Mengubah, mengganti kata sandi, dan menonaktifkan akun hanya Admin | FR-01.2 dan FR-01.3 | ya
2026-11-30 | Kaprog hanya membuka halaman Ringkasan | Lingkup versi demo "halaman ringkas, hanya-baca" | tidak
2026-11-30 | Batas login 5 kali per menit per nama pengguna dan IP, ditambah 60 per menit per IP | Bawaan Filament 5 per IP akan mengunci satu kelas yang berbagi IP | tidak
2026-11-30 | Kata sandi akun baru minimal 10 karakter, akun seeder minimal 12 | Tidak ada akun default berpassword lemah | tidak

**Data**

2026-11-30 | Kolom `assets.acquired_period` (teks) ditambah, `acquired_at` dibiarkan kosong | CSV berisi "2024" dan "Feb 2026". Tanggal lengkap tidak boleh dikarang | tidak
2026-11-30 | Kolom `assets.source_reference` ditambah | Menyimpan rujukan KIR apa adanya | tidak
2026-11-30 | Kolom `inspections.received_by`, `inspections.condition_status` ditambah, `inspected_by` boleh kosong | Penerima fisik dan pemeriksa bisa berbeda, kondisi awal dan akhir perlu tercatat | tidak
2026-11-30 | Arsip lewat `is_active`. Hapus permanen ditolak policy dan foreign key | BR-072 | tidak
2026-11-30 | Status dan kondisi aset dikunci di formulir selama terikat peminjaman. "Tersedia" mensyaratkan kondisi Baik atau Kurang baik | Mencegah formulir melewati alur serah-terima dan pemeriksaan | tidak
2026-11-30 | `demo-reset` ditolak bila aset di luar CSV masih terlibat transaksi. Audit log tidak dihapus | Kondisi awal aset tersebut tidak diketahui | tidak
2026-11-30 | Akun siswa demo memakai kelas "Kelas Demo" tanpa nomor induk | Tidak mengarang data siswa | tidak

**Alur peminjaman**

2026-11-30 | Persetujuan berlaku untuk seluruh pengajuan, tidak sebagian | SRS tidak mengatur persetujuan sebagian | ya
2026-11-30 | Serah-terima menyerahkan seluruh unit. Penerimaan kembali boleh sebagian. Pemeriksaan per unit | Penerimaan sebagian lazim, dan status transaksi mengikuti item yang belum selesai | ya
2026-11-30 | `return_received` dipakai sampai pemeriksaan selesai, `inspection_pending` pada item belum dipakai | Setelah diterima kembali, status yang tampil adalah "Diterima, belum diperiksa" | tidak
2026-11-30 | Hasil rusak wajib berkondisi "Rusak berat" dan wajib ada catatan | BR-053 | ya
2026-11-30 | Belum ada pembatalan pengajuan/persetujuan dan penutupan tindak lanjut | Di luar lingkup dan kebijakan penyelesaian barang rusak belum ditetapkan (SRS bagian 9) | ya
2026-11-30 | "Lewat tenggat" hanya ditampilkan sebagai teks, tanpa restriction | Restriction di luar lingkup versi demo | tidak
2026-11-30 | "Perlu tindak lanjut" menghitung item berstatus `follow_up` | Belum ada alur penutupan, jadi angkanya tidak berkurang | ya

**P8: profil dan foto**

2026-11-30 | Isian NIS di Profil saya hanya untuk siswa | Petugas tidak punya NIS, dan tidak boleh mengarang data | ya
2026-11-30 | Toolman tidak bisa mengubah nama pengguna dan peran akun siswa | Daftar wewenang di R1/A11 hanya menyebut nama, kelas, NIS, foto, kata sandi, dan status aktif | ya
2026-11-30 | Kunci di luar daftar putih diabaikan, bukan ditolak. Perubahan peran oleh Toolman ditolak | Formulir biasa tetap berjalan, dan nilainya tidak pernah tersimpan | tidak
2026-11-30 | Foto petugas juga dapat dibuka Toolman, Admin, dan Kaprog | Bunyi A10 tidak membatasi pada foto siswa | ya
2026-11-30 | "Terlambat" dan "rusak" di Profil siswa menghitung unit, "kali meminjam" menghitung transaksi yang pernah disetujui | FEATURES-v2 bagian 5.1. Kolom jenis transaksi baru ada di P9 | tidak
2026-11-30 | Gambar dibatasi 40 megapiksel, memory_limit PHP 256M | Gambar kecil di disk bisa sangat besar di memori | tidak
2026-11-30 | Volume `app-storage` untuk storage/app | Tanpa volume, foto hilang setiap container dibuat ulang | tidak
2026-11-30 | Foto yang sudah ada hanya bisa diganti, belum bisa dihapus | Tidak diminta di P8 | ya

**P12: foto model dan aset**

2026-11-30 | Menu Aset dibuka baca saja untuk Kaprog mulai P12. Katalog tetap tertutup | Tes "Kaprog hanya melihat" butuh layar. Pembukaannya sudah diputuskan dalam aturan grafik dan daftar aset untuk Kaprog. Grafik dan detail aset tetap di P13 | tidak
2026-11-30 | Foto model pertama otomatis menjadi sampul | Tanpa itu foto terunggah tetapi tidak tampil | tidak
2026-11-30 | "Dipakai" dihitung dari aset yang memasang foto itu (`assets.photo_id`), tidak termasuk aset yang mengikuti sampul | Sampul satu-satunya tidak akan pernah bisa dihapus. Menghapus sampul mengembalikan tampilan ke ikon bawaan | ya
2026-11-30 | Melepas atau mengganti foto khusus aset tidak menghapus berkasnya | Data tidak dihapus tanpa persetujuan. Akibatnya berkas lama menumpuk dan belum ada layar untuk menghapusnya | ya
2026-11-30 | Mengganti barang (model) pada aset melepas foto model lama, foto khusus aset tetap | Foto model lain bisa menyesatkan | tidak
2026-11-30 | Alamat foto barang mengikuti alamat yang sedang dibuka, bukan APP_URL | Server punya lebih dari satu IP | tidak
2026-11-30 | Siapa pun yang tahu alamat berkasnya bisa membuka foto barang tanpa login | Foto barang di disk public (bagian 5.5). Jangan mengunggah foto yang memuat orang | tidak

**P9a: isian tenggat**

2026-11-30 | "Sekarang" dibulatkan ke atas ke kelipatan 5 menit (A15). Tepat kelipatan tetap, sehingga bila langsung dikirim bisa ditolak karena tenggat harus setelah sekarang | Permintaan pemilik. Validasi server tidak dilonggarkan | tidak
2026-11-30 | Aturan `after:now` di formulir diganti perbandingan waktu UTC sebenarnya | Isian WIB dibaca sebagai UTC, jadi tenggat yang sudah lewat kurang dari 7 jam lolos di formulir. Layanan tetap memeriksa lagi | tidak
2026-11-30 | Pecahan detik dihitung sebagai lewat (14.40.00,5 menjadi 14.45) | Hasil pembulatan tidak boleh di masa lalu | tidak

**P12b: aset per lokasi**

2026-11-30 | Jumlah di tab menghitung semua aset, termasuk yang diarsipkan | Isi tab bawaan juga menampilkan keduanya. Filter "Aktif" tetap bisa dipakai | tidak
2026-11-30 | Tab lokasi induk mencakup turunan yang diarsipkan | Tugas menyebut "semua turunannya", dan asetnya masih ada secara fisik | tidak
2026-11-30 | Lokasi aktif di bawah induk arsip tetap punya tab, dengan nama lengkap | Hanya tab lokasi arsip itu sendiri yang disembunyikan | tidak
2026-11-30 | Filter "Lokasi" yang lama dibiarkan | Filter itu tepat satu lokasi tanpa turunan, berbeda dengan tab | tidak
2026-11-30 | Indeks `assets.location_id` belum dibuat | Data masih puluhan baris. Tinjau saat impor data asli | tidak

**P9: satu unit per barang dan batas jam**

2026-11-30 | "Memegang" berarti item berstatus diajukan, disetujui, atau dipinjam. Setelah diterima kembali, siswa boleh mengajukan lagi walau belum diperiksa | Bunyi addendum dan bagian 4 | tidak
2026-11-30 | Pesan "Kamu masih meminjam ..." juga dipakai untuk barang yang baru diajukan | Kalimat dari pemilik | ya
2026-11-30 | Konfirmasi lewat batas berupa centang wajib "Ajukan tetap" di jendela pengajuan, bukan jendela kedua | Dinilai ulang saat dikirim, jadi tidak bisa terlewat bila batasnya lewat selagi jendela terbuka | ya
2026-11-30 | Batas jam dibandingkan per detik (13.00.00 belum lewat) dan hanya pada jam hari itu. Pengajuan lewat tengah malam dihitung sebelum batas | R12 hanya menyebut satu jam batas | ya
2026-11-30 | Lencana memakai batas jam barang saat ini, penandanya sendiri tersimpan di `after_cutoff` | Jam batas lama tidak disimpan per item | tidak
2026-11-30 | "Y unit" di kartu menghitung aset aktif, termasuk yang rusak dan terpasang tetap | Jumlah fisik yang tercatat | tidak
2026-11-30 | Foreign key gabungan (borrowing_id, borrower_id) ke borrowings (id, user_id) | Salinan peminjam tidak boleh menyimpang dari transaksinya | tidak
2026-11-30 | Migrasi berhenti dengan daftar transaksi bila data lama melanggar | Data tidak dihapus tanpa persetujuan | tidak

**P10: sanksi keterlambatan**

2026-11-30 | Barang lewat tenggat yang belum kembali diperiksa lebih dulu dan tidak memulai sanksi lain yang menunggu | Aturan sanksi keterlambatan: diblokir tanpa hitung mundur. Bila dimulai bersamaan, jendela 24 jam bisa habis selagi barang belum kembali | ya
2026-11-30 | Cabut sanksi melepas semua sanksi terbuka siswa itu, termasuk yang masih menunggu | Setelah dicabut siswa harus langsung bisa meminjam | tidak
2026-11-30 | Barang lewat tenggat yang belum kembali tidak bisa dicabut, harus diterima dulu | Itu bukan sanksi, melainkan barang yang masih dipegang | ya
2026-11-30 | Satu sanksi per transaksi. Penerimaan sebagian yang terlambat dua kali tetap satu sanksi | UNIQUE (borrowing_id, reason) | ya
2026-11-30 | Keterlambatan sebelum P10 dipasang tidak diberi sanksi | Aturan tidak diberlakukan surut tanpa keputusan pemilik | ya
2026-11-30 | Pesan menyebut "Hanya Toolman yang bisa mencabutnya", walau Admin juga bisa | Kalimat dari pemilik | tidak
2026-11-30 | BR-067 (tanpa sanksi tambahan) dan BR-060 (restriction langsung) digantikan aturan ini | Keputusan pemilik di addendum v2 | tidak

**P10b: tambah tenggat**

2026-11-30 | Setelah satu permintaan ditolak, siswa tidak bisa mengajukan lagi untuk transaksi itu | A16: boleh berkali-kali asal tiap kali disetujui | ya
2026-11-30 | Tombol Sekarang tidak ditampilkan di isian tambah tenggat | Hasilnya selalu sebelum tenggat yang belum lewat, jadi pasti ditolak | tidak
2026-11-30 | Tenggat yang diberikan harus setelah tenggat lama dan setelah waktu sekarang, boleh lebih lama dari yang diminta | A17 hanya menyebut boleh mengubah jam | ya
2026-11-30 | Permintaan yang diajukan tepat waktu boleh disetujui walau tenggat lama sudah lewat selagi menunggu | A18: mencegah sanksi atas permintaan yang belum dijawab | tidak
2026-11-30 | Selama menunggu keputusan dan tenggat lama sudah lewat, siswa tetap tidak bisa meminjam barang lain | Tenggat lama berlaku sampai disetujui | ya

**P11: kerusakan dan tindak lanjut**

2026-11-30 | Tutup tanpa perbaikan juga menyelesaikan item dan transaksinya | Tanpa itu transaksi selamanya "Perlu tindak lanjut". Alasan wajib dan tercatat | ya
2026-11-30 | Admin juga boleh meneruskan laporan ke Kaprog | Admin memegang semua wewenang Toolman sejak awal | ya
2026-11-30 | Kasus yang belum diteruskan ikut selesai bila asetnya diperbaiki lebih dulu | Aturan kerusakan dan tindak lanjut menyebut tindak lanjut terbuka | tidak
2026-11-30 | Kasus selesai begitu kondisi Baik atau Kurang baik, walau status aset belum Tersedia | Tugas hanya menyebut kondisi | tidak
2026-11-30 | "Kondisi sekarang" di riwayat memakai kondisi aset saat dilihat. Kondisi saat diperbaiki tersimpan di `resolved_condition` | Kalimatnya harus benar bila aset rusak lagi | tidak
2026-11-30 | Siswa tidak melihat catatan Toolman, catatan tambahan, dan alasan penutupan | Catatan internal petugas | ya
2026-11-30 | Pesan ditandai dibaca lewat tombol, bukan otomatis saat halaman dibuka | Penanda menunjukkan siswa memang membacanya | tidak
2026-11-30 | Item `follow_up` sebelum P11 dibuatkan kasus `open` oleh migrasi | Tanpa kasus, item itu tidak bisa diteruskan atau ditutup | tidak
2026-11-30 | Angka "Perlu tindak lanjut" Kaprog tidak menghitung kasus yang belum diteruskan | Definisi di tugas | tidak

**P13: filter Pengajuan dan grafik Kaprog**

2026-11-30 | Tab "Lewat tenggat" dan "Perlu tindak lanjut" dinilai per item, bukan status transaksi | Transaksi campuran (satu rusak, satu masih dipinjam) tidak boleh hilang dari antrean | tidak
2026-11-30 | Filter tenggat "Hari ini" dan "24 jam ke depan" hanya untuk transaksi yang belum selesai, "Sudah lewat" hanya yang belum kembali | Transaksi selesai tidak perlu dikejar | tidak
2026-11-30 | Filter jenis Pinjam/Minta tidak dibuat sampai P14 | Kolom jenis transaksi belum ada | tidak
2026-11-30 | Grafik peminjaman menurut bulan disetujui, keterlambatan dan kerusakan menurut bulan diterima kembali, semua dalam WIB | Sama dengan definisi Profil siswa | tidak
2026-11-30 | Semua grafik berupa batang dengan angka di label, tanpa animasi | Makna tidak bergantung warna, dan DESIGN.md melarang gerak dekoratif | tidak
2026-11-30 | "5 barang paling sering" dihitung sejak awal, dalam unit | Bagian 5.7 tidak menyebut rentang | ya
2026-11-30 | Grafik aset hanya menghitung aset aktif | Sama dengan ubin angka Ringkasan | tidak

**P15: production bersih**

2026-11-30 | `pikat:setup` berhenti tanpa membuat akun bila sudah ada admin, walau nonaktif | Idempoten. Admin berikutnya dibuat lewat menu Pengguna | tidak
2026-11-30 | `docker-compose.prod.yml` berdiri sendiri, bukan override | Override menggabungkan volumes dan ports, jadi skrip database tes akan tetap terpasang | tidak
2026-11-30 | Nama proyek dan berkas Compose ditulis di `.env` production | Semua perintah dan skrip otomatis mengenai proyek yang benar | tidak
2026-11-30 | Bawaannya tidak memercayai proxy mana pun. Production memercayai subnet proyeknya saja, hanya untuk IP dan skema | Port terbuka ditambah percaya semua proxy membuat IP bisa dipalsukan | ya
2026-11-30 | `APP_PORT` production bawaan hanya 127.0.0.1 | Cookie secure tidak bisa dipakai lewat http di jaringan | ya
2026-11-30 | `DatabaseSeeder` dan `DemoAssetSource` tetap ada di image production tetapi menolak berjalan. Berkas CSV-nya tidak ada | Menghapus kelasnya membuat autoload dan perintah rapuh | tidak
2026-11-30 | `restore.sh` menolak database atau storage/app yang sudah berisi | Tidak menimpa data tanpa persetujuan | tidak
2026-11-30 | Compose production memaksa APP_ENV=production dan APP_DEBUG=false di atas `.env` | Pengaman data demo tidak boleh bergantung pada ketikan di `.env` | tidak

**P18: hapus akun yang salah dibuat**

2026-12-01 | Hapus permanen hanya untuk akun tanpa rujukan apa pun, selain itu nonaktifkan | Sejalan dengan BR-072. Menggantikan "hapus permanen ditolak policy" khusus untuk akun | tidak
2026-12-01 | `audit_logs.subject_id` tidak dihitung sebagai riwayat, `audit_logs.user_id` (pelaku) dihitung | Setiap akun punya catatan `user.created`, jadi tidak akan ada akun yang bisa dihapus | ya
2026-12-01 | Akun yang pernah mengubah profil atau kata sandinya sendiri dianggap punya riwayat | Perubahan itu tercatat atas namanya di audit log | ya
2026-12-01 | Sesi login akun ikut dihapus | Sesi bukan riwayat dan memuat IP pemilik akun | tidak
2026-12-01 | Halaman detail tetap hanya untuk siswa. Akun petugas dihapus dari daftar | Tidak ada halaman profil petugas, dan menambahnya di luar tugas | tidak

**P16: impor siswa dan wajib ganti kata sandi**

2026-12-01 | NIS sama dan nama sama berarti "sudah ada". NIS sama tetapi nama berbeda berarti galat | Membedakan impor ulang dari NIS ganda tanpa menebak | ya
2026-12-01 | Tanpa NIS, akun dikenali dari nama dan kelas. Baris senama dan sekelas tanpa NIS ditolak | Tidak bisa dibedakan antara orang lain dan baris ganda | ya
2026-12-01 | Baris ber-NIS ditolak bila ada akun senama dan sekelas tanpa NIS | Mencegah akun kedua untuk orang yang sama | ya
2026-12-01 | Kolom CSV di luar nama_lengkap, kelas, dan nis ditolak | Tidak menebak maksud kolom | tidak
2026-12-01 | Kata sandi baru harus berbeda dari yang lama, untuk semua akun | Tanpa itu kewajiban ganti bisa dilewati dengan kata sandi yang sama | tidak
2026-12-01 | Admin yang menyetel kata sandinya sendiri lewat menu Pengguna tidak ditandai wajib ganti | Kata sandinya sudah pilihannya sendiri | ya
2026-12-01 | Selama wajib ganti, "Ubah profil" disembunyikan dan petugas hanya bisa membuka fotonya sendiri | Kata sandi awal diketahui orang lain | tidak
2026-12-01 | Audit impor hanya satu baris: jumlah dibuat, jumlah dilewati, dan pelaku konsol. Impor tanpa akun baru tidak dicatat | Bunyi tugas, dan tidak ada yang berubah | tidak
2026-12-01 | Nama atau kelas yang diawali tanda rumus diberi petik di CSV kredensial saja | Mencegah Excel menjalankannya. Data di database tidak diubah | tidak
2026-12-01 | Penahanan permintaan Livewire bergantung pada proses PHP yang baru di tiap permintaan (Apache mod_php). Uji ulang sebelum memakai Octane atau sejenisnya | Livewire 4.4 melewati middleware bila rutenya sama dengan yang terakhir diperiksa di proses itu | tidak

**P14: Minta barang habis pakai dan stok**

2026-12-01 | `pikat:impor-aset` (P19) tidak ditemukan di repo, jadi pola `pikat:impor-stok` diambil dari `pikat:impor-siswa` dan daftar konvensi di tugas | Samakan lagi bila P19 masuk | ya
2026-12-01 | `stock_balances` unik per jenis barang, menggantikan (jenis, lokasi) di ERD dan FEATURES-v2. Lokasinya disimpan di saldo, boleh kosong | Bunyi tugas. BR-003 tetap dipenuhi, satu jenis satu lokasi | ya
2026-12-01 | Jenis pergerakan `initial`, `add`, `handover`, `correction`, menggantikan nama di ERD dan FEATURES-v2 | Bunyi tugas | tidak
2026-12-01 | Tersedia = saldo dikurangi yang sudah disetujui tetapi belum diserahkan. Ambang "Stok menipis" memakai saldo | FEATURES-v2 bagian 5.6 dan bunyi tugas | tidak
2026-12-01 | Toolman boleh memberi 0 untuk sebagian barang (item itu ditolak). Semua 0 harus lewat Tolak | Satu barang habis tidak boleh menahan barang lain | ya
2026-12-01 | Koreksi diisi sebagai hasil hitung fisik, dan ditolak bila saldo berubah sejak jendela dibuka | Selisih yang dihitung dari saldo lama akan salah | tidak
2026-12-01 | Permintaan yang disetujui tidak bisa diserahkan bila saldo turun karena koreksi, sampai stok ditambah | Stok tidak boleh negatif, dan pembatalan persetujuan belum ada | ya
2026-12-01 | Satuan dan keterangan kemasan disalin ke item saat diajukan | Riwayat tidak berubah bila kemasannya berubah | tidak
2026-12-01 | Kategori, merek, dan lokasi di CSV harus sudah ada di data master dan ditulis persis sama. Yang dibuat hanya jenis katalog | BR-005, tanpa menebak | ya
2026-12-01 | `source_reference` yang sudah tercatat dilewati walau jumlahnya di berkas berbeda, dan selisihnya dilaporkan | Stok awal tidak boleh dikenakan dua kali. Perubahan lewat menu Stok | ya
2026-12-01 | "Kali meminjam" dan grafik peminjaman hanya menghitung Pinjam | Minta bukan peminjaman | tidak
2026-12-01 | `pikat:demo-reset` membatalkan serah-terima dan menghitung ulang saldo. Stok awal, penambahan, dan koreksi tetap, kecuali jenis demo yang diulang dari awal | Yang dihapus hanya transaksi. Data demo harus sama di tiap pengulangan | tidak
2026-12-01 | Jenis bahan bisa dibuat dan diubah di menu Stok. Saldo hanya lewat Tambah stok atau Koreksi | Revisi pemilik | tidak
2026-12-01 | Satuan boleh diubah tanpa konversi dan tercatat di audit. Permintaan lama tetap memakai satuan saat diajukan, riwayat stok memakai satuan sekarang | Salah ketik satuan harus bisa diperbaiki | ya
2026-12-01 | Jenis dengan nama, merek, dan spesifikasi persis sama ditolak di formulir | Sama dengan kunci jenis di impor stok | tidak
2026-12-01 | Tanda DATA DEMO pada jenis katalog ditaruh di spesifikasi, pada permintaan di tujuan, pada pergerakan di catatan | Katalog tidak punya kolom catatan | tidak
2026-12-01 | Bila akun demo tidak ada atau tidak aktif, permintaan contoh dilewati dengan peringatan | Tidak mengarang akun siswa | tidak

**Jaringan lokal tanpa HTTPS**

2026-12-01 | HTTP polos di LAN sekolah dipakai sebagai keputusan sadar pemilik, hanya lewat `.env`. Bawaan production tetap HTTPS | Diakses lewat alamat IP di jaringan sekolah tanpa domain dan sertifikat. Risiko yang diterima: kata sandi, cookie sesi, dan data siswa bisa disadap di jaringan bersama. **Tinjau ulang** bila dibuka dari luar sekolah, jaringan dipakai bersama tamu, akun dipakai rutin dalam jumlah besar, ada dugaan penyalahgunaan akun, atau domain tersedia | ya: lengkapi alasan dan tanggal tinjau ulang
2026-12-01 | Tidak ada `forceScheme` atau HSTS. Skema URL mengikuti permintaan dan proxy tepercaya, bukan `APP_URL` | Pemeriksaan tidak menemukan yang memaksa HTTPS, jadi kode aplikasi tidak diubah | tidak
2026-12-01 | Mode LAN mengosongkan `TRUSTED_PROXIES` | Tanpa proxy, header yang dipercaya hanya membuka pemalsuan IP untuk melewati batas login | tidak

**P21: filter dan urutan kelas di menu Pengguna**

2026-12-01 | `class_name` tetap sumber dan tidak diubah. `tingkat`, `jurusan`, dan `rombel` hanya hasil bacanya, diisi di model `User` setiap `class_name` berubah | Satu tempat untuk formulir, impor, dan seeder. Ejaan sumber tidak boleh dinormalkan diam-diam, dan impor mengenali siswa tanpa NIS dari ejaan itu | tidak
2026-12-01 | Formulir tetap memakai satu isian Kelas dengan keterangan hasil baca, bukan tiga isian | Tiga isian bisa berbeda dari `class_name` | ya
2026-12-01 | Terbaca bila ada tingkat dan jurusan, rombel boleh kosong. Selain itu ketiganya null dan ditandai "Kelas belum rapi" | Tidak menebak. Akibatnya "XII" saja dan "XI 1" belum rapi | ya
2026-12-01 | Angka romawi wajib diikuti pemisah, dan rombel romawi (I, II) tidak dibaca | "XIPA 1" bisa X IPA atau XI PA, "TKJ I" bisa huruf I atau angka 1 | tidak
2026-12-01 | Migrasi memakai `App\Support\Kelas`, tidak menyalin aturannya | Data lama dan baru harus dibaca dengan aturan yang sama | tidak
2026-12-01 | Urutan peran: Siswa, Toolman, Kaprog, Admin. Kelas belum rapi selalu di akhir | Sama dengan urutan tab | ya
2026-12-01 | Tab peran hanya untuk Admin, dan filter Peran lama dihapus | Petugas lain hanya melihat siswa, dan tab sudah menggantikan filternya | tidak
2026-12-01 | Jurusan dan rombel di filter hanya yang ada di data | Tidak menampilkan kelas karangan | tidak
2026-12-01 | Mencari X, XI, XII, 10, 11, atau 12 menemukan tingkatnya untuk kelas yang terbaca | "XI" tidak boleh ikut menemukan XII | tidak

**P23: tipe dan model aset, fase 1**

2026-12-01 | Keunikan tipe, pabrikan, dan jenis memakai kolom pembanding, bukan indeks langsung pada nama | Data lama boleh berisi "TP-Link" dan "Tp-Link". Ganda lama dibiarkan dan dilaporkan, yang baru ditolak | tidak
2026-12-01 | Jenis tanpa `type_id` tetap memakai nama lamanya. Kategori jenis bertipe selalu mengikuti kategori tipenya | Data lama tidak diubah migrasi | tidak
2026-12-01 | Tipe nonteknis ditentukan kolom `is_technical`. Nilai awalnya dari `AssetType::NON_TECHNICAL`: kursi, meja, rak, lemari, papan tulis, termasuk yang diawali kata itu | Daftar selebihnya kebijakan sekolah. Yang tidak terdaftar dianggap teknis, jadi paling buruk masuk antrean Toolman | ya: lengkapi daftar
2026-12-01 | Pabrikan yang tampak memuat kode model hanya diperingatkan, tidak ditolak | Ada merek berangka, misalnya 3Com | ya
2026-12-01 | Tipe teknis tanpa pabrikan dan model ditandai walau CSV menulis `perlu_verifikasi` tidak. Berlaku juga untuk aset yang dibuat lewat layar | Bunyi tugas | tidak
2026-12-01 | Tipe bernama sama di kategori berbeda adalah tipe yang berbeda, jadi galat "kategori berbeda" dihapus | Unik per kategori | tidak
2026-12-01 | `--perbarui` tidak membuat aset baru. Baris tanpa unit tercatat dilewati | Penambahan lewat impor biasa | tidak
2026-12-01 | Di `--perbarui`, tanda perlu verifikasi hanya boleh naik. DB ya dan berkas tidak: dibiarkan ya dan dilaporkan, bukan perubahan | Keputusan pemilik (P23-b). Hanya petugas yang boleh melepas tanda itu | tidak
2026-12-01 | `--perbarui --dry-run` menulis lalu membatalkan transaksi yang sama dengan eksekusi sungguhan. Opsi `--buat-*` yang kurang hanya diberitahukan | Ringkasannya pasti sama. Nomor urut database bisa melompat | tidak
2026-12-01 | "Status bukan dari impor" berarti status yang tidak bisa dihasilkan impor (dipinjam, menunggu pemeriksaan, perbaikan, pengisian daya), bukan status yang berbeda dari berkas | Kondisi dan status memang tidak diubah mode ini | ya
2026-12-01 | `--perbarui` juga melewati unit yang jenis lamanya sedang diajukan siswa, dan unit yang akan pindah dari jenis yang tidak dipinjamkan ke jenis yang dipinjamkan | Pengajuan akan kehilangan unitnya, dan barang tersembunyi tidak boleh tampil karena dirapikan | tidak
2026-12-01 | Jenis baru mewarisi larangan pinjam dan batas jam terawal dari jenis lamanya. Foto tidak ikut | Foto milik jenis lama, dan satu jenis lama bisa pecah menjadi beberapa | ya

**P23: tipe dan model aset, fase 2**

2026-12-01 | Formulir Katalog tidak lagi mengetik nama, kecuali barang habis pakai. Jenis lama boleh tetap tanpa tipe saat diubah, jenis baru wajib bertipe | Batas jam dan foto jenis lama tetap bisa diubah tanpa dipaksa dirapikan dulu | tidak
2026-12-01 | Membuat tipe atau pabrikan di formulir Katalog dengan nama yang sudah ada langsung memakai yang ada | Mencegah ganda tanpa memutus pekerjaan petugas | tidak
2026-12-01 | Katalog siswa dikelompokkan per tipe di tiap halaman. Jenis tanpa tipe masuk "Lainnya" di akhir | Tetap 12 barang per halaman | tidak
2026-12-01 | Data demo: teks sumber dipisah apa adanya ("ACER ONE 14.Z1402-3563" menjadi ACER dan ONE 14.Z1402-3563). "Rakitan" tetap di pabrikan dengan model kosong | Tidak mengarang merek atau model | ya: "Rakitan" bukan merek
2026-12-01 | Demo-reset mengubah jenis demo lama di tempat bila semua unitnya unit demo jenis itu | Foto dan batas jam tetap, tidak ada jenis kosong yang tertinggal | tidak

**P24: hapus massal dan gabungkan pabrikan**

2026-12-01 | Definisi "riwayat bermakna" (P22) tidak ada di repo, jadi dipakai daftar "ditahan bila" di tugas P24 | Samakan lagi bila P22 masuk | ya
2026-12-01 | **Pengecualian sadar atas BR-071:** jenis stok yang hanya punya stok awal, penambahan, atau koreksi boleh dihapus Admin bersama pergerakannya. Yang pernah diserahkan atau diminta tetap ditahan. Jumlah pergerakan yang terhapus dicatat di audit | Permintaan pemilik | ya
2026-12-01 | Hak baru `bulkDelete`, khusus Admin. Hak `delete` tetap ditolak untuk semua | Hapus tunggal lewat jalur lain tetap tertutup, tes lama tidak dilonggarkan | tidak
2026-12-01 | Aset yang hanya punya catatan "dibuat lewat layar" boleh dihapus. Catatan lain, termasuk ganti foto, menahan | Sama dengan akun di P18: pembuatan bukan perubahan | ya
2026-12-01 | Aset berstatus Sedang dipinjam atau Menunggu pemeriksaan ditahan walau transaksinya sudah tidak ada | Statusnya belum diselesaikan petugas | tidak
2026-12-01 | Lokasi dan kategori induk ditahan walau anaknya ikut terpilih. Sub-kategori juga menahan | Hapus anaknya dulu, lalu ulangi | tidak
2026-12-01 | Katalog juga ditahan bila punya pergerakan stok tanpa saldo, atau fotonya dipakai data lain | Dijaga foreign key | tidak
2026-12-01 | Gabung pabrikan dibatalkan seluruhnya bila ada jenis yang sama di tujuan | Menyatukan dua jenis berarti memindahkan aset dan riwayatnya, di luar tugas | ya
2026-12-01 | Menu Tipe dibuat, karena hapus massal Tipe membutuhkannya. Kategori tipe tidak bisa diubah | Mengubah kategori memindahkan semua barangnya | tidak

**P22: hapus akun dan arsip akun**

2026-12-01 | `MeaningfulHistory` menjadi satu-satunya definisi riwayat, untuk akun (P18, P22) dan hapus massal (P24). `AccountHistory` dihapus | Tidak boleh ada dua definisi | tidak
2026-12-01 | Catatan audit "ganti kata sandi" dan "ubah profil" atas nama sendiri tidak menahan. Pelakunya dikosongkan saat akun dihapus, subjeknya tetap menunjuk akun itu | Ini yang selama ini menahan akun yang hanya pernah masuk. Tidak ada audit login di sistem | ya
2026-12-01 | Catatan audit lain atas nama akun (membuat akun, mengubah aset, impor) tetap menahan, begitu juga foto barang yang diunggahnya | Tidak ada di daftar tugas, tetapi menghapusnya menghilangkan pelaku dari audit. BR-070 | ya
2026-12-01 | Kolom `users.is_active` dihapus. Akun nonaktif dipindah menjadi arsip dengan waktu migrasi dan alasan tertulis | Waktu nonaktif tidak pernah tercatat, jadi tidak dikarang | tidak
2026-12-01 | Toolman tidak bisa lagi menonaktifkan siswa. Menggantikan R1 dan A11 di FEATURES-v2 | Bunyi tugas: arsip hanya Admin | ya
2026-12-01 | Satu akun boleh diarsipkan walau masih punya pinjaman atau sanksi, dengan peringatan. "Arsipkan kelas" melewatinya | Bunyi tugas, dan sama dengan nonaktif sebelumnya | ya
2026-12-01 | Akun tanpa riwayat juga boleh diarsipkan | Pengganti nonaktif, dan kelas yang lulus berisi keduanya | tidak
2026-12-01 | "Sanksi aktif" termasuk yang menunggu mulai. Pinjaman aktif termasuk pengajuan dan tindak lanjut kerusakan | Kewajibannya belum selesai | ya
2026-12-01 | Filter Pengajuan tetap memuat siswa arsip | Laporan lama harus tetap bisa dicari | tidak
2026-12-01 | Arsip juga mengganti token "ingat saya" | Sesi dicabut tidak cukup bila cookie lama masih berlaku | tidak

**P25: data demo dari KIR**

2026-12-01 | Nomor inventaris demo `DEMO-001` dan seterusnya menurut urutan baris CSV | Kolomnya kosong di berkas. Nomor `PIKAT-` akan memakan urutan nomor nyata | tidak
2026-12-01 | Aset demo tidak mengisi `source_unit`, dan rujukan stok demo diawali "DATA DEMO: " | Baris KIR yang sama harus tetap bisa diimpor sungguhan | tidak
2026-12-01 | Demo-reset hanya menghapus transaksi yang semua barangnya demo. Transaksi campuran membuat perintah ditolak. Menggantikan "menghapus semua transaksi" | Bunyi tugas: data nyata tidak disentuh | tidak
2026-12-01 | Aset dan stok dari sumber demo lama diarsipkan, tidak dihapus | Tidak menghapus data tanpa persetujuan. Admin bisa menghapusnya lewat hapus massal | ya
2026-12-01 | Transaksi contoh dibuat lewat layanan biasa dengan jam dimundurkan. Waktu di audit log transaksi contoh ikut mundur | Keterlambatan dan sanksi harus terbentuk oleh aturan yang sama dengan layar. Tidak pernah berjalan di production | tidak
2026-12-01 | Ambang Kabel Consol USB dan Kabel FO LC to LC 10 meter diisi 1. Batas per permintaan dikosongkan | Widget harus memuat yang menipis dan yang habis | ya
2026-12-01 | Jenis katalog demo yang dipakai bersama aset nyata tidak diubah. Yang hanya berisi unit demo dibuka lagi bila diarsipkan | Data nyata tidak disentuh | tidak
2026-12-01 | Siswa demo tetap satu akun dan sanksinya berjalan setelah demo-reset. Demo dimulai dengan Toolman mencabut sanksi | Keputusan pemilik (pilihan A) | tidak

**P26: login di pintu mana pun**

2026-12-06 | Kedua halaman login menerima akun dari kedua panel bila nama pengguna dan kata sandi benar, lalu mengarahkan ke panel akun itu. Akun diarsipkan tetap ditolak | Bunyi tugas | tidak
2026-12-06 | Pesan gagal login tidak diubah, termasuk bagian "atau akun ini tidak bisa masuk lewat halaman ini". Sekarang bagian itu hanya berlaku untuk akun arsip | Bunyi tugas: pesan tetap sama dan tidak membedakan peran | ya: boleh dipersingkat bila pemilik mau
2026-12-06 | Alamat tujuan sebelum login hanya dipakai bila berada di dalam panel tujuan akun itu. Selain itu diarahkan ke beranda panel | Mencegah open redirect dan lompatan ke panel yang bukan haknya | tidak
2026-12-06 | Pengguna login yang membuka panel lain dialihkan ke beranda panelnya, termasuk permintaan Livewire. Akun tanpa panel (diarsipkan di tengah sesi) tetap 403 | Bunyi tugas. 403 untuk arsip sudah dites sebelumnya | tidak
2026-12-06 | Alamat utama `/` tetap ke `/siswa`. Petugas yang sampai di `/siswa/login` sekarang bisa masuk, dan petugas yang sudah login dialihkan ke `/admin` | Masalahnya selesai tanpa mengubah route | tidak
2026-12-06 | Batas percobaan login dihitung bersama untuk kedua pintu, karena kuncinya nama pengguna dan IP, bukan panel | Pintu lain tidak boleh memberi jatah percobaan tambahan | tidak

**P27: "tenggat" menjadi "waktu kembali"**

2026-12-06 | Semua teks tampil untuk siswa dan petugas memakai "Waktu kembali", dan lewat waktunya disebut "Terlambat". Teksnya dikumpulkan di `lang/id/peminjaman.php` | Bunyi tugas | tidak
2026-12-06 | Pesan galat layanan (WorkflowException) ikut diganti, karena tampil sebagai notifikasi | Bunyi tugas: termasuk pesan galat | tidak
2026-12-06 | "Tenggat sudah lewat, jadi tambah waktu tidak bisa diajukan lagi" menjadi "Sudah terlambat, jadi ...", dan blokir pinjam menjadi "Kembalikan X dulu, sudah terlambat." | Pemetaan "lewat tenggat -> Terlambat", disesuaikan supaya wajar dibaca | tidak
2026-12-06 | Pilihan filter "Sudah lewat" di bawah filter Waktu kembali menjadi "Terlambat". Filter "Terlambat saat dikembalikan" tetap | Pemetaan yang sama. Keduanya berbeda: satu masih dipinjam, satu sudah kembali | tidak
2026-12-06 | Nama kolom, variabel, kelas (`IsianTenggat`), kunci filter `tenggat`, dan konstanta `LEWAT_TENGGAT` tidak diubah. Nama tes dan komentar kode juga tetap | Bunyi tugas | tidak
2026-12-06 | `docs/UI-BRIEF.md` dan dokumen lain yang masih menyebut "tenggat" tidak diubah | Di luar bunyi tugas. Label di layar mengikuti tugas ini | ya: perbarui dokumen bila perlu

**P30: perbaikan keamanan dari AUDIT-KEAMANAN.md**

2026-12-06 | Kotak "Ingat saya" dihapus dari kedua halaman login. Nilai remember yang dikirim paksa dari browser tidak terbaca karena isiannya tidak ada | Temuan 2: komputer lab dipakai bergantian | tidak
2026-12-06 | `.env.example` dan `.env.production.example` memakai `SESSION_LIFETIME=30` dan `SESSION_EXPIRE_ON_CLOSE=true`. Nilai production dikunci di ProductionTest | Temuan 2. Bunyi tugas: production diubah bersama ProductionTest | tidak
2026-12-06 | Unggahan sementara Livewire hanya JPG, PNG, WebP sampai 5 MB, 10 kali per menit, berlaku 5 menit. `preview_mimes` dipersempit ke keempat ekstensi itu | Temuan 3. Satu-satunya isian unggah adalah foto (FotoProfil, FotoBarang) dengan batas yang sama | tidak
2026-12-06 | Akun seeder dibuat dengan `must_change_password=true`. Akun yang sudah ada tidak diubah | Temuan 4. Seeder memang tidak menyentuh akun yang sudah ada | ya: akun demo di lingkungan yang sudah berjalan perlu diganti kata sandinya manual
2026-12-06 | Admin tidak bisa mengganti kata sandinya sendiri di Pengguna: isiannya disembunyikan, tautan ke Profil saya ditampilkan, dan AccountManager menolaknya | Temuan 7: Profil saya meminta kata sandi lama | tidak
2026-12-06 | Batas keranjang 20 barang per keranjang (pinjam dan minta masing-masing). Ini batas teknis, bukan kebijakan: layanan peminjaman tetap memeriksa setiap barang | Temuan 8. Tidak ada kebijakan sekolah tentang jumlah barang per pengajuan, jadi dipilih angka longgar | ya: ubah `Keranjang::MAKS_BARANG` bila sekolah punya angka
2026-12-06 | Header keamanan dipasang lewat middleware global. HSTS hanya bila permintaan HTTPS dan APP_ENV=production | Temuan 10. HSTS di demo atau LAN membuat browser menolak alamat yang sama berbulan-bulan | tidak
2026-12-06 | ServerTokens Prod dan ServerSignature Off ditulis di luar VirtualHost di `docker/apache.conf` | Berkas situs dimuat setelah `security.conf` bawaan Debian | tidak
2026-12-06 | Host tepercaya: host APP_URL beserta subdomainnya, ditambah `localhost` untuk pemeriksaan kesehatan container. Host lain langsung 400 lewat `PeriksaHost` | Temuan 12. TrustHosts bawaan baru menolak saat host pertama dibaca, bisa di tengah render Blade sehingga menjadi 500 | ya: alamat lain (mis. nama mDNS) tidak bisa dipakai lagi tanpa mengubah APP_URL
2026-12-06 | Image dipin: php:8.4.28-apache, composer:2.11.3, mlocati/php-extension-installer:2.13.4, postgres:17.12-alpine, cloudflare/cloudflared:2026.11.2 | Temuan 13. Versi PHP sama dengan yang dipakai saat pengembangan. PostgreSQL tetap di versi mayor 17, jadi volume data lama tetap terbaca | tidak

**P30b: template .env, pemeriksa .env, bin/siapkan-env**

2026-12-09 | Dengan kunci ganda di .env, Laravel (phpdotenv) ternyata memakai kemunculan **terakhir**, sama dengan docker compose. Diuji langsung di container. `pikat:periksa-env` memperingatkan kunci ganda, dan `bin/siapkan-env` mengambil `APP_KEY` dan `DB_PASSWORD` lama dari kemunculan terakhir | Latar tugas menyebut Laravel memakai yang pertama. Mengambil yang pertama bisa memakai sandi database yang tidak pernah dipakai, sehingga volume lama tidak bisa dibuka | tidak
2026-12-09 | Demo lewat tunnel memakai `TRUSTED_PROXIES=*`, bertentangan dengan komentar lama di `config/trustedproxy.php`. Komentar diperbarui. Aman karena `APP_PORT=127.0.0.1:8082` dan `*` di Laravel hanya memercayai penyambung langsung (cloudflared), bukan seluruh rantai X-Forwarded-For | Bunyi tugas. Jaringan demo tidak punya subnet tetap | ya: bila ingin lebih ketat, beri subnet tetap di docker-compose.yml seperti production
2026-12-09 | `pikat:periksa-env` memeriksa nilai yang dipakai Laravel (config dan environment), bukan teks .env, supaya nilai yang ditimpa compose (APP_ENV, APP_DEBUG production) ikut terhitung | .env bisa berbeda dari yang benar-benar dipakai | tidak
2026-12-09 | Selain daftar tugas, `pikat:periksa-env` juga menolak `APP_KEY` yang tidak sah untuk AES-256-CBC dan skema selain http/https, serta memperingatkan kunci ganda | Pemeriksaan lama di entrypoint mewajibkan awalan `base64:`. Tidak boleh lebih longgar dari itu | tidak
2026-12-09 | Placeholder APP_URL dikenali per label host: `domainmu`, `ganti`, `domain-sekolah`, `domain-demo`, `nama-sekolah`, dan akhiran `contoh.sch.id`. Bukan pencocokan substring | Substring "ganti" bisa mengenai domain sah. Contoh di template dan skrip ikut ditolak supaya tidak tersalin apa adanya | tidak
2026-12-09 | `bin/siapkan-env` hanya membawa `APP_KEY` dan `DB_PASSWORD` dari .env lama. Nilai lain (mis. `PIKAT_PASSWORD_*`, `PIKAT_SHOW_BORROWER=false`, mode jaringan lokal) kembali ke template dan hanya tersimpan di `.env.bak-TANGGAL` | Bunyi tugas | ya: sebutkan bila ada kunci lain yang harus dibawa
2026-12-09 | `bin/siapkan-env production` selalu menulis mode tunnel. Mode jaringan lokal tetap diatur tangan sesuai `docs/JARINGAN-LOKAL.md` | Tunnel wajib di production, jaringan lokal adalah pengecualian eksplisit | tidak

**P31: panel "Misi demo"**

2026-12-09 | Panel hanya dirender bila APP_ENV=demo dan pengguna login adalah siswa, toolman, atau kaprog yang aktif dan tidak sedang wajib ganti kata sandi. Lingkungan diperiksa paling awal, jadi di luar demo tidak ada markup, skrip, atau query | Bunyi tugas. Akun diarsipkan dan halaman wajib ganti kata sandi ditambahkan karena keduanya bukan sesi kerja biasa | tidak
2026-12-09 | CSS dan JS panel di berkas sendiri (`public/css/pikat-misi-demo.css`, `public/js/pikat-misi-demo.js`) yang hanya dimuat dari partial panel, bukan di `pikat.css` | DESIGN.md meminta satu berkas tema, tetapi tugas melarang tambahan apa pun di production. Gerbang menang | tidak
2026-12-09 | Tombol mengambang dan laci memakai bayangan | DESIGN.md membatasi bayangan untuk modal dan dropdown. Panel ini lapisan yang mengambang di atas halaman seperti dropdown | tidak
2026-12-09 | z-index 15: di atas isi, di bawah dropdown (20), topbar dan sidebar (30), modal, dan notifikasi Filament. Isi halaman diberi ruang bawah 88 px supaya aksi terakhir bisa digulir ke atas tombol | "Tidak menutupi aksi Filament" | tidak
2026-12-09 | Keadaan laci (terbuka atau tertutup) ikut disimpan di localStorage bersama centang, jadi tetap sama saat pindah halaman. Laci terbuka sendiri hanya bila belum ada simpanan untuk peran itu di browser ini, dan terbuka lagi saat misi terakhir dicentang | Bunyi tugas: terbuka sendiri sekali, dan terbuka saat semua tercentang | tidak
2026-12-09 | Aplikasi tetap hanya mode terang (`darkMode(false)`). Panel punya gaya `.dark` dan diperiksa dengan memaksa kelas dark | DESIGN.md: versi demo hanya mode terang. Bunyi tugas: mode gelap terbaca | tidak
2026-12-09 | Tombol survei disembunyikan bila PIKAT_DEMO_SURVEY_URL kosong atau bukan http(s) | Mencegah tautan `javascript:` dari .env | tidak
2026-12-09 | Semua teks [kurung siku] di misi cocok dengan label di kode, tidak ada yang diganti | Diperiksa per label di app, resources, dan lang | tidak

**P32: status tanpa refresh dan notifikasi lonceng**

2026-12-10 | Polling Livewire, bukan WebSocket (**diganti P43, 2026-12-26: WebSocket dengan polling sebagai cadangan**; nilai pollingnya tetap). `PIKAT_POLL_DETIK` (bawaan 10, minimal 5) untuk Pinjaman saya, Katalog, semua antrean Meja Toolman, Ringkasan, dan Tindak lanjut. Lonceng memakai `PIKAT_POLL_LONCENG_DETIK` (bawaan 30, minimal 5) | Bunyi tugas. Lonceng tidak perlu secepat status; 30 detik memotong beban sekitar seperempat | tidak
2026-12-10 | Tidak memakai `wire:poll.visible`. Di Livewire `.visible` berarti elemen ada di layar, bukan tab terlihat. Tab di latar sudah dibatasi Livewire sendiri (5% polling) | Elemen polling tersembunyi, jadi `.visible` akan menghentikan polling sepenuhnya | tidak
2026-12-10 | Membuka modal Filament hanya merender ulang bagian modalnya, jadi atribut `wire:poll` halaman tetap ada. `public/js/pikat-polling.js` membatalkan aksi polling (Livewire `interceptAction`) selama ada `.fi-modal-open` atau kursor ada di kolom isian komponen itu. Di server, interval jadi null bila komponen dirender penuh selagi aksi terpasang | Isian Ajukan, Tinjau, Serahkan, dan Cari barang tidak boleh tertimpa. Diuji di browser: 0 request polling selama 25 detik modal terbuka, isian utuh | tidak
2026-12-10 | Antrean Meja Toolman memasang polling di view widgetnya sendiri, bukan `->poll()` tabel | Tabel dengan tata letak kolom (Split) tidak merender elemen polling saat kosong, jadi antrean kosong tidak pernah melihat pengajuan pertama | tidak
2026-12-10 | Tidak ada perubahan pembatas laju. Satu-satunya limiter per IP adalah login Filament. Rute `livewire/update` tanpa throttle; unggahan sementara Livewire (`throttle:10,1`) sudah per pengguna bila login | Dicek di kode dan dikunci dengan tes | tidak
2026-12-10 | Notifikasi dikirim sinkron dari layanan domain, di dalam transaksi DB yang sama, lewat `App\Services\Pemberitahuan`. Batal bersama transaksinya. Tidak memakai antrean (queue) | Tidak ada worker queue di compose. Notifikasi database cukup satu INSERT per penerima | tidak
2026-12-10 | "Disetujui" dan "siap diambil" satu peristiwa (`PengajuanDisetujui`), karena di PIKAT persetujuan langsung berstatus "Disetujui, siap diambil" | Mengirim dua notifikasi untuk satu perubahan hanya menambah bising | tidak
2026-12-10 | Notifikasi Toolman dikirim ke semua Toolman aktif, notifikasi Kaprog ke semua Kaprog aktif. Admin tidak menerima. Akun diarsipkan dan pelaku aksi tidak pernah menerima | Bunyi tugas menyebut peran Toolman dan Kaprog | ya: bila Admin juga perlu menerima
2026-12-10 | Notifikasi "Lewat waktu kembali" dari `pikat:periksa-terlambat` setiap menit (service `scheduler`, `schedule:work`). Ganda dicegah dengan kolom `borrowings.overdue_notified_due_at`: dikirim lagi hanya bila waktu kembali berubah (tambah waktu) lalu terlewat lagi | Bunyi tugas: satu notifikasi per transaksi | tidak
2026-12-10 | Notifikasi tidak dihapus saat demo-reset biasa; tautannya bisa mengarah ke transaksi yang sudah tidak ada (404). Reset bersih dan penghapusan akun ikut menghapusnya | Data notifikasi milik pengguna, bukan data contoh | ya: bila demo-reset juga harus mengosongkan lonceng

**P32b: suara notifikasi**

2026-12-10 | Vite ditambahkan (vite 8.4.2, laravel-vite-plugin 3.2.1, Node 24.24.0 di tahap build Docker `assets`). Hanya untuk `resources/js/pikat-suara.js` dan kedua MP3. Gaya panel tetap di `public/css/pikat.css` | Bunyi tugas: bundel lewat Vite, bukan CDN. Repo belum punya Vite. Hasil build hanya `public/build` di image akhir, Node tidak ikut | tidak
2026-12-10 | Berkas suara ditemukan di `resources/views/sounds/`, dipindah ke `resources/sounds/` sesuai tugas | Folder views untuk Blade | tidak
2026-12-10 | CSP tidak diubah. Header sekarang hanya `frame-ancestors 'none'`, jadi media dari situs sendiri sudah boleh. Menambah `media-src 'self'` tanpa `default-src` tidak membatasi apa pun | Bunyi tugas: jangan melonggarkan direktif lain. Dikunci dengan tes | tidak
2026-12-10 | Perubahan diambil dari polling lonceng yang sudah ada: lonceng memakai subkelas `LoncengPikat` yang mengirim event `pikat-lonceng` (jumlah belum dibaca dan 20 notifikasi belum dibaca terbaru dengan jenis suaranya) setiap kali dirender. Tambah satu query per polling lonceng, jumlahnya tetap | Tidak ada polling baru | tidak
2026-12-10 | Berbunyi bila jumlah belum dibaca bertambah DAN ada notifikasi yang benar-benar baru (bukan notifikasi lama yang ditandai belum dibaca lagi). Pemeriksaan pertama setiap komponen lonceng (halaman dimuat atau pindah halaman) hanya menjadi patokan | Bunyi tugas: tidak berbunyi saat halaman pertama dimuat | tidak
2026-12-10 | Satu tab: id notifikasi yang sudah dibunyikan disimpan di localStorage per pengguna (100 terakhir), dikunci dengan Web Locks bila browser mendukung. Tab lain yang melihat notifikasi yang sama tidak berbunyi | Lebih tepat daripada cap waktu: tab dengan jadwal polling berbeda tetap tidak berbunyi dua kali | tidak
2026-12-10 | Saklar di menu pengguna (hook `USER_MENU_PROFILE_AFTER`), kolom `users.notification_sound` boolean nullable. Menekan saklar selalu menyimpan nilai eksplisit; tidak ada tombol kembali ke bawaan | Bunyi tugas | ya: bila perlu pilihan "ikuti bawaan"
2026-12-10 | "Coba suara" nonaktif selama saklar mati, dan memutar suara penting untuk petugas, lembut untuk siswa | Bunyi tugas: jangan memutar suara bila saklar mati | tidak
2026-12-10 | Pest browser testing tidak terpasang. Perilaku putar diuji manual dengan Playwright memakai audio tiruan | Tugas: tes browser hanya bila tersedia | ya: pasang pest-plugin-browser bila ingin tes ini masuk suite
2026-12-10 | Perbaikan: `LoncengPikat` diturunkan dari `Filament\Livewire\DatabaseNotifications` (komponen panel), bukan dari kelas paket notifikasi. Versi sebelumnya membuat tombol lonceng hilang dari topbar kedua panel dan interval lonceng tidak lagi membaca `PIKAT_POLL_LONCENG_DETIK` | Hanya kelas panel yang merender tombol lonceng. Dikunci dengan tes yang memeriksa tombol dan intervalnya | tidak
2026-12-10 | Polling lonceng memakai `keep-alive`, jadi tetap berjalan di tab latar. Polling status halaman tetap dihemat. Penahan polling saat modal terbuka tidak berlaku untuk lonceng | Diukur: tanpa keep-alive, tab latar mengirim 0 polling lonceng dalam 2 menit, sehingga suara hampir tidak pernah datang saat Toolman membuka tab lain. Beban: 2 request per menit per tab latar yang terbuka | ya: bila beban tab latar ingin ditekan, naikkan `PIKAT_POLL_LONCENG_DETIK`

**P33: survei evaluasi di dalam PIKAT (menggantikan Tally)**

2026-12-10 | `storage/app/private/tally.csv` tidak ada di host maupun di container (volume `app-storage`). Teks dan pilihan diambil dari formulir Tally yang tayang (`tally.so/r/vXyqL8`, data formulir publik di halamannya). Semua pertanyaan di satu tempat: `app/Support/Survei/BankSurvei.php`, dengan judul kolom Tally per pertanyaan | Bunyi tugas meminta teks sama dengan Tally. Formulir tayang adalah sumber yang tersedia | ya: cocokkan dengan ekspor CSV, terutama empat butir di bawah
2026-12-10 | Formulir tayang hanya punya 7 butir SUS (butir 2-7 dan 10). Butir 1, 8, dan 9 memakai terjemahan butir SUS baku dengan gaya kalimat yang sama | Tugas: SUS 10 butir urutan baku. Respons Tally dengan 7 butir tetap diimpor dengan skor_sus null, sesuai tugas | ya: bila ekspor memuat butir 1, 8, 9 dengan teks lain, ganti teksnya supaya kolomnya cocok
2026-12-10 | Kebermanfaatan memuat 7 pernyataan, bukan 9. Formulir tayang hanya punya 7 dan dua lainnya tidak diketahui teksnya | Tidak mengarang pernyataan. Kolom ekspor yang tidak dikenali tetap tersimpan di "Kolom Tally lain" | ya: kirim ekspor CSV supaya dua pernyataan itu bisa ditambahkan
2026-12-10 | "Barang apa saja yang pernah Anda pinjam?" (opsional, teks) tidak ada di formulir tayang; judulnya disusun sendiri. Pertanyaan persetujuan juga baru dan tidak diekspor. "Akun yang dipakai" tidak ditanyakan; diisi dari peran login dan diekspor sebagai kolom tersembunyi `peran` seperti di tautan survei lama | Bunyi tugas | ya: samakan judul pertanyaan barang dengan ekspor
2026-12-10 | Identitas mengikuti cabang Tally persis: Sekolah -> jenjang, nama sekolah, kelas; Kuliah -> nama perguruan tinggi, jurusan. Tidak ada "semester". Nama opsional (di Tally wajib). Pilihan "Lainnya" di jenjang membuka isian teks | Tugas: pertanyaan dan pilihan sama dengan Tally, bercabang seperti di Tally | tidak
2026-12-10 | Pertanyaan perbaikan tetap dua langkah seperti Tally (Ya, ada / Tidak ada, lalu isian bila Ya). Langkah yang membingungkan juga. Teks pilihan disimpan persis, termasuk titik di "Pernah." | Supaya data lama bisa digabung | tidak
2026-12-10 | NPS 0-10 di aplikasi (Tally 1-10). Skor NPS = persen 9-10 dikurangi persen 0-6, dibulatkan. Respons Tally dihitung dengan rumus yang sama | Bunyi tugas | tidak
2026-12-10 | Gerbang dibaca saat panel dibangun: bila mati, halaman survei dan Masukan tidak didaftarkan sama sekali (404, tanpa menu). Halaman Masukan ikut gerbang yang sama | "Saat mati: tidak ada rute". Masukan adalah bagian fitur survei | ya: bila Masukan harus tetap terbuka saat survei mati (misalnya production setelah impor Tally)
2026-12-10 | `PIKAT_SURVEI=` (kosong) dianggap tidak diisi, jadi tetap mengikuti APP_ENV. Tes memakai grup Pest `survei-aktif`; `tests/TestCase.php` mengatur PIKAT_SURVEI sebelum aplikasi dibuat | Template .env memuat baris kosong. Rute didaftarkan saat boot, jadi config tidak bisa diubah di tengah tes | tidak
2026-12-10 | Navigasi antarpertanyaan berjalan di browser (Alpine), bukan satu permintaan Livewire per layar. Server hanya menerima kiriman akhir dan memvalidasi ulang semuanya; pertanyaan yang tidak tampil untuk jawaban itu dibuang | Jaringan sekolah lambat. Validasi server tetap satu-satunya penentu | tidak
2026-12-10 | Pilihan tunggal dan skala lanjut sendiri setelah diketuk (200 ms), tetapi tidak saat dipilih dengan panah keyboard. Enter lanjut; di kotak paragraf Ctrl/Cmd + Enter | Mempercepat 17 butir skala di HP tanpa mengganggu pengguna keyboard | tidak
2026-12-10 | Satu kiriman per sesi: id respons disimpan di sesi, dikunci Cache lock per sesi untuk klik ganda. Batas 10 kiriman per sesi per 10 menit (termasuk yang ditolak validasi). Honeypot terisi = tampak berhasil, tidak disimpan, tanpa notifikasi | Bunyi tugas. Keluar membuat sesi baru, jadi bisa mengisi lagi | tidak
2026-12-10 | Simpanan sementara di localStorage per akun dan per versi daftar pertanyaan, dihapus setelah terkirim atau bila responden tidak bersedia | Akun demo dipakai bersama di banyak browser | tidak
2026-12-10 | Misi selesai diambil dari URL hanya sebagai angka dan dibatasi total; total misi dihitung dari config, bukan dari URL. Di luar demo keduanya null | URL bisa diubah peserta | tidak
2026-12-10 | Sumber: "demo" bila APP_ENV=demo, selain itu "sekolah"; impor memakai "tally". `versi_aplikasi` dari `PIKAT_VERSI` (bawaan `v2`) | Repo belum punya nomor versi | ya: isi PIKAT_VERSI per rilis bila perlu
2026-12-10 | Notifikasi "Masukan baru" ke semua Admin aktif, suara lembut, tanpa nama responden, menautkan ke detail respons. Impor Tally tidak mengirim notifikasi | P32. Impor massal akan membanjiri lonceng | tidak
2026-12-10 | Ekspor CSV: Submission ID (respons aplikasi `pikat-{id}`), Respondent ID kosong, Submitted at (UTC), kolom pertanyaan dengan judul Tally, kolom tersembunyi `sumber`, `peran`, `misi_selesai`, `misi_total`, lalu `skor_sus`. Pilihan banyak digabung ", ". Mengikuti filter tabel. Isian berawalan rumus diberi petik | Bunyi tugas, dan bisa diimpor ulang dengan perintah yang sama | tidak
2026-12-10 | Impor Tally: kolom dicocokkan dengan judul tanpa membedakan huruf besar, tanda baca, dan spasi. Kolom per pilihan "Pertanyaan (Pilihan)" dipakai bila kolom gabungannya kosong. "Submitted at" dibaca sebagai UTC. Nilai skala yang bukan angka dan kolom tak dikenal (termasuk cek perhatian Connector RJ45) disimpan apa adanya di `jawaban._lain`. Satu galat (Submission ID kosong, tanggal tak terbaca) membatalkan semuanya | Data asli tidak dibuang dan tidak dinormalkan | ya: pastikan zona "Submitted at" di ekspor Tally memang UTC
2026-12-10 | `survey_responses` dipertahankan oleh reset-bersih dan tidak menahan penghapusan akun (`user_id` menjadi null) | Masukan bukan data operasional dan tidak memuat riwayat peminjaman | tidak
2026-12-10 | CSS dan JS survei di berkas sendiri (`public/css/pikat-survei.css`, `public/js/pikat-survei.js`), hanya dimuat dari halaman survei dan Masukan | Sama dengan P31: tidak ada tambahan apa pun saat fitur mati | tidak
2026-12-10 | `PIKAT_DEMO_SURVEY_URL` dihapus dari config, template .env, dan README. Tombol di panel Misi demo membuka survei internal di tab yang sama | Bunyi tugas | tidak
2026-12-10 | Laci Misi demo tidak terbuka sendiri di halaman survei, dan tautan "Isi survei" menutup laci sebelum pindah | Ditemukan saat uji 360 px: laci yang terbuka sendiri menutupi kartu pertanyaan | tidak
2026-12-10 | Tabel Masukan di HP hanya menampilkan tanggal, peran, SUS, dan Lihat (sumber dari `sm`, NPS dan hasil uji dari `md`) | Di 360 px tombol Lihat terdorong ke luar layar | tidak
2026-12-10 | Efek hover pilihan survei hanya untuk perangkat yang bisa melayang (`@media (hover: hover)`) | Di HP warna hover menempel di tombol posisi yang sama pada pertanyaan berikutnya | tidak

**P33 lanjutan: survei dipangkas atas permintaan pemilik**

2026-12-10 | Dihapus atas permintaan pemilik: bagian pengalaman meminjam, enam butir SUS (sering menggunakan, terlalu rumit, ketidakkonsistenan, merepotkan, percaya diri, cepat belajar), pernyataan "Pengelompokan barang", NPS, dan semua pertanyaan terbuka lama (kelebihan, perbaikan, fitur). Diganti satu pertanyaan wajib "Kritik dan saran untuk PIKAT" | Permintaan pemilik, dikonfirmasi: tanpa skor SUS, NPS ikut dihapus, kritik dan saran wajib. Menggantikan keputusan P33 tentang SUS 10 butir, NPS, pertanyaan perbaikan dua langkah, dan kebermanfaatan 7 pernyataan | tidak
2026-12-10 | Empat butir kemudahan yang tersisa (mudah digunakan, butuh bantuan orang teknis, terintegrasi, perlu mempelajari banyak hal) tidak lagi disebut SUS dan tidak diberi skor gabungan. Ringkasan Admin menampilkan rata-rata tiap butir; butir negatif ditandai "makin rendah makin baik" dan tidak dibalik | Skor SUS hanya sah untuk 10 butir lengkap. Membalik nilai tanpa diminta mengubah arti angka | tidak
2026-12-10 | Kunci jawaban baru `kemudahan1`-`kemudahan4`, `manfaat1`-`manfaat6`, `kritik_saran`. Kolom `skor_sus` dan `nps` dihapus lewat migrasi baru. Migrasi yang sama memindahkan respons lama ke kunci baru (mis. `sus3` -> `kemudahan1`, `manfaat5` -> `manfaat4`); jawaban pertanyaan yang dihapus dan skor SUS yang sudah dihitung disimpan di `jawaban._lain` dengan judul kolomnya. Rollback mengembalikan bentuk lama | Demo sudah punya 1 respons berkunci lama. Tanpa pemindahan, `manfaat4` lama (pengelompokan barang) akan terbaca sebagai `manfaat4` baru (tampilan HP) | tidak
2026-12-10 | Impor Tally tetap menerima ekspor formulir lama. Kolom pertanyaan yang sudah dihapus disimpan apa adanya di "Kolom Tally lain", tidak dibuang. Ekspor CSV tidak lagi memuat kolom pertanyaan yang dihapus maupun `skor_sus` | CLAUDE.md: data sumber tidak diubah atau dibuang | tidak
2026-12-10 | Notifikasi Masukan baru kini menyebut hasil uji coba, bukan skor SUS. Tabel Masukan: tanggal, sumber dan hasil uji coba (keduanya dari `sm`), peran, Lihat | Skor SUS dan NPS tidak ada lagi. Di 360 px kolom hasil uji coba mendorong tombol Lihat ke luar layar; hasilnya tetap ada di detail | tidak

**P34: tur terpandu demo dan animasi alur**

2026-12-11 | Animasi alur GSAP di sambutan tur adalah pengecualian DESIGN.md (MOTION 1, "tidak ada animasi dekoratif") yang diminta pemilik. Hanya ada di gerbang demo, satu timeline sekitar 7 detik, bisa dilewati dan diputar ulang; `prefers-reduced-motion` menggantinya dengan diagram diam | Bunyi tugas P34 meminta animasi alur. Production tidak memuat GSAP sama sekali | tidak
2026-12-11 | GSAP 3.15.1 dan driver.js 1.14.0 dipasang dengan versi persis dan dibundel Vite ke `pikat-tur-*.js`, dimuat hanya dari partial tur di gerbang demo | Tanpa CDN agar CSP tetap ketat; bundel tidak ikut di halaman lain | tidak
2026-12-11 | Penanda `data-tour` hanya dirender di gerbang demo (`TurDemo::tanda()` mengembalikan atribut kosong di luar itu) | Bunyi tugas: production tidak memuat markup tur | tidak
2026-12-11 | Langkah di dalam jendela aksi (Ajukan pinjaman, Ajukan permintaan, Tinjau, Serahkan, Terima kembali, Periksa, Kirim pesan) tidak memakai popover driver.js. Petunjuk "Langkah tur" ditaruh di atas isi jendela lewat render hook `ActionsRenderHook::MODAL_CUSTOM_CONTENT_BEFORE` dan hanya tampil saat tur berada di langkah itu | Diuji di 360 px: popover menutupi tombol kirim di jendela. Petunjuk di dalam jendela tidak menghalangi apa pun | tidak
2026-12-11 | Bila sasaran langkah tidak ada (mis. Switch tidak tersedia, antrean kosong), popover pindah ke sudut bawah, layar tetap bisa dipakai, dan ada tombol "Lewati langkah" (tanpa mencentang misi). Tur lanjut sendiri bila sasarannya kemudian muncul | Bunyi tugas: jangan macet. Popover di tengah menutupi isi halaman yang perlu dipakai untuk memunculkan sasaran | tidak
2026-12-11 | Langkah yang menunggu orang lain (siswa: "Tunggu keputusan Toolman") memakai tombol Lanjut, bukan menunggu aksi | Persetujuan dilakukan Toolman di browser lain; menunggu peristiwa itu akan membuat tur siswa macet | tidak
2026-12-11 | Tur aktif berhenti sementara di halaman survei, kecuali dimulai di sana. Sambutan tetap boleh muncul di halaman survei | Toolman dan Kaprog bisa mendarat di Survei setelah masuk (lihat temuan di bawah); tur tidak boleh menutupi kartu pertanyaan | tidak
2026-12-11 | Mode gelap diperiksa dengan memaksa kelas `.dark`, sama seperti P33; aplikasi tetap `darkMode(false)` | Keputusan 2026-12-09 | tidak
2026-12-11 | Pest browser testing (`pestphp/pest-plugin-browser`) tidak terpasang dan tidak ditambahkan. Alur bertiga diuji manual dengan Playwright di container terpisah dan basis data uji terpisah | Menambah paket dev di luar tugas; tes Pest memeriksa gerbang, penanda, konfigurasi, dan petunjuk jendela | ya: pasang plugin browser bila ingin tes ini otomatis
2026-12-11 | Temuan, tidak diperbaiki: saat survei aktif, item navigasi "Survei" (tanpa grup) menjadi halaman pertama Toolman dan Admin setelah masuk, menggantikan Meja Toolman | Bawaan P33, di luar lingkup P34 | ya: pilih perbaikan (homeUrl panel atau memasukkan Survei ke grup)

**Survei: nama wajib dan tombol panah**

2026-12-11 | Pertanyaan "Nama" di survei menjadi wajib (browser dan server). Kalimat "Nama boleh dikosongkan" dihapus; placeholder menjadi "Contoh: Rina Putri". Respons lama dan impor Tally tanpa nama tetap diterima apa adanya | Permintaan pemilik. Impor tidak memakai validasi isian, jadi data sumber tidak diubah | tidak
2026-12-11 | Tombol Kembali dan Lanjut survei menjadi ikon panah (48 px, nama tetap dibacakan lewat `aria-label`). Pertanyaan pilihan tetap lanjut otomatis. Di pertanyaan terakhir tombol tetap bertuliskan "Kirim jawaban" | Permintaan pemilik. Mengirim jawaban adalah aksi akhir yang tidak bisa diulang, jadi labelnya tetap jelas | tidak

**Fitur demo di server demo publik berpaket production**

2026-12-11 | `PIKAT_FITUR_DEMO` (config `pikat-demo.aktif`, dibaca `MisiDemo::aktif()`) menyalakan panel Misi demo, tur terpandu, dan sumber survei "demo" tanpa `APP_ENV=demo`. Kosong = ikut APP_ENV, `false` mematikannya walau di demo. Template production berisi `false` | pikat.reezakim.my.id adalah server demo publik yang dipasang dengan `docker-compose.prod.yml`, yang mengunci `APP_ENV=production`. Mengganti APP_ENV di sana akan membuka `db:seed` dan `pikat:demo-reset`, jadi yang dibuka hanya fitur tampilannya | tidak

**P35: ruang demo sekali pakai**

2026-12-12 | Diagnosis: gerbang demo adalah `MisiDemo::aktif()` (`PIKAT_FITUR_DEMO`, kosong = ikut `APP_ENV=demo`). Sambutan, tur, dan centang misi hanya di localStorage. Notifikasi petugas dikirim ke SEMUA Toolman aktif (pengajuan baru, tambah waktu, terlambat), semua Kaprog (kerusakan diteruskan), atau semua Admin (masukan) | Bahan langkah 0 tugas P35 | tidak
2026-12-12 | Rute, scope, jadwal, dan tombol dipasang saat boot hanya bila gerbang menyala. Migrasinya tanpa syarat: server sekolah mendapat tabel `demo_rooms` kosong dan kolom `users.demo_room_id` yang selalu null | Skema yang berbeda antar server lebih berisiko daripada satu kolom kosong | tidak
2026-12-12 | Satu scope global (`RuangScope::PETA`) untuk User, Borrowing, BorrowingItem, BorrowingSanction, FollowUp, FollowUpMessage, AuditLog, Approval, DueExtension, Inspection, dan StockMovement. Tes membandingkan peta ini dengan foreign key di database, jadi tabel baru yang merujuk pengguna atau transaksi menggagalkan tes sampai didaftarkan | Isolasi tidak boleh bergantung pada filter per halaman | tidak
2026-12-12 | Ketersediaan unit dan stok dihitung tanpa scope; nama peminjam di ruang lain tidak ditampilkan | Aset dan stok dipakai bersama | tidak
2026-12-12 | Notifikasi petugas dikirim ke petugas dengan `demo_room_id` yang sama dengan siswanya. Pengajuan akun biasa hanya ke petugas biasa. Masukan survei tetap ke Admin | Bunyi tugas | tidak
2026-12-12 | Pindah peran hanya bila ruang di cookie sama dengan ruang akun yang login. Admin dan akun biasa selalu ditolak | Bunyi tugas | tidak
2026-12-12 | Akun ruang tidak bisa membuka panel bila gerbang dimatikan | Tanpa scope, akun Toolman yang tertinggal akan melihat semua data | tidak
2026-12-12 | Saat ruang dihapus: unit kembali Tersedia dengan kondisi saat diserahkan, stok yang diserahkan kembali, survei dan audit tetap dengan `user_id` null. Foto dan penambahan atau koreksi stok oleh Toolman demo TIDAK dibatalkan; pencatatnya dialihkan ke Admin pertama karena kolomnya wajib terisi | Data master dipakai bersama, dan membatalkan penambahan bisa membuat stok negatif bila sudah dipakai ruang lain | ya: tolak perubahan data master oleh Toolman demo bila perlu
2026-12-12 | Satu respons survei per ruang, bukan per akun | Satu ruang satu pengunjung | tidak
2026-12-12 | Setiap klik Mulai demo, Toolman, atau Kaprog di halaman login membuat ruang dan tiga akun baru, juga dari browser yang sama. Cookie ruang hanya dipakai untuk pindah peran. Setiap klik dihitung dalam batas 20 per IP per jam | Permintaan pemilik, menggantikan bunyi spek "pakai lagi ruang yang masih aktif": sambutan dan animasi tur harus selalu tampil | tidak

**P36: tur satu cerita**

2026-12-12 | Tur per peran (P34) diganti satu cerita enam bab plus penutup: ajukan, setujui, dipinjam, periksa, tindak-lanjut, pesan, penutup. Hanya untuk akun ruang demo; akun demo biasa tetap mendapat panel Misi tanpa tur | Cerita mengikuti pengajuan milik satu orang, dan akun biasa dipakai bersama | tidak
2026-12-12 | Status tur ada di `demo_rooms.tur_*`. Centang misi tetap di localStorage (P31). Id pinjaman tur disimpan tanpa foreign key | FK dari demo_rooms ke borrowings akan membuat TRUNCATE saat reset menolak atau ikut mengosongkan demo_rooms | tidak
2026-12-12 | Langkah transaksi maju dari fakta yang dibaca server (`TurRuang::fakta`) untuk pinjaman pertama yang diajukan selama tur. Menyetujui pengajuan lain tidak memajukan tur | Bunyi tugas: menyasar pengajuan milik ruang, bukan baris pertama | tidak
2026-12-12 | "Lewati langkah" dihapus, diganti "Lewati bab ini". Bab yang prasyaratnya belum ada menampilkan alasannya dan tombol kembali ke bab yang diperlukan. Sistem tidak mengerjakan transaksi untuk pengunjung yang melewati bab | Langkah aksi tidak boleh maju tanpa aksinya, dan data tidak dibuat diam-diam | tidak
2026-12-12 | Tur "selesai" bila mencapai penutup dan pesan Kaprog sudah dibaca. Survei menyimpan `tur_bab` (bab terjauh) dan `tur_selesai`, juga di detail Masukan dan dua kolom baru di akhir ekspor CSV | Bunyi tugas | tidak
2026-12-12 | Lonceng dikenali dari kelas Filament, satu-satunya sasaran tanpa data-tour | `getTrigger()` dinyatakan tidak boleh ditimpa; tes gagal bila kelasnya berubah | tidak
2026-12-12 | Pengunjung tunggal tidak bisa melihat detik perubahan status, karena ia sedang menjadi Toolman. Bab 3 menunjukkan status barunya dan menjelaskan bahwa halaman yang sedang terbuka berganti sendiri | Satu browser satu akun; tidak ada perubahan yang dipalsukan | tidak
2026-12-12 | Tiap tur yang selesai membuat satu unit Rusak sampai ruangnya dibersihkan. Bila semua barang habis, tur mengatakannya | Aset dipakai bersama (P35) | ya: tambah unit aset di server demo sebelum dipakai banyak orang
2026-12-12 | Contoh barang tur dikurangi pengajuan yang masih menunggu di semua ruang. Bila unitnya tetap habis diambil ruang lain sebelum disetujui, tur menjelaskannya dan menawarkan "Ulangi tur" | Dua pengunjung bersamaan sempat diarahkan ke unit terakhir yang sama; penolakan sistem benar, tetapi tur buntu | tidak
2026-12-19 | Diagnosis P37: `WajibGantiSandi` (middleware persisten kedua panel) mengalihkan semua halaman ke Profil saya `?action=gantiSandi` selama `must_change_password`. Tur demo dimuat dari partial Misi demo (render hook BODY_END) hanya untuk akun ruang demo; `tur-alur.blade.php` adalah diagram alurnya, animasinya kini di `resources/js/tur/alur.js` yang dipakai tur demo dan pengenalan. Gerbang demo `MisiDemo::aktif()` (`PIKAT_FITUR_DEMO`, kosong = ikut APP_ENV) | Bahan langkah 0 P37 | tidak
2026-12-19 | Pengenalan siswa: `PIKAT_PENGENALAN` kosong atau tidak ada = menyala (beda dengan saklar demo dan survei), hanya siswa aktif dengan `demo_room_id` null. Akun ruang demo tetap memakai tur demo | Bunyi tugas: server sekolah yang .env-nya belum memuat kunci ini tetap mendapatkannya | tidak
2026-12-19 | Selama sambutan tampil di halaman ganti kata sandi, jendela Ganti kata sandi tidak dibuka otomatis (`ProfilSaya::shouldMountDefaultActions()` siswa); skrip membukanya setelah sambutan ditutup. `WajibGantiSandi` tidak diubah | Jendela Filament mengunci fokus (x-trap), jadi sambutan di atasnya tidak bisa dipakai dengan papan ketik. Tombol Ganti kata sandi dan spanduknya tetap ada bila skrip gagal | tidak
2026-12-19 | Setelah kata sandi diganti, siswa yang pengenalannya belum selesai dialihkan ke Katalog (beranda), tempat tur berjalan. Petugas dan siswa yang sudah melihat pengenalan tetap di Profil saya seperti sebelumnya | Bunyi tugas langkah 3c | tidak
2026-12-19 | Keenam langkah tur ada di Katalog, jadi tur tidak perlu pindah halaman. "Pinjaman saya" menyorot menu samping; di HP yang menunya tertutup, sorotannya tombol pembuka menu dengan teks yang menyebut menu itu. Tahap antarhalaman (sambutan sudah, tur belum) disimpan di sessionStorage, bukan database; "sudah dilihat" satu request saat selesai atau dilewati | Tidak ada request tambahan untuk "Mulai PIKAT"; tur yang terputus mulai lagi di login berikutnya karena kolomnya masih kosong | tidak
2026-12-19 | Menu profil siswa (menu pengguna) mendapat "Profil saya" dan "Lihat pengenalan lagi", hanya saat pengenalan menyala. Putar ulang memakai flag sesi, bukan kolom | Langkah 6 tur menyebut menu profil sebagai tempat ganti kata sandi; sebelumnya Profil saya hanya ada di menu samping | tidak
2026-12-19 | Saklar `PIKAT_FITUR_DEMO`/`PIKAT_SURVEI` di environment tidak mengubah hasil suite: `tests/TestCase.php` mengatur gerbang per grup tes ("ruang-demo", "survei-aktif", "pengenalan-mati"), jadi satu run sudah menguji kedua keadaan | Pemeriksaan rilis v2-prod-2 | tidak
2026-12-21 | Menu samping kedua panel bisa diciutkan di layar lebar (`sidebarCollapsibleOnDesktop`). Saat diciutkan, kepala panel hanya menampilkan ikon PIKAT | P38 meminta tampilan logo untuk menu samping yang diciutkan; sebelumnya menu itu tidak bisa diciutkan | ya: bila tidak diinginkan, hapus satu baris di PikatPanelProvider
2026-12-21 | Logo putih dipasang lewat `darkModeBrandLogo`, tetapi mode gelap tetap mati (`darkMode(false)`) | DESIGN.md bagian 2 dan 10 menunda mode gelap; warna di pikat.css masih khusus terang | ya: kapan mode gelap dikerjakan
2026-12-21 | Logo TJKT tetap di kaki halaman login, di samping logo sekolah | P38 tidak meminta logo TJKT dihapus | tidak

**P40: izin siswa, kabel per meter, RJ45 per pcs**

2026-12-25 | Diagnosis: dev hanya berisi data demo (0 aset hasil impor). Tab Pinjam 8 jenis (3 tanpa unit), tab Minta 6 bahan, tanpa permintaan yang belum selesai. Jenis baru terbuka karena bawaan `is_borrowable = true` di model dan formulir Katalog; impor aset, impor stok, dan formulir Stok ikut bawaan itu | Bahan langkah 0 P40 | tidak
2026-12-25 | Bawaan `is_borrowable` menjadi false di model dan formulir, tanpa migrasi. Bawaan kolom di database tetap true | Semua pembuatan lewat model, dan jenis yang sudah ada tidak boleh berubah | tidak
2026-12-25 | `pikat:izin-siswa` menutup semua jenis di luar berkas, termasuk yang dibuka manual dan yang diarsipkan. Jenis pinjaman tanpa unit aktif ditutup walau cocok dan dilaporkan, bukan dianggap galat | Bunyi tugas. Berkas menjadi satu-satunya sumber izin saat perintah dijalankan | tidak
2026-12-25 | `kelompok`, `maks_unit`, dan `kelengkapan` hanya diperiksa bentuknya | Disimpan mulai P41 dan P42 | tidak
2026-12-25 | `--status` hanya menahan unit yang SEDANG dialokasikan, bukan yang pernah dipinjam. Bila pemindahan jenis sebuah unit dilewati, statusnya juga tidak diubah | Bunyi tugas; satu baris tidak dikerjakan setengah | tidak
2026-12-25 | Audit `asset.import_updated` hanya memuat jumlah perubahan status bila `--status` dipakai | Tanpa opsi itu hasilnya harus sama seperti sebelumnya | tidak
2026-12-25 | Gabung stok: jenis asal mendapat koreksi negatif, tujuan mendapat penambahan, dan keduanya memakai catatan yang sama. Diaudit satu baris `stock.merged`. Ambang menipis dan batas per permintaan jenis asal tidak ikut pindah | Satuannya berbeda, jadi angkanya tidak berlaku lagi | ya: isi ambang dan batas untuk Kabel UTP dan Konektor RJ45
2026-12-25 | Di menu Stok, Ubah, Gabungkan ke jenis lain, dan Riwayat dipindah ke menu titik tiga per baris. Tambah stok dan Koreksi tetap tampil langsung | Lima tombol sebaris terdorong keluar layar laptop | tidak
2026-12-25 | Kotak centang di kepala tiap tipe di menu Katalog memakai satu kueri untuk semua tipe | Aksi massal baru membuat Toolman juga mendapat kotak centang; bawaan Filament menjalankan satu kueri per tipe | tidak
2026-12-25 | Data demo: Kabel UTP 610 meter dan Connector RJ45 500 pcs, tanpa keterangan kemasan. Contoh permintaannya 12 meter dan 20 pcs. Teks tur dan misi tidak menyebut rol atau bungkus, jadi tidak diubah | Bunyi tugas | tidak
2026-12-25 | Latihan jalur sekolah di stack sementara: v8 ke v9 menghasilkan 2 unit baru, 196 unit Tersedia pada jenis terbuka, 51 di antaranya perlu verifikasi. Stok lama tiruan memakai lokasi R.Toolman karena lokasi R.Bahan tidak ada di data aset | `stok_siswa_v1.csv` tidak ada di server dev | ya: pastikan versi CSV yang dipakai server sekolah

**P41: pinjam beberapa unit, satu kartu per kelompok**

2026-12-25 | Siswa memilih kelompok dan jumlah, Toolman memilih unit. Menggantikan P9 "satu unit per barang" | Keputusan pemilik | tidak
2026-12-25 | Tetap satu baris `borrowing_items` per unit. Hanya index `borrowing_items_one_per_borrower_unique` yang dihapus; batasnya dijaga layanan setelah baris `users` dikunci | Tiap unit tetap punya nomor inventaris, pemeriksaan, dan kasus kerusakannya sendiri | tidak
2026-12-25 | `maks_unit` kosong berarti tidak diubah, untuk `pinjam` dan `minta` | Keputusan pemilik: batas yang diatur Toolman tidak boleh terhapus tiap kali `pikat:izin-siswa` dijalankan | tidak
2026-12-25 | Batas kelompok adalah angka terkecil di antara jenis yang terisi. Bawaan 5 hanya bila semuanya kosong | Keputusan pemilik: bila yang kosong dihitung 5, menaikkan batas satu jenis tidak berpengaruh | tidak
2026-12-25 | Jenis yang ditutup setelah siswa mengajukan tetap bisa dipilih Toolman bila sudah tercatat di pengajuan itu. Jenis tertutup lain di kelompoknya tidak | P40 menjamin pengajuan berjalan tetap diproses; disetujui pemilik | tidak
2026-12-25 | Sisa unit pada persetujuan sebagian ditolak tanpa alasan tertulis, dan satu kelompok boleh tidak diberi sama sekali asalkan ada unit lain yang disetujui | Sama dengan jumlah 0 di alur Minta. Pengecualian BR-034, disetujui pemilik | tidak
2026-12-25 | Sebelum disetujui, Toolman melihat nama kelompok dan jumlah. Sesudahnya nama lengkap dan nomor inventaris | Jenis yang tercatat saat diajukan hanya pengisi sementara | tidak
2026-12-25 | Judul per tipe di tab Pinjam dihapus, kartu diurutkan menurut nama | Satu kelompok bisa berisi beberapa tipe, dan hampir setiap kartu akan berdiri sendiri di bawah judulnya | tidak
2026-12-25 | Satu jenis yang cocok dengan dua kelompok di `izin_siswa.csv` adalah galat | Menebak kelompoknya bisa salah tanpa terlihat | tidak
2026-12-25 | Lencana lewat batas jam untuk barang berkelompok tertulis "Setelah batas jam" tanpa jamnya | Jam batasnya bisa berasal dari jenis lain di kelompok itu | tidak
2026-12-25 | Saat unit dipindah ke jenis baru lewat `--perbarui`, kelompok dan batasnya ikut disalin | Tanpa itu, kartunya terpecah setelah aset dirapikan | tidak

**P41-B: tampilan Toolman, tahap 1**

2026-12-26 | Hitungan "Dipilih 3 dari 5", lencana "Belum dipilih", dan tombol "Pilihkan" berjalan di browser (Alpine lewat `JsContent`, `visibleJs`, `actionJs`), bukan `live()` | Isian unitnya sudah ada di browser. Dengan `live()` tiap centang menunggu server 160 sampai 180 ms di mesin yang sama, dan lebih lama di jaringan sekolah | tidak
2026-12-26 | Kelompok tanpa pilihan ditolak di formulir, dan pesannya muncul di centang "Tidak diberikan". `BorrowingWorkflow` tidak diubah | Pesan di daftar unit bisa berada di bawah lipatan layar bila daftarnya panjang. Layanan tetap menolak persetujuan tanpa satu unit pun | tidak
2026-12-26 | Alasan pendek ("Terpasang tetap") berasal dari tempat yang sama dengan kalimat `allocationBlockReason()`: `Asset::allocationBlockLabel()`. Kalimatnya tidak berubah | Satu urutan aturan, dua bentuk teks | tidak
2026-12-26 | Pabrikan tetap ada di nama ringkas: "Switch DGS-1100-08 D-Link" | Disetujui pemilik. Contoh di prompt tidak memakainya, tetapi aturannya hanya membuang bagian yang kosong | tidak
2026-12-26 | Jumlah ditulis "3x Switch" di semua layar dan pesan, sebelumnya "3 x Switch" | Mengikuti contoh di prompt | tidak
2026-12-26 | Label status di baris antrean dihapus bila sama dengan judul antreannya | Mengulang judul dan memakan lebar baris | tidak
2026-12-26 | Di laptop, daftar "Bisa dipinjamkan" yang lebih dari 6 unit digulir di dalam kotaknya. Di HP tidak | Disetujui pemilik. Judul kelompok berikutnya tetap terlihat, dan gulir bersarang sulit dipakai dengan jari | tidak
2026-12-26 | Antrean Menunggu pemeriksaan satu baris per transaksi. "Periksa sekaligus" menjadi tombol utama bila unitnya lebih dari satu; "Periksa" tetap ada dan unitnya dipilih di jendelanya, tanpa pilihan awal. Judul menghitung unit | Keputusan pemilik | tidak
2026-12-26 | Teks tur di langkah periksa menyebut memilih unit bila lebih dari satu | Jendela Periksa kini milik transaksi, bukan unit | tidak
2026-12-26 | Pencarian tidak diubah. Di Meja, mengetik nama ringkas lengkap ("Switch DGS-1100-08") tidak menemukan apa pun, karena nama di database memakai pemisah " - ". Mengetik model atau nomornya saja tetap berhasil. Katalog siswa mencari per kata, jadi tidak terdampak | Batas tugas: pencarian tidak berubah | tidak: dijawab pemilik, lihat tahap 2

**P41-B: tampilan Toolman, tahap 2**

2026-12-26 | Pencarian di Meja dibaca per kata dengan aturan yang sama seperti katalog siswa (`App\Support\KataCari`). Tiap kata harus cocok, boleh di tempat berbeda: nama siswa, kelas, nomor, atau barang. Pencarian di menu Pengajuan ikut per kata karena memakai kueri yang sama | Keputusan pemilik | tidak
2026-12-26 | Antrean kosong diringkas lewat CSS. Widget dan tabelnya tetap dirender, hanya disembunyikan | Pollingnya tetap jalan (2026-12-10), antrean berpindah sendiri tanpa memuat ulang halaman, dan jendela aksi di dalamnya sempat menutup setelah pekerjaan terakhir selesai | tidak
2026-12-26 | "Teratas untuk siswa" berarti unit aktif yang perlu verifikasi, berstatus Tersedia, berkondisi Baik atau Cukup, dan jenisnya dibuka untuk siswa | Unit lain tetap belum bisa dipinjam walaupun sudah diverifikasi | tidak
2026-12-26 | Di laptop, daftar unit di Tinjau digulir mulai dari 5 unit bila kelompoknya lebih dari satu, dan tingginya mengikuti tinggi layar | Judul dan lencana kelompok kedua harus utuh di 1536x730. Di layar yang lebih tinggi daftarnya lebih panjang | tidak
2026-12-26 | Tab lokasi di menu Aset turun ke baris kedua di laptop. Di HP deretan tab tetap digeser | Tujuh tab tidak muat satu baris, dan di HP akan memakan setengah layar | tidak

**P42: kelengkapan alat**

2026-12-26 | Template kelengkapan disimpan di `catalog_items.kelengkapan` (null = belum diisi, `[]` = tanpa kelengkapan), bukan di tabel paket | Paket belum dibuat, dan kelengkapan melekat pada jenis barangnya | ya
2026-12-26 | `borrowing_components` tanpa `component_catalog_item_id` dan `component_asset_id` | Adaptor dan kabel belum punya jenis katalog atau nomor inventaris sendiri. Keputusan pemilik | ya
2026-12-26 | Kelengkapan dicek saat Terima kembali, bukan saat pemeriksaan | Siswanya masih di tempat, jadi yang kurang langsung diketahui | tidak
2026-12-26 | Kelengkapan yang belum dicek menggagalkan penerimaan | Keputusan pemilik: siswa tidak boleh tertahan karena Toolman lupa mencentang | tidak
2026-12-26 | `returned_quantity` berarti yang kembali dalam keadaan baik. Adaptor rusak tercatat 0 | Jumlah awal untuk peminjam berikutnya dibaca dari sini | tidak
2026-12-26 | Terima susulan hanya untuk seluruh kekurangannya, tidak bisa dicicil | Satu kelengkapan satu baris; jumlah lebih dari satu jarang | ya
2026-12-26 | "Terakhir tercatat tidak ada" dibaca dari catatan terakhir yang jumlah diserahkannya lebih dari 0 | Tanpa itu, peminjam ketiga mulai dari jumlah Katalog lagi. Hilang sendiri setelah kelengkapannya diserahkan lagi | tidak
2026-12-26 | Penahanan (BR-068) hanya menolak pengajuan baru. Pengajuan yang sudah terkirim tetap diproses | Sama dengan aturan lewat tenggat. Disetujui pemilik, menunggu pengesahan sekolah | ya
2026-12-26 | Unit yang rusak sekaligus kurang kelengkapan baru bisa dicatat rusak setelah kelengkapannya selesai. Kerusakan yang sudah terlihat ditulis di Terima kembali | Keputusan pemilik. Catatannya memakai `inspections.notes` pada baris pengembalian, tidak ada kolom baru | tidak
2026-12-26 | Pemeriksaan tanpa catatan tidak menghapus catatan saat diterima, dan unit bercatatan tidak tercentang dari awal di Periksa sekaligus | Kerusakan yang sudah terlihat tidak boleh terlewat sebagai layak | tidak
2026-12-26 | Aksi massal "Buka untuk siswa" ditolak seluruhnya bila ada jenis yang kelengkapannya belum diisi, dan menyebut jenisnya | Keputusan pemilik. Tanpa itu aturan formulir bisa dilewati | tidak
2026-12-26 | Kelengkapan tidak diisi untuk bahan (Minta) | Bahan tidak dikembalikan | tidak
2026-12-26 | Saat unit dipindah ke jenis baru lewat `--perbarui`, kelengkapannya ikut disalin hanya bila semua jenis asalnya sama. Bila berbeda, menjadi belum diisi | Isinya tidak ditebak | tidak
2026-12-26 | Data demo dibiarkan "belum diisi" | Alur dan teks tur demo tidak berubah | ya
2026-12-26 | Host tepercaya dikosongkan di `TestCase::createApplication()` | Disimpan statis oleh `PeriksaHost`, jadi tes yang mengganti APP_ENV membocorkannya ke `LocalNetworkTest`. `PeriksaHost` tidak diubah | tidak
2026-12-26 | Isian wajib yang bergantung pada pilihan lain di Terima kembali dan Kelengkapan dinilai server (`rule('required')`), bukan `required()` | Atribut HTML-nya membuat browser menahan simpan dengan pesannya sendiri, jadi pesan yang menyebut unit dan kelengkapan tidak pernah tampil. Isian yang sedang disembunyikan juga bisa menahan simpan | tidak

**P42-B: Pinjaman saya**

2026-12-26 | Kelengkapan rusak tidak dihitung di "Bawa N barang ini ke Toolman". Bila semuanya rusak, judulnya "Temui Toolman, 1 kelengkapan rusak" | Disetujui pemilik. Barangnya biasanya sudah di tangan Toolman | tidak
2026-12-26 | Angka di judul menghitung buah, bukan baris: dua kabel yang kurang dari satu unit dihitung 2 | Disetujui pemilik. Sama dengan jumlah barang yang harus dibawa | tidak
2026-12-26 | Waktu kembali yang bukan hari ini menyebut harinya: "Kembalikan Senin sebelum 15.00". Mulai tujuh hari ke depan memakai tanggal | Disetujui pemilik. Jam saja bisa dikira hari ini | tidak
2026-12-26 | Lencana tambahan "Belum kembali" dan "Rusak" per unit | Disetujui pemilik. "2 dari 5 unit belum kembali" tidak menjawab unit yang mana | tidak
2026-12-26 | Foto hanya tampil bila unitnya punya foto | Disetujui pemilik. Kotak kosong memakan tempat di HP | tidak
2026-12-26 | Unit yang diserahkan tanpa kelengkapan tetap disebut: lencana "Tanpa adaptor" dan "Adaptor tidak ikut diserahkan" di rincian | Sebelumnya hanya yang jumlahnya lebih dari 0 yang tampil, jadi unitnya seperti terlewat. Siswa tetap tidak ditagih | tidak
2026-12-26 | `BlokirPinjam` membawa judul, penjelasan, dan daftar kelengkapan untuk layar. `pesan` tetap ada untuk penolakan dan notifikasi | Layar tidak mengurai teks. Aturan penahanan tidak berubah | tidak

**P42-C: kelengkapan rusak ke Kaprog**

2026-12-26 | Status baru `damaged_confirmed`, terpisah dari `damaged` | `damaged` berarti masih kewajiban siswa dan menahan pemeriksaan. Yang dilaporkan sudah selesai bagi siswa | tidak
2026-12-26 | Laporan memakai `inspect()` dan `forward()` yang ada, dalam satu transaksi database. Urutan kuncinya transaksi, item, aset, kelengkapan, lalu kasus | Aturan rusak dan penerusan tetap di satu tempat | tidak
2026-12-26 | Admin ikut boleh melapor | Keputusan pemilik. Admin bisa menjalankan semua aksi Toolman | tidak
2026-12-26 | Satu laporan untuk satu unit, dan semua kelengkapannya yang rusak harus dipilih bersama | Disetujui pemilik. Penyebab tiap unit bisa berbeda, dan satu unit hanya punya satu kasus | tidak
2026-12-26 | Dugaan penyebab hanya ada di laporan kelengkapan, tidak di jendela Periksa | Di luar permintaan. Kolomnya sudah ada di kasusnya bila nanti diperlukan | ya
2026-12-26 | Kasus dari laporan ini tidak lewat antrean "Rusak, belum diteruskan" | Langsung diteruskan. Toolman membacanya di menu Tindak lanjut | tidak
2026-12-26 | Pengganti ditanyakan di formulir Aset, wajib, tanpa pilihan awal. Kasus yang ditutup tanpa perbaikan tidak menanyakannya | Asetnya layak lagi lewat formulir itu, dan kasusnya tertutup di sana | tidak
2026-12-26 | Isi dugaan penyebab masuk audit log, keterangan siswa tidak | Keterangan siswa bisa berisi hal pribadi | tidak

**Foto kerusakan**

2026-12-26 | Foto kerusakan punya tabel sendiri dan disk privat, tidak memakai `photos` | Disetujui pemilik. Foto barang ada di disk public dan bisa dibuka siapa pun yang punya alamatnya | tidak
2026-12-26 | Izinnya mengikuti izin membuka kasus. Kaprog baru melihat fotonya setelah kasusnya diteruskan | Tidak ada aturan izin kedua yang bisa berbeda | tidak
2026-12-26 | Foto disimpan `FollowUps::open()` saat kasusnya dibuat, dan tidak ada fungsi menambah, mengganti, atau menghapusnya | Keputusan pemilik. Foto menyusul belum dibuat | ya
2026-12-26 | Foto kerusakan ikut terhapus di `pikat:reset-bersih --simpan-aset` | Foto itu milik kasusnya, bukan asetnya | tidak
2026-12-26 | Jumlah foto masuk audit log, alamat berkasnya tidak | Sama dengan foto profil | tidak

**P43: notifikasi real time dengan Reverb**

2026-12-26 | WebSocket dengan polling sebagai cadangan, menggantikan "Polling, bukan WebSocket" (P32). Laravel Reverb di container sendiri, saklar `PIKAT_REALTIME` bawaan mati, profil compose `realtime`. Nilai polling tidak berubah | Permintaan pemilik: antrean dan lonceng berubah dalam 2 detik. Polling tetap menangkap perubahan yang tidak mengirim notifikasi | tidak
2026-12-26 | Browser menyambung langsung ke container `reverb`, tidak lewat Apache | Apache memakai prefork, jadi satu WebSocket menahan satu dari 150 proses | tidak
2026-12-26 | Siaran kosong di kanal private per pengguna. Isinya diambil lewat permintaan Livewire biasa. Kanal hanya untuk pemiliknya, dan ditolak bila akunnya diarsipkan | Tidak ada nama siswa atau barang di jalur baru, dan izin tetap diperiksa di satu tempat | tidak
2026-12-26 | Event sendiri (`AdaKabarBaru`), bukan turunan `DatabaseNotificationsSent` milik Filament. Nama dan kanalnya sama | Event Filament menyiarkan sebelum commit dan tetap menyiarkan walau transaksinya batal. Turunannya hanya bisa satu kanal, jadi lima Toolman berarti lima kali batas waktu | tidak
2026-12-26 | Sinyal dikirim `SinyalRealtime` lewat `DB::afterCommit` dengan penangkap galat sendiri, bukan `ShouldRescue`. Setelah satu kegagalan, sinyal dilewati 30 detik dan hanya satu baris log ditulis, tanpa kunci | `ShouldRescue` menulis jejak galat penuh untuk tiap transaksi, dan setiap tombol akan menunggu Reverb | tidak
2026-12-26 | Batas waktu 1 detik dipasang di `options.timeout`, bukan hanya `client_options` | Pustaka Pusher menimpa `client_options.timeout` dengan 30 detik. Terukur 30.001 ms menjadi 1.001 ms | tidak
2026-12-26 | `dns_opt` timeout 1 detik di `app` dan `scheduler` | Nama container yang mati dicari ke DNS luar. Terukur sampai 4 detik tanpa batas ini | tidak
2026-12-26 | Pendengar WebSocket bawaan lonceng Filament dimatikan, diganti `public/js/pikat-realtime.js` untuk lonceng dan halaman | Filament hanya memasang pendengarnya bila lonceng sudah berisi, jadi notifikasi pertama siswa baru tidak terdengar | tidak
2026-12-26 | Penyegaran halaman memakai penahan milik `pikat-polling.js`. Yang tertunda dijalankan sekali setelah jendela ditutup atau kursor keluar dari isian. Sinyal dalam 300 ms digabung | Isian yang sedang diketik tidak boleh tertimpa | tidak
2026-12-26 | Setelah koneksi putus lalu tersambung lagi, lonceng dan halaman disegarkan sekali | Sinyal selama putus tidak diulang oleh Reverb | tidak
2026-12-26 | Halaman login tidak membuka koneksi. Echo dikunci ke transport `ws` dan `wss` | Tanpa itu pustaka Pusher mencoba server pusher.com saat WebSocket gagal | tidak
2026-12-26 | Container `reverb` memakai `CACHE_STORE=array` | Reverb membaca cache tiap 5 detik dan berhenti bila databasenya hilang. Akibatnya `reverb:restart` tidak berlaku; pakai `docker compose restart reverb` | tidak
2026-12-26 | Ekstensi `pcntl` ditambahkan ke image | `reverb:start` langsung gagal tanpa konstanta SIGINT dan SIGTERM | tidak
2026-12-26 | `bin/siapkan-env realtime` dan `realtime-mati` hanya mengubah baris miliknya. Mode `demo` dan `production` membawa kunci Reverb lama, tetapi saklarnya kembali mati | Menyalakan fitur tidak boleh mengembalikan pengaturan lain ke template | tidak
2026-12-26 | Ringkasan dan Pesan siswa tidak ikut disegarkan oleh sinyal | Di luar permintaan. Ringkasan tetap polling | ya: bila Kaprog perlu Ringkasan real time

**P44: pembaruan paket keamanan**

2026-12-26 | Image dipin: php:8.4.29-apache dan composer:2.11.4, menggantikan versi keduanya di baris 2026-12-06. Image lain tetap | Pembaruan keamanan bersama 32 paket Composer. Tidak ada versi mayor yang naik | tidak
2026-12-26 | Catatan 2026-12-09 bahwa `TRUSTED_PROXIES=*` hanya memercayai penyambung langsung baru benar sejak PIKAT memakai laravel/framework 13.49.0 (perbaikannya masuk di 13.45.0). Di 13.44.1 `*` memercayai seluruh rantai X-Forwarded-For. Dikunci dengan tes | Diuji di kedua versi dengan `X-Forwarded-For: 1.2.3.4, 203.0.113.9`: versi lama membaca 1.2.3.4, versi baru 203.0.113.9. Sebelum diperbarui, IP di demo bisa dipalsukan pengunjung | tidak

**P45: rekap KIR dan KIA**

2026-12-26 | `openspout/openspout` ^4.33 menjadi dependensi langsung untuk menulis .xlsx | Sudah ada di `composer.lock` (4.33.1, dibawa Filament), jadi tidak ada paket baru. PhpSpreadsheet dan pembuat PDF tidak dipasang | tidak
2026-12-26 | Kolom No. Kode Barang, Harga, Suplier, dan Sumber Dana sengaja kosong. No. Seri diisi hanya untuk baris berisi satu unit | PIKAT tidak menyimpan datanya. Nomor inventaris PIKAT bukan kode barang pemerintah | ya: bila sekolah punya datanya
2026-12-26 | Yang dihitung semua aset aktif di lokasi itu sendiri, apa pun status operasionalnya. Lokasi induk tidak menjumlahkan turunannya | Barang yang dipinjam atau rusak tetap milik ruangannya, dan tidak ada unit yang terhitung dua kali | tidak
2026-12-26 | Baris diurutkan menurut kelompok, kategori, nama, pabrikan, lalu model. Yang masih sama mengikuti id aset terkecil | Hasilnya sama dengan urutan di contoh rekap sekolah | tidak
2026-12-26 | Unit yang belum diperiksa masuk Jumlah, lalu disebut di Keterangan (KIR) atau di akhir Spesifikasi (KIA), juga di baris JUMLAH | Formatnya hanya punya B, KB, dan RB. Tanpa catatan ini jumlahnya tampak salah | tidak
2026-12-26 | Nama dan NIP penanda tangan hanya di database, tidak di kode, config, tes, atau dokumen. Audit log mencatat nama, sedangkan NIP hanya "diubah" | Repo ini publik, dan NIP adalah data pribadi | tidak
2026-12-26 | Akun ruang demo tidak bisa mengatur penanda tangan | Isinya dipakai bersama, jadi ketikan satu pengunjung akan terlihat semua orang | tidak
2026-12-26 | `rekap_penanda_tangan` dipertahankan `pikat:reset-bersih` | Itu pengaturan sekolah, bukan data operasional | tidak
2026-12-26 | Unduhan rekap tidak dicatat di audit log | `AuditLogger` hanya dipakai untuk perubahan data, tidak untuk aksi baca | tidak
2026-12-26 | Blok tanda tangan bisa terbelah di antara dua halaman | openspout tidak bisa mengatur pemisah halaman. Cara menggesernya ada di PENGOPERASIAN | tidak

**Guru dan Kaprog sebagai peminjam (P47)**

2026-12-26 | "Khusus Guru dan Kaprog" adalah tanda per unit (`assets.khusus_guru`), bukan per jenis | Satu jenis bisa berisi unit untuk siswa dan unit yang hanya untuk guru. Dari 391 unit yang akan dibuka, 63 berada di jenis yang sudah terbuka untuk siswa | tidak
2026-12-26 | Guru dan Kaprog memakai panel peminjam `/siswa`, tanpa panel baru | Halaman dan alurnya sama, dan tautan notifikasi sudah menunjuk ke sana | tidak
2026-12-26 | Kaprog yang sudah masuk lalu membuka alamat `/` mendarat di Katalog | `/` mengarah ke `/siswa`, dan Kaprog sekarang boleh membukanya. Dari `/admin/login` tetap ke Ringkasan. **Diganti P48**, lihat di bawah | tidak
2026-12-26 | Guru dan Kaprog tidak ditahan dan tidak kena sanksi. Aturannya di `User::terkenaPenahanan()` | Diputuskan pemilik. Mereka tetap mendapat notifikasi terlambat, dan Toolman tetap melihat barangnya belum kembali | tidak
2026-12-26 | Kasus kerusakan milik Kaprog ditangani Admin atau Kaprog lain, dan Admin ikut diberi tahu | Orang tidak memutuskan kasusnya sendiri. Bila hanya ada satu Kaprog, kasusnya tetap ada yang menangani | tidak
2026-12-26 | Kaprog boleh membuka kasusnya sendiri tanpa dugaan penyebab, keterangan peminjam, dan catatan tambahan | Tiga bagian itu hanya untuk petugas dan tidak pernah tampil ke peminjamnya (BR-052e) | tidak
2026-12-26 | Scope katalog dan `LoanGroups` meminta peminjamnya sebagai parameter wajib | Tempat yang lupa diperbarui langsung galat, bukan membocorkan barang guru ke siswa | tidak
2026-12-26 | Jenis yang semua unitnya "Tidak dapat dipakai" juga disembunyikan dari katalog Guru dan Kaprog | Semua jenis terbuka untuk mereka, jadi katalognya akan memuat belasan kartu "Tersedia 0" | tidak
2026-12-26 | Kartu dan daftar "Sedang dipinjam" siswa tidak menghitung unit khusus guru | Siswa tidak perlu tahu unit yang tidak bisa ia pinjam | tidak
2026-12-26 | "Jadikan terpasang tetap" tidak menghapus tanda khusus guru | Bila unitnya dibuka lagi lewat jalur lain, unit itu tidak mendadak tampil ke siswa | tidak
2026-12-26 | Akun ruang demo tidak bisa menjalankan aksi massal penempatan atau membuat akun Guru | Aset dipakai bersama semua pengunjung, dan ruang demo hanya berisi Siswa, Toolman, dan Kaprog | tidak
2026-12-26 | Migrasi peran dilewati bila tabel `roles` kosong | Instalasi baru membuat kelima peran lewat `pikat:setup` atau seeder | tidak

**Notifikasi HP lewat PWA dan Web Push (P48)**

2026-12-26 | Pengiriman dikerjakan container `worker` sendiri lewat antrean `database`, sedangkan `QUEUE_CONNECTION` tetap `sync` | Mengirim langsung, `defer()`, atau `afterResponse` di Apache mod_php bisa membuat browser ikut menunggu layanan push. Pekerjaan lain tidak perlu berpindah ke antrean | tidak
2026-12-26 | Service worker tidak punya handler `fetch` dan tidak menyimpan halaman apa pun, jadi PIKAT tidak bisa dibuka tanpa jaringan | Halamannya berisi data siswa dan token CSRF, dan HP bisa dipakai bergantian | tidak
2026-12-26 | `/sw.js` disajikan rute Laravel dengan `no-cache`, bukan berkas di `public/` | Cloudflare menyimpan berkas `.js`, sehingga HP bisa memakai versi lama setelah pembaruan | tidak
2026-12-26 | Isi layar kunci bawaan "Buka PIKAT untuk melihat rinciannya.", dan tiap jenis harus menimpanya sendiri untuk lebih rinci. Sanksi dijatuhkan dan sanksi dicabut sama-sama berjudul "Kabar tentang pinjamanmu" | Layar kunci bisa dibaca orang lain. Jenis baru yang lupa diatur tetap aman. "Sanksi dicabut" juga memberi tahu bahwa pernah ada sanksi | tidak
2026-12-26 | Alamat push hanya diterima dari `fcm.googleapis.com`, `updates.push.services.mozilla.com`, `web.push.apple.com`, `*.push.apple.com`, dan `*.notify.windows.com`. Diperiksa saat mendaftar dan sebelum mengirim, tanpa redirect | Alamatnya datang dari browser. Tanpa daftar ini, pemilik akun bisa menyuruh server memanggil alamat di jaringan dalam. Browser dengan layanan push lain tidak didukung | tidak
2026-12-26 | Kabar untuk peran (`kePeran()`) saling menggantikan per jenis di HP, untuk Toolman, Kaprog, dan Admin. Kabar untuk peminjam tampil satu per satu | 30 siswa yang mengajukan bersamaan tidak menjadi 30 notifikasi. Antreannya tetap lengkap di PIKAT | tidak
2026-12-26 | Header `Topic` berisi hash nama jenisnya, bukan namanya | Header itu terbaca layanan push, sedangkan isi notifikasinya terenkripsi | tidak
2026-12-26 | Satu pekerjaan per perangkat, dan isinya terenkripsi di `jobs` dan `failed_jobs` | Perangkat yang gagal dicoba lagi tanpa mengirim ulang ke yang lain, dan tabelnya tidak membocorkan isi | tidak
2026-12-26 | Tautan notifikasi membawa path beserta query dan fragmennya, tanpa domain | Tautan yang sudah ada memakainya untuk membuka bagian yang tepat | tidak
2026-12-26 | `/` membawa pengguna yang sudah masuk ke panel utamanya. Tamu tetap ke `/siswa` | Ikon di layar utama membuka `/`. Tanpa ini Kaprog selalu mendarat di Katalog. Menggantikan keputusan P47 | tidak
2026-12-26 | `pikat:reset-bersih` menghapus semua langganan, termasuk milik Admin | Data operasional dimulai dari nol. Admin menyalakan saklarnya sekali lagi | tidak
2026-12-26 | Selama `PIKAT_PUSH` mati, Keluar dan ganti akun tidak melepas langganan | Syaratnya tidak ada query tambahan saat mati. Cara mengosongkannya sebelum dinyalakan lagi ada di RUNBOOK | tidak
2026-12-26 | "Ingat saya" dan umur sesi tidak diubah | Keputusan terpisah milik pemilik | ya: bila pengguna HP keberatan masuk berulang kali
2026-12-27 | P50: Meja Toolman dibagi dua, orang yang menunggu di kiri, stok dan verifikasi di kanan. Tombol penuh hanya untuk yang ditunggu orang atau terlambat | Pekerjaan yang ditunggu orang mendapat ruang terbesar, dan makin sedikit yang menonjol makin cepat memilih | ya: bila Toolman lebih sering mengerjakan stok
2026-12-27 | Kepala panel biru tua `#064E77`, dan emas `#F2B705` hanya di sana untuk jumlah notifikasi dan cincin fokus | PIKAT dikenali tanpa logonya. Cincin fokus biru tidak terbaca di atas biru tua | tidak
2026-12-27 | Barang tanpa foto memakai siluet yang dipilih dari nama tipe saja. Merek dan model tidak dicocokkan | Orang mengenali alat dari bentuknya. Kata di nama model bisa memberi gambar yang salah | tidak
2026-12-27 | Tipe tanpa siluet menampilkan namanya. ONT memakai siluet Router, Wire Stripper dan Tang Crimping dibedakan | Dua barang berbeda dengan gambar sama menyesatkan. Wire Stripper dan Tang Crimping tampil bersama di Katalog siswa | ya: tambah siluet di `SiluetAlat` bila diminta
2026-12-27 | Gambar baris Meja memakai barang pertama yang berlaku di antrean itu, bukan barang pertama transaksi | Barang pertama bisa sudah ditolak atau selesai diperiksa | tidak
2026-12-27 | Kartu Katalog hanya memuat yang dipakai untuk memilih. "Sudah diajukan atau dipinjam" di Rincian, "Jatah untuk barang ini sudah penuh" tetap di kartu | Kartu sama tinggi dan lebih cepat dipindai. Yang menjelaskan hilangnya tombol tetap terlihat | ya: bila siswa sering mengajukan barang yang sama dua kali
2026-12-27 | Waktu kembali diatur dengan pilihan 1, 2, 3 jam, penggeser, dan tombol 15 menit. Tombol "Sekarang" dihapus | Lama pinjam di lab hampir selalu 2 atau 3 jam. Jam sekarang tertulis di ujung penggeser | tidak
2026-12-27 | Tambah waktu yang disetujui setelah telat dihitung dari sekarang dan ditulis "1 jam lagi" | "Tambah 1 jam" salah, karena jarak dari waktu kembali lama lebih panjang | tidak
2026-12-27 | Pengatur jam diuji manual di browser. Tidak ada paket tes browser yang ditambah | Permintaan pemilik. Batas waktunya tetap diperiksa server dan punya tes | ya: pasang pest-plugin-browser bila pengatur jam sering berubah
2026-12-27 | "Data acuan" terlipat hanya di browser yang belum pernah membuka PIKAT | Filament menyimpan keadaan menu di browser. Mengosongkannya paksa akan menghapus pilihan pengguna | tidak
