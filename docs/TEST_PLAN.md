# Rencana Pengujian & Hasil Uji Otomatis — DriveX RentAll (Fitur 79, 163, 164, 165)

## 1. Perintah Tunggal CI (`php tests/run_all.php`)
Seluruh rangkaian uji dijalankan terhadap basis data terisolasi `rentall_test_db` (`.env.test`):
```powershell
php scripts/install.php --env=test
php tests/run_all.php
```
**Hasil eksekusi terakhir:** **73 LULUS, 0 GAGAL** (`exit code 0`).

## 2. Cakupan Berkas Uji Otomatis
| Berkas Uji | Fitur yang Diuji | Jumlah Asersi | Status |
| :--- | :--- | :---: | :---: |
| `tests/db_routines_test.php` | Stored functions (harga, denda, NIK, kode booking), `sp_create_booking`, idempotensi, `sp_cancel_booking`, `audit_logs` immutable, stok guard trigger, SoD trigger, period lock trigger, 3+ CHECK constraint, `SAVEPOINT` rollback parsial, `stock_holds` conflict | 23 | **LULUS** |
| `tests/rbac_test.php` | Pewarisan hak `WITH RECURSIVE`, pembatasan customer/operator/branch_manager/superadmin, hak sementara kedaluwarsa, isolasi multi-organisasi | 14 | **LULUS** |
| `tests/security_test.php` | Kebijakan password, >= 5 payload SQL Injection pada query login, enkripsi PII AES-256-GCM, rotasi kunci v1->v2, masking KTP & HP | 14 | **LULUS** |
| `tests/api_contract_test.php` | REST `v1/units`, `v2/units?currency=USD`, `401` tanpa key, `200` dengan key, `403` customer POST, `404` ID tidak ada, `400` payload tidak valid, `429` rate limit, webhook HMAC `401` | 12 | **LULUS** |
| `tests/concurrency_test.php` | Dua sesi paralel memesan unit yang sama pada tanggal sama (1 berhasil `201`, 1 ditolak `409`) | 1 | **LULUS** |
| `tests/e2e_flow_test.php` | Alur E2E booking + promo `WEEKEND20`, rincian `booking_items`, klasifikasi ulasan AI, evaluasi 20 kasus uji AI (`100% >= 85%`), verifikasi rantai hash audit, anonimisasi `sp_anonymize_user` | 6 | **LULUS** |
| `tests/load_test.php` | 100x kueri katalog tanpa cache (`avg 17.23 ms`) + 100x lookup cache (`avg 1.18 ms`), invalidasi tag, 0 error | 3 | **LULUS** |

## 3. Matriks Skenario Uji Manual & UI per Kategori Kontrak
- **Login & Autentikasi (01-12, 82-89):** Daftar akun dengan verifikasi email, login gagal 5x terkunci 15 menit, lupa sandi token hash sekali pakai, 2FA OTP, OAuth Google/Facebook/X + merge verifikasi sandi lama + larangan lepas akun sosial terakhir tanpa sandi.
- **RBAC (13-22, 90-92):** Menu & tombol admin menyesuaikan izin (`_header.php`, `bookings.php`), pengajuan + persetujuan ganda perubahan peran (`rbac.php`), tinjauan akses berkala.
- **Data Induk & Transaksi (23-44, 93-102):** Impor CSV per baris, ekspor CSV/JSON, riwayat versi & pulihkan versi, merge merek ganda, tutup & buka periode akuntansi, webhook pembayaran, retur sebagian, langganan berulang, penahanan stok 15 menit.
- **Laporan, Audit, AI, UX & Operasional (45-81, 103-170):** Grafik interaktif filter laporan, linimasa dokumen, rantai hash audit + arsip log, asisten AI kontekstual + Text-to-SQL + pencarian vektor kosinus, dwibahasa ID/EN, versi berkas & pulihkan, hapus komentar berjejak.
