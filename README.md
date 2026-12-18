# DriveX RentAll Enterprise — Platform Penyewaan Mobil, Motor & Smartphone

Aplikasi web kelas enterprise berbasis **PHP 8 + MariaDB** yang dibangun memenuhi kontrak proyek **Pemrograman Basis Data** (170 katalog fitur: autentikasi berlapis, RBAC hierarkis, multi-organisasi, transaksi atomik dengan *stored procedure* & *savepoint*, rantai hash audit *immutable*, integrasi AI terukur, REST API v1/v2, keamanan OWASP, serta backup/restore/PITR).

## Ringkasan Cepat
- **Skema Basis Data:** 78 tabel dasar + 6 view + stored functions/procedures + triggers + scheduled event (`database/migrations/001` s.d. `009`).
- **Keamanan & Akses:** Akun DB hak minimum (`rentall_app` append-only pada log, `rentall_readonly` view-only), bcrypt salted, lockout 5x gagal, 2FA OTP, OAuth (Google/Facebook/X), enkripsi PII AES-256-GCM + rotasi kunci, CSRF, CSP, prepared statements.
- **Kinerja & Keandalan:** 50.000+ baris terpartisi `RANGE COLUMNS`, indeks terukur `EXPLAIN`, cache query, pengujian konkurensi 2 sesi, backup/restore otomatis, dan PITR.
- **Pengujian Otomatis:** `php tests/run_all.php` (**73 lulus, 0 gagal**).

## Pemasangan Cepat
Lihat panduan lengkap di [docs/ARCHITECTURE_INSTALL.md](docs/ARCHITECTURE_INSTALL.md).
```powershell
copy .env.example .env
php scripts/install.php
php scripts/seed_large_data.php
php scripts/install.php --env=test
php tests/run_all.php
```

## Dokumentasi Kontrak
- [Arsitektur & Pemasangan](docs/ARCHITECTURE_INSTALL.md)
- [ERD (Entity Relationship Diagram)](docs/ERD.md)
- [Normalisasi 3NF](docs/NORMALIZATION.md)
- [Kamus Data Lengkap & Aturan FK](docs/DATA_DICTIONARY.md)
- [Pustaka Stored Routines & Triggers](docs/DB_ROUTINES.md)
- [Matriks Hak Akses](docs/ACCESS_MATRIX.md)
- [Analisis Kinerja & EXPLAIN](docs/PERFORMANCE_EXPLAIN.md)
- [Rencana Pemulihan Bencana (DRP & PITR)](docs/DISASTER_RECOVERY.md)
- [Audit Keamanan OWASP Top 10](docs/SECURITY_AUDIT_OWASP.md)
- [Rencana & Hasil Pengujian](docs/TEST_PLAN.md)
- [Panduan Pengguna per Peran](docs/USER_GUIDE.md)
- [Daftar Periksa Tinjauan Kode](docs/CODE_REVIEW_CHECKLIST.md)
- [Naskah Demonstrasi Akhir](docs/DEMO_SCRIPT.md)
- [Catatan Rilis (Changelog)](CHANGELOG.md)
