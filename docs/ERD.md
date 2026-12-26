# PIKAT — Entity Relationship Design

**Versi:** 1.0  
**Database target:** PostgreSQL  
**Status:** Baseline desain; detail kolom dapat disesuaikan saat migration design tanpa mengubah business rules.

## 1. Prinsip desain

1. `catalog_items` adalah master definisi barang.
2. `assets` menyimpan unit fisik yang dilacak individual.
3. `stock_balances` menyimpan saldo barang yang dilacak kuantitas.
4. `borrowings` adalah header transaksi.
5. `borrowing_items` menyimpan item transaksi, baik individual maupun quantity.
6. `packages` adalah template komposisi; bukan aset fisik.
7. Bahan habis pakai dan barang reusable berbasis quantity dibedakan dengan aturan katalog.
8. Status transaksi, status aset, kondisi fisik, dan status stok tidak boleh dicampur.
9. Histori transaksi dan stock movement tidak dihapus permanen.

## 2. ERD

```mermaid
erDiagram
    ROLES ||--o{ USERS : assigns
    USERS ||--o{ BORROWINGS : submits
    USERS ||--o{ APPROVALS : decides
    USERS ||--o{ INSPECTIONS : performs
    USERS ||--o{ USER_RESTRICTIONS : receives
    USERS ||--o{ AUDIT_LOGS : creates
    USERS ||--o{ PUSH_SUBSCRIPTIONS : registers

    CATEGORIES ||--o{ CATALOG_ITEMS : classifies
    MANUFACTURERS o|--o{ CATALOG_ITEMS : identifies
    CATALOG_ITEMS ||--o{ ASSETS : has_units
    LOCATIONS ||--o{ ASSETS : stores
    CATALOG_ITEMS ||--o{ STOCK_BALANCES : tracks
    LOCATIONS ||--o{ STOCK_BALANCES : holds
    CATALOG_ITEMS ||--o{ STOCK_MOVEMENTS : moves

    PACKAGES ||--o{ PACKAGE_COMPONENTS : contains
    CATALOG_ITEMS ||--o{ PACKAGE_COMPONENTS : references

    BORROWINGS ||--|{ BORROWING_ITEMS : contains
    CATALOG_ITEMS ||--o{ BORROWING_ITEMS : requested
    ASSETS o|--o{ BORROWING_ITEMS : allocated

    BORROWINGS ||--o{ APPROVALS : reviewed
    BORROWINGS ||--o{ EXTENSIONS : extension_requests
    BORROWING_ITEMS ||--o{ BORROWING_COMPONENTS : checklist
    USERS o|--o{ BORROWING_COMPONENTS : resolves
    BORROWING_ITEMS ||--o{ INSPECTIONS : inspected
    INSPECTIONS ||--o{ INSPECTION_ITEMS : details
    BORROWING_COMPONENTS o|--o{ INSPECTION_ITEMS : verified

    ASSETS ||--o{ MAINTENANCE_RECORDS : maintained
    BORROWINGS ||--o{ USER_RESTRICTIONS : may_trigger
```

## 3. Tabel dan kolom inti

### `roles`
- `id`
- `name` unique: `admin`, `toolman`, `kaprog`, `student`, `teacher` (Guru)
- `description`
- timestamps

### `users`
- `id`
- `role_id` FK
- `name`
- `username` atau `email` unique sesuai keputusan autentikasi
- `password`
- `student_number` nullable, unique jika terisi
- `class_name` nullable. `student_number` dan `class_name` selalu kosong untuk Guru
- `tingkat`, `jurusan`, `rombel` nullable, hasil baca `class_name`
- `archived_at`, `archived_by` (FK users), `archive_reason` nullable. Aktif berarti `archived_at` kosong
- `last_login_at` nullable
- timestamps

Akun siswa dibuat manual. Jangan membuat public registration route untuk siswa pada MVP.

### `categories`
- `id`
- `parent_id` nullable FK self-reference
- `name`
- `description` nullable
- `is_active`
- timestamps

### `locations`
- `id`
- `parent_id` nullable FK self-reference
- `name`
- `code` nullable, unique jika digunakan
- `description` nullable
- `is_active`
- `nama_resmi` nullable, tertulis di RUANGAN pada rekap KIR. Kosong berarti memakai `name`
- `nama_area` nullable, tertulis di AREA pada rekap KIA. Kosong berarti sama dengan nama ruangan
- `luas_area` nullable, teks bebas
- timestamps

