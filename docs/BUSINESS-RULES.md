# PIKAT — Business Rules

**Versi:** 1.0  
**Status:** Baseline aturan bisnis MVP

## 1. Identitas barang

- BR-001: Setiap aset individual memiliki Inventory Number unik.
- BR-002: Serial Number hanya diisi jika diketahui; tidak boleh dibuat-buat.
- BR-003: Barang kuantitas menggunakan master katalog, satuan, lokasi stok, dan saldo.
- BR-004: Paket praktik adalah template komponen, bukan otomatis aset fisik.
- BR-005: Kategori, lokasi, manufacturer, kondisi, dan status harus berasal dari master data yang dikelola.

## 2. Pelacakan

- BR-010: `individual` berarti satu unit fisik per record `assets`.
- BR-011: `quantity` berarti barang dicatat berdasarkan jumlah dan satuan.
- BR-012: Bahan habis pakai dicatat keluar sebagai konsumsi.
- BR-013: Barang reusable berbasis jumlah harus mencatat jumlah keluar dan kembali.
- BR-014: Item consumable tidak diwajibkan kembali.
- BR-015: Item reusable tidak boleh ditutup sebelum jumlah yang diwajibkan kembali atau memiliki penyelesaian yang disetujui Toolman.

## 3. Ketersediaan

- BR-020: Aset individual hanya dapat dialokasikan jika aktif, layak (`condition_status` bukan `damaged` atau `unknown`), dan tidak sedang dialokasikan ke transaksi lain.
- BR-021: Aset dengan status operasional `borrowed`, `maintenance`, `unusable`, `pending_inspection`, `charging`, atau `permanent_placement` tidak tersedia untuk peminjaman. Hanya `ready` yang dapat dialokasikan.
- BR-022: Stok quantity tidak boleh negatif.
- BR-023: Ketersediaan harus diperiksa ulang saat approval dan checkout.
- BR-024: Persetujuan tidak sama dengan serah-terima.

## 4. Pengajuan dan persetujuan

- BR-030: Akun siswa dan Guru dibuat manual oleh Admin/Toolman.
- BR-030a: Peminjam adalah siswa, Guru, dan Kaprog. Alurnya sama: ajukan, disetujui Toolman, diserahkan, dikembalikan, diperiksa. Toolman dan Admin tidak meminjam.
- BR-030b: Siswa meminjam jenis yang dibuka untuk siswa, dan hanya unit tanpa tanda "Khusus Guru dan Kaprog". Guru dan Kaprog meminjam semua jenis pinjaman yang aktif dan semua unit yang layak. Barang habis pakai sama untuk semua peminjam.
- BR-030c: Unit "Terpasang tetap", perlu verifikasi, rusak, atau diarsipkan tidak bisa dipinjam siapa pun (BR-020, BR-021).
- BR-030d: Yang menentukan unit mana yang boleh diberikan adalah pemilik pengajuan, bukan petugas yang menyetujui. Mengubah tanda unit tidak memengaruhi pinjaman yang sudah disetujui.
- BR-030e: Tiap peminjam hanya melihat pinjamannya sendiri. Kaprog juga tidak melihat pengajuan orang lain.
- BR-031: Siswa dapat memiliki beberapa transaksi aktif.
- BR-032: Setiap transaksi dapat berisi beberapa item.
- BR-033: Setiap pengajuan diperiksa Toolman.
- BR-034: Penolakan harus mencantumkan alasan. Pengecualian: sisa unit pada persetujuan sebagian (BR-039c) ditolak tanpa alasan tertulis.
- BR-035: Tenggat yang berlaku adalah tenggat yang disetujui Toolman (`approved_due_at`).
- BR-036: Pengajuan baru tidak dapat dibuat oleh siswa dengan restriction aktif.
- BR-037: Siswa dapat meminta perpanjangan; perubahan tenggat hanya berlaku setelah disetujui Toolman.
- BR-038: Siswa memilih kelompok barang dan jumlahnya, bukan unit atau mereknya. Jenis terbuka dengan `kelompok_siswa` yang sama adalah satu pilihan. Tanpa kelompok, satu jenis satu pilihan.
- BR-038a: Toolman boleh memberi unit dari jenis mana pun di kelompok yang sama. Jenis yang ditutup tidak bisa dipilih, kecuali jenis itu sudah tercatat di pengajuan sebelum ditutup.
- BR-038b: Nama kelompok disalin ke transaksi saat diajukan, jadi perubahan kelompok tidak mengubah riwayat.
- BR-038c: Batas jam pinjam sebuah kelompok adalah yang paling awal di antara jenis terbukanya.
- BR-039: Satu siswa memegang paling banyak 5 unit per kelompok. Yang dihitung: unit diajukan, disetujui, dan dipinjam di semua transaksinya, ditambah yang sedang diajukan.
- BR-039a: "Maksimal unit per siswa" di Katalog mengalahkan angka 5. Dalam satu kelompok yang berlaku adalah angka terkecil di antara jenis yang terisi. Angka 5 hanya dipakai bila semua jenis di kelompok itu kosong.
- BR-039b: Satu pengajuan paling banyak 20 unit, untuk semua peminjam.
- BR-039c: Toolman boleh menyetujui kurang dari yang diminta. Baris sisanya berstatus Ditolak tanpa aset. Bila tidak ada satu pun yang diberikan, Toolman harus memakai Tolak dengan alasan.
- BR-039d: BR-039 dan BR-039a hanya untuk siswa. Guru dan Kaprog dibatasi oleh unit yang tersedia dan BR-039b.

