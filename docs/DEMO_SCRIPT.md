# Naskah Skenario Demonstrasi Akhir — DriveX RentAll Enterprise (Fitur 170)

**Durasi Total:** 15 menit | **Target:** Pembuktian langsung fitur inti, kegagalan yang disengaja, pemulihan, dan uji penerimaan.

## Pembagian Peran & Urutan Demo
| Waktu | Pembicara | Segmen | Langkah yang Diperagakan | Bukti yang Ditunjukkan |
| :---: | :--- | :--- | :--- | :--- |
| 00:00 - 02:00 | Ketua | Arsitektur & Keamanan Dasar | Buka `admin/database.php`, `.env.example`, `docs/ERD.md`. Tunjukkan 78 tabel, 6 view, akun DB minimum (`rentall_app`, `rentall_readonly`), & uji SQLi. | Jumlah objek DB cocok, tidak ada rahasia di kode, payload SQLi ditolak. |
| 02:00 - 05:00 | Anggota 1 | Auth, RBAC & Multi-Org | Masuk sebagai Customer, akses langsung `admin/rbac.php` (403 ditolak). Masuk Admin, tunjukkan pengajuan perubahan peran + SoD dual-control di `admin/rbac.php`. | HTTP 403, menu admin menyesuaikan izin, trigger SoD menolak persetujuan oleh pengaju sendiri. |
| 05:00 - 08:30 | Ketua | Transaksi Atomik, Konkurensi & Period Lock | Jalankan `tests/concurrency_test.php` (2 sesi rebutan stok sama). Tunjukkan `sp_create_booking` (SAVEPOINT + idempotensi), `invoice.php`, dan penutupan periode di `admin/bookings.php`. | 1 sesi `201`, 1 sesi `409`; transaksi pada periode tertutup ditolak trigger DB. |
| 08:30 - 11:00 | Anggota 2 | Audit Hash Chain, AI & Analitik | Di `admin/audit.php`, klik **Verifikasi Rantai Hash**. Di `assistant.php`, uji query bahaya (`"Hapus semua booking"`) vs pencarian semantik & Text-to-SQL. Di `admin/ai_center.php`, jalankan **20 Uji AI**. | Rantai hash valid 100%, query bahaya masuk antrean Human-in-the-Loop, skor eval AI 100%. |
| 11:00 - 13:30 | Anggota 1 | Kinerja 50k Baris, EXPLAIN & Pemulihan Bencana | Tunjukkan `docs/PERFORMANCE_EXPLAIN.md` (50.000 baris `telemetry_logs`, index `3,83 ms`, partition pruning `p202606`). Jalankan `php scripts/backup_db.php` & `php scripts/restore_db.php`. | `EXPLAIN PARTITIONS` hanya menyentuh `p202606`, `Restore verification PASSED!`. |
| 13:30 - 15:00 | Ketua | Uji Otomatis CI (`run_all.php`) & Tanya Jawab | Jalankan satu perintah `php tests/run_all.php`. | **73 PASSED, 0 FAILED**, siap pertanyaan individual. |