### `asset_types`
- `id`
- `category_id` FK
- `name`, unik per kategori tanpa beda huruf besar/kecil (`name_key`)
- `is_technical`
- timestamps

### `manufacturers`
- `id`
- `name` unique, hanya merek
- `name_key` nullable unique, pembanding tanpa beda huruf besar/kecil. Kosong untuk nama ganda dari data lama
- timestamps

### `catalog_items`
- `id`
- `category_id` FK, sama dengan kategori tipenya
- `type_id` nullable FK. Kosong untuk data lama dan barang habis pakai
- `manufacturer_id` nullable FK
- `model` nullable
- `name`, dibentuk otomatis bila `type_id` terisi
- `identity_key` nullable unique dari tipe, pabrikan, model, dan spesifikasi
- `specification` nullable
- `tracking_mode`: `individual` atau `quantity`
- `unit` nullable; wajib untuk quantity
- `is_borrowable`
- `kelengkapan` jsonb nullable: null = belum diisi, `[]` = tanpa kelengkapan, selain itu daftar `{nama, jumlah}` per unit
- `kelompok_siswa` nullable. Jenis terbuka dengan nama kelompok yang sama tampil sebagai satu kartu di katalog siswa
- `max_per_request` nullable: batas per permintaan untuk bahan, batas unit per siswa untuk barang pinjaman
- `is_consumable`
- `is_returnable`
- `is_active`
- timestamps

Validasi:
- `is_consumable = true` berarti barang keluar dicatat sebagai konsumsi dan tidak diwajibkan kembali.
- `is_consumable` dan `is_returnable` tidak boleh sama-sama true.
- Untuk `individual`, satu unit fisik direpresentasikan oleh satu baris `assets`.
- Untuk `quantity`, saldo disimpan pada `stock_balances`.

### `assets`
- `id`
- `catalog_item_id` FK
- `location_id` FK
- `inventory_number` unique
- `serial_number` nullable
- `condition_status`: misalnya `good`, `fair`, `damaged`, `unknown`
- `operational_status`: misalnya `ready`, `borrowed`, `pending_inspection`, `charging`, `maintenance`, `unusable`, `permanent_placement`
- `notes` nullable
- `acquired_at` nullable
- `khusus_guru` boolean, default false: hanya Guru dan Kaprog yang melihat dan meminjam unit ini. Tidak fillable, diubah lewat `AssetRegistry`
- `is_active`
- timestamps

Jangan gunakan satu kolom status untuk menyimpan kondisi fisik dan ketersediaan sekaligus.

### `stock_balances`
- `id`
- `catalog_item_id` FK
- `location_id` FK
- `quantity_on_hand` decimal, default 0
- timestamps

Unique constraint: (`catalog_item_id`, `location_id`).

### `stock_movements`
- `id`
- `catalog_item_id` FK
- `location_id` FK
- `movement_type`: `opening`, `in`, `out`, `return`, `adjustment`
- `quantity` decimal positif
- `unit`
- `reference_type` nullable
- `reference_id` nullable
- `reason` nullable
- `performed_by` FK users
- `occurred_at`
- timestamps

Movement adalah ledger; jangan mengedit/menghapus movement yang sudah diposting. Koreksi dilakukan dengan movement penyesuaian.

### `packages`
- `id`
- `name`
- `description` nullable
- `is_active`
- timestamps

### `package_components`
- `id`
- `package_id` FK
- `catalog_item_id` FK
- `quantity`
- `is_required`
- `notes` nullable

Paket hanya template komposisi. Saat dipakai dalam transaksi, salin komponen ke snapshot checklist transaksi agar perubahan template di masa depan tidak mengubah histori transaksi lama.

### `borrowings`
- `id`
- `transaction_number` unique
- `user_id` FK
- `purpose`
- `requested_at`
- `requested_due_at`
- `approved_due_at` nullable
- `status`: `pending_approval`, `approved`, `rejected`, `ready_for_pickup`, `active`, `return_received`, `inspection_pending`, `follow_up`, `completed`, `cancelled`
- `approved_by` nullable FK users
- `approved_at` nullable
- `rejection_reason` nullable
- timestamps