## 5. Checkout

- BR-040: Barang dianggap dipinjam setelah serah-terima dicatat.
- BR-041: Checkout mencatat petugas, waktu, kondisi awal, dan jumlah yang benar-benar diberikan.
- BR-042: Kelengkapan dari Katalog (dan komponen paket, bila nanti dibuat) disalin menjadi snapshot transaksi agar perubahan template tidak mengubah transaksi lama.
- BR-042a: Toolman boleh mengurangi jumlah kelengkapan atau menambah yang lain untuk satu transaksi. Hanya yang benar-benar diserahkan yang ditagih.
- BR-042b: Bila kelengkapan terakhir unit itu ditutup tanpa barangnya, jumlah awalnya mengikuti yang masih ada (biasanya 0), supaya peminjam berikutnya tidak menanggungnya.
- BR-042c: Jenis baru dibuka untuk siswa setelah kelengkapannya diisi atau dinyatakan "Tanpa kelengkapan". Jenis yang sudah terbuka tetap terbuka. `pikat:izin-siswa` hanya memberi peringatan.
- BR-043: Pengurangan stok dan perubahan status aset harus atomik dengan pencatatan transaksi.

## 6. Return dan inspection

- BR-050: Waktu barang diterima secara fisik berbeda dari waktu pemeriksaan selesai.
- BR-051: Barang yang diterima belum otomatis tersedia kembali.
- BR-052: Kelengkapan yang belum kembali diberi status `pending_verification`; jangan langsung dinyatakan hilang.
- BR-052a: Tiap kelengkapan dicek saat barang diterima: lengkap, belum kembali, atau rusak (catatan wajib). Yang belum dicek menggagalkan penerimaan, tidak dianggap belum kembali.
- BR-052b: Selama ada kelengkapan yang belum kembali atau rusak, unitnya tidak bisa diperiksa dan tidak tersedia. Unit lain di transaksi itu tetap bisa diperiksa.
- BR-052c: Toolman menyelesaikannya dengan Terima susulan, atau Tutup tanpa kelengkapan dengan alasan wajib. Pelaku, waktu, dan alasannya tercatat.
- BR-052d: Kelengkapan yang rusak juga bisa dilaporkan ke Kaprog. Dalam satu langkah, kelengkapannya tertutup, unitnya selesai diperiksa dengan hasil rusak, dan satu kasus Tindak Lanjut diteruskan. Dugaan penyebab wajib dipilih; keterangan siswa opsional. Satu laporan untuk satu unit, berisi semua kelengkapannya yang rusak. Ditolak bila kelengkapan lain di unit itu belum kembali.
- BR-052e: Dugaan penyebab, keterangan siswa, dan catatan kerusakan hanya untuk petugas. Tidak ditampilkan ke siswa dan tidak menimbulkan denda, sanksi, atau kewajiban mengganti (BR-067).
- BR-052f: Saat aset yang kelengkapannya dilaporkan rusak dicatat layak lagi, petugas menyatakan apakah penggantinya sudah ada. Bila belum, Serahkan berikutnya mulai dari jumlah yang masih baik.
- BR-052g: Foto kerusakan opsional, paling banyak 3 per kasus, dan hanya memuat barangnya, bukan wajah siswa. Yang bisa membukanya hanya petugas yang boleh membuka kasusnya. Fotonya masuk bersama laporan dan tidak berubah sesudahnya. Lokasi dan metadata lain dibuang.
- BR-052h: Kasus kerusakan dari pinjaman seorang Kaprog ditangani Admin atau Kaprog lain. Kaprog itu boleh membuka kasusnya, tanpa dugaan penyebab, keterangan peminjam, dan catatan tambahan. Notifikasinya juga dikirim ke Admin.
- BR-053: Kondisi rusak harus dicatat dan dapat memicu maintenance.
- BR-054: Aset individual baru kembali `ready` setelah pemeriksaan selesai dan dinyatakan layak.
- BR-054a: Beberapa unit dari satu transaksi boleh diperiksa sekaligus hanya bila semuanya layak dengan kondisi yang sama. Unit rusak diperiksa satu per satu.
- BR-055: Pemeriksaan internal yang tertunda bukan keterlambatan siswa jika barang diserahkan tepat waktu. Kelengkapan yang kurang juga tidak mengubah waktu terima: unit yang kembali tepat waktu tidak dinilai terlambat.
- BR-056: Transaksi hanya selesai jika semua item telah diselesaikan, dikembalikan, dikonsumsi sesuai aturan, atau memiliki resolusi yang disetujui Toolman.

