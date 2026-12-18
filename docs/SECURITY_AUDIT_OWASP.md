# Pemeriksaan Kerentanan Mandiri (OWASP Top 10) — DriveX RentAll (Fitur 147)

| Kategori OWASP Top 10 (2021) | Risiko yang Diperiksa | Kontrol & Mitigasi Terpasang | Status & Bukti Uji |
| :--- | :--- | :--- | :--- |
| **A01: Broken Access Control** | Akses URL admin langsung, IDOR booking/faktur, eskalasi hak | `require_permission()` di sisi server, RBAC rekursif, isolasi `organization_id`, SoD trigger DB, `download.php` cek kepemilikan | **TERTUTUP** (`tests/rbac_test.php`, API 401/403) |
| **A02: Cryptographic Failures** | Penyimpanan password/KTP/SIM polos, kunci API polos | `bcrypt` per-user salt, AES-256-GCM (`encrypt_pii`), rotasi kunci v1->v2 (`rotate_keys.php`), token/API key di-hash SHA-256 | **TERTUTUP** (`tests/security_test.php`) |
| **A03: Injection** | SQL Injection & Text-to-SQL AI berbahaya | PDO `ATTR_EMULATE_PREPARES = false` di seluruh kueri, whitelist `ORDER BY`, validator AST read-only SQL + `rentall_readonly` | **TERTUTUP** (5+ payload SQLi di `tests/security_test.php`) |
| **A04: Insecure Design** | Double-booking, race condition stok, self-approval | `SELECT ... FOR UPDATE`, `idempotency_key`, trigger `trg_booking_approvals_sod_*`, period lock trigger | **TERTUTUP** (`tests/concurrency_test.php`, `db_routines_test.php`) |
| **A05: Security Misconfiguration** | Kebocoran stack trace, header lemah, rahasia di kode | `set_exception_handler` ramah pengguna -> `error_logs`, CSP/XFO/nosniff header, rahasia di `.env` (di-`.gitignore`) | **TERTUTUP** (`backend/config/app.php`, `SecurityService.php`) |
| **A06: Vulnerable Components** | Dependensi CDN eksternal berisiko | Tanpa framework eksternal rentan; grafik dashboard pakai Canvas internal CSP-safe | **TERTUTUP** |
| **A07: Identification & Auth Failures** | Brute force, session hijacking, account takeover OAuth | Lockout 5x gagal (15 menit), `session_regenerate_id`, cookie `HttpOnly+SameSite`, 2FA OTP, verifikasi password lama saat merge OAuth | **TERTUTUP** (`frontend/login.php`, `AuthRbacService.php`) |
| **A08: Software & Data Integrity** | Webhook palsu, modifikasi audit log | Verifikasi HMAC-SHA256 + `hash_equals` pada `payment_webhook.php`, `audit_logs` berantai SHA-256 + append-only | **TERTUTUP** (`tests/api_contract_test.php`, `e2e_flow_test.php`) |
| **A09: Security Logging & Monitoring** | Serangan tidak terlacak | `login_history`, `activity_logs`, `error_logs`, `security_alerts` (deteksi brute-force 10 menit), notifikasi login perangkat baru | **TERTUTUP** (`backend/admin/audit.php`) |
| **A10: SSRF / File Upload Abuse** | Eksekusi skrip via unggahan file | Validasi MIME via `finfo`, batas 2 MB, kuota pengguna, nama file acak di luar webroot (`storage/uploads/`) | **TERTUTUP** (`handle_secure_upload` & `api/download.php`) |

## Temuan Audit Mandiri & Perbaikan yang Diterapkan
1. **Temuan (Sedang):** Akun yang dibuat melalui OAuth tanpa kata sandi lokal sebelumnya dapat melepas akun sosial terakhirnya karena pengecekan hanya memeriksa keberadaan kolom `email`.
   - **Perbaikan:** Ditambahkan kolom `has_password` (migrasi `008`) dan penolakan eksplisit di `frontend/profile.php` hingga pengguna mengatur kata sandi lokal.
2. **Temuan (Sedang):** Penahanan stok sementara (`stock_holds`) belum diperiksa oleh `sp_create_booking` dan `check_availability.php` untuk pemesanan pesaing.
   - **Perbaikan:** Diperbarui pada migrasi `008` dan `backend/api/check_availability.php`, diverifikasi ulang di `tests/db_routines_test.php` (kode 409).
3. **Temuan (Rendah):** Partisi `telemetry_logs` memakai ekspresi `YEAR*100+MONTH` yang mencegah *partition pruning* otomatis pada rentang tanggal.
   - **Perbaikan:** Diubah ke `PARTITION BY RANGE COLUMNS (created_at)` pada migrasi `009`, terbukti memangkas partisi menjadi `p202606` saja di `EXPLAIN PARTITIONS`.