Beberapa transaksi aktif per siswa diperbolehkan.

### `borrowing_items`
- `id`
- `borrowing_id` FK
- `catalog_item_id` FK
- `tracking_mode_snapshot`: `individual` atau `quantity`
- `asset_id` nullable FK
- `quantity_requested`
- `quantity_issued` default 0
- `quantity_returned` default 0
- `quantity_consumed` default 0
- `unit_snapshot`
- `kelompok_snapshot` nullable, nama kelompok saat diajukan
- `item_status`: `requested`, `approved`, `issued`, `return_received`, `inspection_pending`, `completed`, `follow_up`, `rejected`, `cancelled`
- timestamps

Constraint aplikasi/database:
- Individual: quantity per baris = 1. `asset_id` boleh kosong saat `requested` (siswa meminta item katalog, bukan unit tertentu); Toolman mengalokasikan unit saat approval. `asset_id` wajib terisi mulai `approved`. Siswa yang meminta 5 unit mendapat 5 baris. Baris yang tidak diberikan menjadi `rejected` tanpa `asset_id`. `catalog_item_id` mengikuti unit yang dipilih, selama masih satu kelompok.
- Quantity: `asset_id` null.
- `quantity_returned + quantity_consumed` tidak boleh melebihi `quantity_issued`.
- Satu asset tidak boleh memiliki lebih dari satu allocation/checkout aktif. Terapkan dengan partial unique index pada `borrowing_items(asset_id)` untuk baris dengan `asset_id` tidak null dan `item_status` in (`approved`, `issued`, `return_received`, `inspection_pending`), ditambah row lock saat alokasi.
- Batas unit per siswa dijaga aplikasi setelah baris `users` dikunci. Index unik satu unit per barang per siswa dihapus oleh migrasi `2026_12_25_000001`.

### `borrowing_components`
- `id`
- `borrowing_item_id` FK
- `component_name_snapshot`, unik per item
- `required_quantity`: jumlah menurut Katalog, atau jumlah yang diserahkan bila ditambahkan untuk transaksi itu
- `issued_quantity`: yang benar-benar diserahkan. 0 berarti tidak ikut
- `returned_quantity`: yang kembali dalam keadaan baik. CHECK 0 <= returned <= issued
- `verification_status`: `pending`, `matched`, `pending_verification`, `missing_confirmed`, `damaged`, `damaged_confirmed` (rusak, sudah dilaporkan ke Kaprog)
- `notes` nullable: catatan kerusakan dan alasan ditutup
- `resolved_by` nullable FK users, `resolved_at` nullable: penyelesaian yang kurang. Wajib untuk `missing_confirmed` dan `damaged_confirmed`
- `replaced_at` nullable: penggantinya sudah ada saat asetnya layak lagi. Hanya untuk `damaged_confirmed`
- timestamps

Snapshot menjaga histori checklist tetap stabil. `component_catalog_item_id` dan `component_asset_id` belum dibuat. Pinjaman yang diserahkan sebelum tabel ini ada tidak punya baris di sini.

### `follow_ups`
Kasus kerusakan, paling banyak satu per `borrowing_item_id` (unik). Kolom untuk laporan kelengkapan rusak:
- `suspected_cause` nullable: `usage`, `worn_out`, `unclear`. Kosong untuk kasus dari pemeriksaan biasa
- `student_statement` nullable: keterangan siswa yang ditulis Toolman

Keduanya hanya untuk petugas. Migrasi turun `2026_12_26_000002` berhenti bila sudah ada kelengkapan `damaged_confirmed`.

### `follow_up_photos`
Foto kerusakan per kasus, paling banyak 3 (diperiksa layanan `FollowUps`).
- `id`
- `follow_up_id`
- `path` unik, di disk privat `local`, folder `kerusakan/`
- `created_at`

Tidak ada kolom pengunggah: pelakunya sama dengan `inspections.inspected_by` dan audit `followup.opened`. Berkasnya hanya keluar lewat `/media/kerusakan/{id}`. Migrasi turun `2026_12_26_000003` berhenti bila sudah ada foto.

### `approvals`
- `id`
- `borrowing_id` FK
- `reviewer_id` FK users
- `decision`: `approved` atau `rejected`
- `reason` nullable
- `decided_at`
- timestamps