## 7. Restriction

> Catatan: BR-060 dan bagian 9 adalah rancangan awal. Yang berlaku sejak 30 November 2026 adalah sanksi keterlambatan di `DECISIONS.md` (P10): barang lewat tenggat yang belum kembali menahan pengajuan, dan pengembalian terlambat menimbulkan sanksi 24 jam yang mulai saat siswa menekan Pinjam atau Minta. "Kewajiban pengembalian" di BR-060 berarti unitnya, bukan kelengkapannya.

- BR-060: Restriction aktif segera setelah waktu melewati tenggat yang disetujui, tanpa grace period, jika masih ada kewajiban pengembalian yang belum dipenuhi.
- BR-060a: Penahanan dan sanksi hanya untuk siswa. Guru dan Kaprog yang terlambat atau kelengkapannya kurang tetap bisa mengajukan, dan tidak dibuatkan sanksi. Kewajiban mengembalikannya tetap tercatat.
- BR-060b: Saat waktu kembali lewat, Toolman dan peminjamnya masing-masing diberi tahu satu kali per waktu kembali. Bila tambah waktu disetujui lalu lewat lagi, keduanya diberi tahu sekali lagi.
- BR-061: Sistem memeriksa restriction sebelum menerima pengajuan baru.
- BR-062: Satu transaksi terlambat dapat memicu restriction siswa walaupun siswa memiliki transaksi lain yang masih berjalan.
- BR-063: Beberapa transaksi aktif diperbolehkan selama tidak ada restriction dan barang tersedia.
- BR-064: Hanya role Toolman yang dapat melepas restriction.
- BR-065: Pelepasan wajib mencatat alasan, aktor, dan waktu.
- BR-066: Restriction tidak menghapus atau mengubah transaksi sumber.
- BR-067: Tidak ada denda atau sanksi tambahan tanpa keputusan resmi sekolah.
- BR-068: Siswa yang kelengkapan pinjamannya belum kembali atau rusak belum bisa mengajukan Pinjam atau Minta. Yang rusak tidak menahan lagi setelah dilaporkan ke Kaprog. **Disetujui pemilik 26 Desember 2026, menunggu pengesahan sekolah.**
  - Ini kewajiban yang belum selesai, bukan hukuman: tanpa hitung mundur, tanpa denda, tanpa kewajiban mengganti, dan lepas sendiri begitu semuanya diselesaikan.
  - Dinilai setelah "lewat tenggat" dan sebelum sanksi yang berjalan. Penolakannya tidak memulai sanksi yang menunggu.
  - Pengajuan yang sudah terkirim tetap diproses Toolman.
  - Dimatikan lewat `PIKAT_TAHAN_KELENGKAPAN=false`. Pencatatan dan penyelesaiannya tetap jalan.

