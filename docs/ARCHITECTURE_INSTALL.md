# Arsitektur Sistem & Panduan Pemasangan — DriveX RentAll Enterprise (Fitur 80 & 161)

## 1. Arsitektur Sistem & Alur Data
```mermaid
flowchart LR
    User["Peramban / Klien API"] --> FE["Frontend PHP (frontend/*.php)<br/>CSRF, CSP, Output Encoding, i18n"]
    User --> API["REST API v1 & v2 + Webhook<br/>(backend/api/*.php, Rate Limit 429)"]
    FE --> SVC["Lapisan Layanan (backend/services/)<br/>AuthRbac, Security, Ai, Cache, Webhook, Public"]
    API --> SVC
    FE --> ADM["Panel Admin (backend/admin/*.php)<br/>RBAC Granular & Multi-Org"]
    ADM --> SVC
    SVC -->|"Akun rentall_app (Hak Minimum)"| DB[("MariaDB: rentall_db<br/>78 Tabel, 6 View, Routines, Triggers, Event")]
    SVC -->|"Akun rentall_readonly (AI Text-to-SQL)"| DB
    DB -->|"Salinan Baca Opsional"| REP[("Read Replica")]
    SVC --> STG["Penyimpanan Aman (storage/)<br/>uploads/, backups/, logs/"]
```

## 2. Struktur Direktori Utama
- `frontend/` — Halaman publik & pelanggan (`index.php`, `catalog.php`, `detail.php`, `my-bookings.php`, `invoice.php`, `profile.php`, `assistant.php`, `notifications.php`, `api-docs.php`, `login.php`, `register.php`, `forgot-password.php`).
- `backend/config/` — Loader `.env` (`env.php`), koneksi PDO minimum-privilege + replica (`database.php`), bootstrap & helper (`app.php`).
- `backend/services/` — Layanan domain (`AuthRbacService.php`, `SecurityService.php`, `AiService.php`, `WebhookService.php`, `CacheService.php`, `PublicService.php`).
- `backend/admin/` — Panel manajemen enterprise (`index.php`, `units.php`, `bookings.php`, `master.php`, `reports.php`, `audit.php`, `rbac.php`, `ai_center.php`, `operations.php`, `database.php`).
- `backend/api/` — Endpoint REST `v1`/`v2`, webhook pembayaran HMAC, cek ketersediaan/promo, unduhan berkas aman, dan `/health.php`.
- `database/migrations/` — Skrip SQL bernomor versi `001` s.d. `009`.
- `scripts/` — Otomasi installer (`install.php`), pembangkit 50rb baris (`seed_large_data.php`), backup (`backup_db.php`), restore (`restore_db.php`), PITR (`pitr_recover.php`), rotasi kunci (`rotate_keys.php`), dan worker antrean (`worker_outbox.php`).
- `tests/` — Suite uji otomatis (`run_all.php`).

## 3. Panduan Pemasangan dari Nol (Zero-to-Running)
### Prasyarat
- PHP 8.1+ (dengan ekstensi `pdo_mysql`, `openssl`, `fileinfo`, `mbstring`)
- MariaDB 10.4+ / MySQL 8.0+ (port `3306`)

### Langkah Pemasangan
1. **Salin konfigurasi lingkungan:**
   ```powershell
   copy .env.example .env
   ```
   Sesuaikan `DB_HOST`, `DB_ADMIN_USER`, `DB_ADMIN_PASS`, dan kunci enkripsi (`APP_ENC_KEY_V1`, `APP_ENC_KEY_V2`, `WEBHOOK_HMAC_SECRET`).
2. **Jalankan skrip pemasangan sekali jalan (membangun skema, seed, view, routine, akun minimum, & embedding vektor):**
   ```powershell
   php scripts/install.php
   ```
3. **Isi data uji performa 50.000 baris (opsional untuk uji skala besar):**
   ```powershell
   php scripts/seed_large_data.php
   ```
4. **Jalankan server web & worker latar:**
   ```powershell
   php -S localhost:8080
   # Di terminal terpisah (untuk memproses email outbox, webhook, kurs, & laporan terjadwal):
   php scripts/worker_outbox.php
   ```
5. **Jalankan seluruh uji otomatis pada database uji terpisah:**
   ```powershell
   php scripts/install.php --env=test
   php tests/run_all.php
   ```
6. **Akses aplikasi:**
   - Web: `http://localhost:8080/frontend/index.php` (atau melalui Apache XAMPP `http://localhost/rentall`)
   - Akun Demo:
     - Superadmin: `admin@drivexrent.id` / `admin123`
     - Pelanggan: `budi@gmail.com` / `user123`