### `inspections`
- `id`
- `borrowing_item_id` FK
- `inspection_type`: `checkout` atau `return`
- `inspected_by` FK users
- `received_at` nullable
- `completed_at` nullable
- `overall_result`
- `notes` nullable
- timestamps

`received_at` dan `completed_at` harus dipisah untuk membedakan penerimaan fisik dari selesainya pemeriksaan.

### `inspection_items`
- `id`
- `inspection_id` FK
- `borrowing_component_id` nullable FK
- `item_name_snapshot`
- `expected_quantity`
- `observed_quantity`
- `condition_result`
- `verification_status`
- `notes` nullable

### `extensions`
- `id`
- `borrowing_id` FK
- `requested_by` FK users
- `requested_due_at`
- `decision` nullable
- `decided_by` nullable FK users
- `decided_at` nullable
- `reason` nullable
- timestamps

### `user_restrictions`
- `id`
- `user_id` FK
- `trigger_borrowing_id` FK
- `reason`
- `status`: `active`, `released`
- `activated_at`
- `released_at` nullable
- `released_by` nullable FK users
- `release_reason` nullable
- timestamps

Hanya Toolman dapat melepas restriction. Simpan histori; jangan menghapus record restriction.

### `maintenance_records`
- `id`
- `asset_id` FK
- `reported_by` FK users
- `description`
- `status`: `reported`, `in_progress`, `resolved`, `closed`
- `started_at` nullable
- `resolved_at` nullable
- `resolution_notes` nullable
- timestamps

### `rekap_penanda_tangan`
Penanda tangan rekap KIR dan KIA. Tidak berelasi dengan tabel lain, dan dipertahankan oleh `pikat:reset-bersih`.
- `id`
- `peran` unique: `kepala_sekolah`, `waka_sarpras`, `kepala_unit_kerja`
- `nama` nullable
- `nip` nullable, 18 angka tanpa spasi, disimpan sebagai teks
- timestamps

### `push_subscriptions`
Perangkat yang menyalakan notifikasi HP. Bukan histori: barisnya dihapus saat dimatikan, saat Keluar, dan bersama akunnya.
- `id`
- `user_id` FK, hapus berantai
- `perangkat` UUID unique, sama dengan isi cookie httpOnly di perangkat itu
- `endpoint` alamat di layanan push
- `endpoint_hash` SHA-256 dari `endpoint`, unique
- `p256dh`, `auth` kunci perangkat, terenkripsi dengan `APP_KEY`
- `nama_perangkat` misalnya "Android, Chrome"
- `last_success_at` nullable
- timestamps

### `jobs`, `failed_jobs`
Tabel antrean bawaan Laravel, hanya dipakai antrean `push`. Isi pekerjaannya terenkripsi. `failed_jobs` dibersihkan setelah 7 hari.

### `audit_logs`
- `id`
- `user_id` nullable FK
- `action`
- `subject_type`
- `subject_id`
- `before_data` JSONB nullable
- `after_data` JSONB nullable
- `ip_address` nullable
- `created_at`

## 4. Transaksi stok dan peminjaman

- Checkout quantity: buat stock movement `out` saat barang benar-benar diserahkan.
- Return reusable quantity: buat movement `return` hanya untuk jumlah yang benar-benar diterima kembali.
- Consumable: jumlah yang diberikan dicatat sebagai `quantity_consumed`; tidak dibuat movement return.
- Aset individual: update operational status dan catat allocation/checkout.
- Semua langkah yang mengubah saldo atau status harus berada dalam database transaction.
- Gunakan row-level locking saat mengurangi stok dan mengalokasikan aset.

## 5. Restriction dan keterlambatan

- Tenggat menggunakan `approved_due_at`.
- Restriction aktif segera saat `now()` melewati tenggat dan masih ada kewajiban pengembalian yang belum dipenuhi.
- Kewajiban dianggap belum dipenuhi bila barang reusable belum diterima secara fisik, atau item individual belum diterima.
- Pemeriksaan internal setelah penerimaan tepat waktu tidak memicu restriction siswa.
- Hanya Toolman dapat melepas restriction dengan alasan.
- Scheduler harus idempotent: menjalankan pemeriksaan berulang tidak boleh membuat restriction aktif duplikat untuk pemicu yang sama.