## 8. Audit dan integritas

- BR-070: Aksi sensitif harus memiliki audit log.
- BR-071: Stock movement yang sudah diposting tidak dihapus; koreksi melalui adjustment.
- BR-072: Record yang memiliki histori transaksi diarsipkan, bukan hard delete.
- BR-073: Operasi stok, checkout, allocation, dan return menggunakan database transaction serta locking yang sesuai.
- BR-074: Scheduler restriction harus idempotent.
- BR-075: Semua waktu disimpan konsisten dan ditampilkan dengan zona `Asia/Jakarta`.
- BR-076: Notifikasi HP dikirim ke penerima yang sama persis dengan lonceng, dan hanya ke perangkat yang dinyalakan sendiri oleh pemilik akunnya.
  - Layar kunci tidak memuat nama orang, kelas, alasan, isi pesan, atau kata sanksi. Nama barang boleh.
  - Akun arsip, akun ruang demo, dan akun yang wajib ganti kata sandi tidak mendapatkannya.
  - Langganan perangkat dihapus saat dimatikan, saat Keluar, saat akun lain masuk di perangkat itu, dan saat akunnya diarsipkan, dihapus, atau diatur ulang kata sandinya oleh petugas. Mengganti kata sandi sendiri menghapus langganan di perangkat lain.
- BR-077: Kegagalan mengirim notifikasi HP tidak pernah membatalkan atau menunda pengajuan, persetujuan, serah terima, atau pengembalian.

## 9. Pseudocode restriction

```text
FOR each borrowing:
    IF current_time > approved_due_at
       AND outstanding_return_obligation_exists
       AND no active restriction exists for trigger:
           create active restriction for borrower
           record trigger borrowing
           write audit log

WHEN student submits new borrowing:
    IF active restriction exists:
        reject submission
        show restriction reason and trigger
    ELSE:
        continue validation

WHEN Toolman releases restriction:
    require release reason
    mark restriction as released
    record Toolman and release timestamp
    write audit log
```

`outstanding_return_obligation_exists` harus menghitung kewajiban berdasarkan tipe item:
- Aset individual: belum diterima secara fisik.
- Quantity reusable: jumlah yang wajib kembali masih belum diterima.
- Consumable: tidak memiliki kewajiban kembali.
- Pemeriksaan internal setelah penerimaan fisik: bukan kewajiban siswa yang terlambat.

## 10. Keputusan yang masih memerlukan kebijakan sekolah
- Batas maksimum jumlah item per transaksi.
- Aturan perpanjangan berulang.
- Prosedur resolusi barang hilang/rusak.
- Format final Inventory Number.
- Daftar master kategori/lokasi/kondisi.
- Apakah Toolman boleh menutup kewajiban yang tidak dapat dipenuhi setelah proses klarifikasi formal.
