# PIKAT — MVP Roadmap

**Versi:** 1.0  
**Metode:** fase kecil, acceptance criteria, review, dan pengujian sebelum lanjut.

## Prinsip delivery

- Satu fase harus selesai dan diuji sebelum fase berikutnya dimulai.
- Bangun per fase kecil, bukan sekaligus.
- Setiap fitur harus memiliki migration, validation, authorization, business logic, UI, dan automated tests yang relevan.
- Jangan memasukkan data inventaris produksi sebelum import diuji pada salinan/staging.
- Gunakan Git commit per milestone.

## Phase 0 — Foundation

### Deliverables
- Laravel application.
- PostgreSQL connection.
- Docker Compose development.
- `.env.example`.
- Git repository.
- Dokumentasi proyek.
- Health check endpoint.
- CI/test command dasar.

### Acceptance criteria
- Aplikasi berjalan di environment lokal.
- Database terkoneksi.
- Migration kosong dapat dijalankan.
- Secret tidak masuk Git.
- README dapat diikuti untuk setup dari mesin baru.

## Phase 1 — Authentication & Authorization

### Deliverables
- Login/logout.
- Role: admin, toolman, kaprog, student.
- User management.
- Manual student account creation.
- Middleware/policy authorization.
- Seeder role dan akun development.

### Acceptance criteria
- Siswa tidak dapat mengakses halaman administrasi.
- Kaprog dapat melihat laporan sesuai izin.
- Toolman dapat mengakses workflow operasional.
- Admin dapat mengelola user dan master data.
- Akun nonaktif tidak dapat login.

## Phase 2 — Master Data & Asset Management

### Deliverables
- Categories dengan parent-child opsional.
- Locations dengan parent-child opsional.
- Manufacturers.
- Catalog items.
- Individual assets.
- Inventory Number generator yang dapat dikonfigurasi.
- Condition dan operational status terpisah.
- Archive flow.

### Acceptance criteria
- Inventory Number unik.
- Katalog individual dapat memiliki banyak unit.
- Manufacturer dan serial number boleh kosong.
- Asset dengan histori tidak dapat dihapus permanen melalui UI.
- Status kondisi tidak dicampur dengan status ketersediaan.

## Phase 3 — Stock Management & CSV

### Deliverables
- Stock balances per lokasi.
- Stock movements ledger.
- Opening balance.
- Stock in/out/adjustment/return.
- CSV import preview.
- Row-level validation report.
- CSV export.

### Acceptance criteria
- Stok tidak dapat negatif.
- Semua perubahan saldo menghasilkan movement.
- Import menampilkan error per baris.
- Import ulang tidak membuat duplikasi tanpa peringatan.
- Commit import konsisten dan dapat diaudit.

## Phase 4 — Borrowing Request & Approval

### Deliverables
- Student catalog.
- Multi-item borrowing request.
- Individual and quantity item support.
- Availability check.
- Restriction check.
- Toolman approval/rejection.
- Extension request.

### Acceptance criteria
- Siswa dapat memiliki beberapa transaksi aktif.
- Siswa dengan restriction aktif tidak dapat mengajukan.
- Toolman dapat menyetujui/menolak.
- Approval tidak mengurangi stok dan tidak mengubah aset menjadi borrowed sebelum checkout.
- Ketersediaan diperiksa ulang saat approval dan checkout.

## Phase 5 — Checkout, Return & Inspection

### Deliverables
- Checkout/handover.
- Condition snapshot.
- Package component snapshot.
- Return receipt timestamp.
- Inspection checklist.
- Pending verification.
- Maintenance handoff.
- Completion rules.

### Acceptance criteria
- Waktu penerimaan dan pemeriksaan selesai terpisah.
- Aset belum ready sebelum inspection selesai.
- Komponen belum ditemukan tidak otomatis missing-confirmed.
- Quantity reusable dan consumable ditangani berbeda.
- Tidak ada checkout ganda untuk aset individual.

## Phase 6 — Overdue Restriction & Reports

### Deliverables
- Scheduled overdue detection.
- Immediate restriction activation.
- Restriction management for Toolman.
- Active borrowing reports.
- Overdue reports.
- Inventory/stock reports.
- Audit logs.

### Acceptance criteria
- Restriction aktif segera setelah tenggat lewat jika kewajiban pengembalian masih ada.
- Keterlambatan pemeriksaan internal tidak memicu restriction.
- Hanya Toolman dapat release restriction.
- Release reason wajib.
- Scheduler idempotent.
- Multiple active transactions tetap didukung.

## Phase 7 — Pilot & Hardening

### Deliverables
- UAT dengan Toolman dan beberapa akun siswa.
- Import inventaris yang sudah direkonsiliasi.
- Backup/restore test.
- Security review.
- Error logging.
- Production Docker configuration.
- Deployment melalui Cloudflare Tunnel.

### Acceptance criteria
- Skenario peminjaman dan pengembalian lulus UAT.
- Restore backup diuji pada environment terpisah.
- Tidak ada secret di repository.
- Role/permission diuji.
- Prosedur operasional Toolman terdokumentasi.

## Phase 8 — Post-MVP

- QR Code dan scan aset.
- Notifikasi Telegram/email.
- Dashboard analitik.
- Laporan PDF/Excel lanjutan.
- Approval tambahan jika kebijakan sekolah memerlukan.
- Maintenance workflow lanjutan.

## Definition of Done untuk setiap fitur

Fitur hanya dianggap selesai jika:
1. Requirement dan acceptance criteria dipenuhi.
2. Migration dan relasi database benar.
3. Validasi server-side tersedia.
4. Authorization/policy diuji.
5. Business logic tidak bergantung pada frontend.
6. Automated tests lulus.
7. Error state dan empty state ditangani.
8. Dokumentasi diperbarui.
9. Perubahan direview dan di-commit ke Git.
