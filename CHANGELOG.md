# Changelog — DriveX RentAll Enterprise (Fitur 166)

## [v1.1.0] - 2026-12-18
### Ditambahkan
- Migrasi `008_contract_compliance_fixes.sql`: kolom `has_password`, proteksi siklus kategori multi-hop, dan pengecekan `stock_holds` pada `sp_create_booking`.
- Migrasi `009_partition_pruning_index.sql`: indeks `idx_tel_item_dur` dan partisi `RANGE COLUMNS(created_at)` pada `telemetry_logs` untuk *partition pruning* optimal.
- Koneksi salinan baca opsional `db_replica()` dan pengukuran jeda replikasi `check_replication_lag()`.
- Sinkronisasi kurs otomatis dari API eksternal (`import_currency_rates_from_api`) dan pemrosesan laporan terjadwal (`process_scheduled_reports`).
- Grafik interaktif mengikuti penyaring di `admin/reports.php`, filter pelaku/tanggal di `admin/audit.php`, tindak lanjut query lambat di `admin/operations.php`.
- Pemulihan versi lampiran dan hapus komentar berjejak di `frontend/my-bookings.php`.
- Skrip `scripts/pitr_recover.php`, `tests/load_test.php`, serta dokumentasi lengkap kontrak (`README.md`, `DATA_DICTIONARY.md`, `PERFORMANCE_EXPLAIN.md`, `DISASTER_RECOVERY.md`, `SECURITY_AUDIT_OWASP.md`, `TEST_PLAN.md`, `ARCHITECTURE_INSTALL.md`, `USER_GUIDE.md`, `CODE_REVIEW_CHECKLIST.md`, `DEMO_SCRIPT.md`).

### Diperbaiki
- Urutan argumen `sprintf` pada `ai_summarize_booking` dan format jawaban Text-to-SQL sehingga evaluasi AI mencapai 100% (20/20 kasus uji).
- Pembatasan menu dan tombol granular sesuai izin RBAC (`_header.php`, `bookings.php`) serta isolasi multi-organisasi pada panel admin dan API.
- Pemulihan `account_status` otomatis saat login setelah masa penguncian berakhir dan pencegahan pelepasan akun sosial terakhir tanpa kata sandi.
- Perbaikan `tests/api_contract_test.php` di Windows (`bypass_shell` + `taskkill`) dan idempotensi `tests/e2e_flow_test.php`.

## [v1.0.0] - 2026-12-15
### Rilis Awal Enterprise
- Skema relasional 77 tabel + 6 view, autentikasi & RBAC hierarkis `WITH RECURSIVE`, transaksi atomik `sp_create_booking`, audit berantai SHA-256, modul AI, REST API v1/v2, dan suite CI awal.
