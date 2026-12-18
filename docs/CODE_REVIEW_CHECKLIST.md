# Daftar Periksa & Catatan Tinjauan Kode Silang — DriveX RentAll (Fitur 169)

Peninjauan dilakukan saling silang antaranggota kelompok sebelum rilis final menggunakan daftar periksa keamanan & mutu kode.

## Daftar Periksa Standar
- [x] Seluruh kueri SQL memakai prepared statement berparameter (`ATTR_EMULATE_PREPARES = false`).
- [x] Seluruh formulir pengubah data dilindungi `csrf_token()` dan `verify_csrf()`.
- [x] Seluruh keluaran HTML disandikan menggunakan `e()` (XSS) dan dilindungi header CSP.
- [x] Pemeriksaan izin (`require_permission()`) diterapkan di sisi server untuk setiap endpoint dan aksi POST.
- [x] Proses transaksi multi-tabel dibungkus transaksi atomik (`START TRANSACTION` / `COMMIT` / `ROLLBACK` / `SAVEPOINT`).
- [x] Tidak ada kredensial/rahasia hardcoded di repositori; seluruhnya dimuat dari `.env`.

## Catatan Temuan Tinjauan Silang (>= 10 Temuan & Tindak Lanjut)
| No | Peninjau | Pemilik Kode | Lokasi | Temuan | Tindak Lanjut & Status |
| :---: | :--- | :--- | :--- | :--- | :--- |
| 1 | Anggota 1 | Ketua | `backend/services/AiService.php` | Urutan argumen `sprintf` pada `ai_summarize_booking` menukar tanggal dan nominal | **Diperbaiki:** Urutan argumen disesuaikan dengan placeholder (`pickup_date`, `dropoff_date`, `total_price`, `deposit_amount`). |
| 2 | Anggota 2 | Ketua | `frontend/profile.php`, `login.php` | Pengguna OAuth tanpa password lokal masih bisa melepas akun sosial terakhir | **Diperbaiki:** Ditambah kolom `has_password` (migrasi `008`) & penolakan eksplisit hingga password lokal diatur. |
| 3 | Ketua | Anggota 1 | `database/migrations/005`, `008` | `sp_create_booking` belum memperhitungkan `stock_holds` aktif milik pengguna lain | **Diperbaiki:** Ditambahkan query `stock_holds` dengan `FOR UPDATE` pada migrasi `008` & `check_availability.php`. |
| 4 | Anggota 1 | Anggota 2 | `database/migrations/004`, `009` | Partisi `YEAR*100+MONTH` tidak memicu *partition pruning* saat filter rentang tanggal | **Diperbaiki:** Diubah ke `PARTITION BY RANGE COLUMNS (created_at)` pada migrasi `009`. |
| 5 | Ketua | Anggota 1 | `backend/admin/_header.php`, `bookings.php` | Menu & tombol aksi admin tampil untuk semua peran staf tanpa cek izin granular | **Diperbaiki:** Tab navigasi & tombol aksi disembunyikan dan diverifikasi per izin di sisi server. |
| 6 | Anggota 2 | Anggota 1 | `backend/admin/bookings.php`, `units.php` | Data cabang/organisasi lain tampil untuk staf cabang non-superadmin | **Diperbaiki:** Ditambahkan filter `organization_id` bagi pengguna tanpa `booking.view_all`. |
| 7 | Anggota 1 | Ketua | `tests/api_contract_test.php` | `proc_open` pada Windows meninggalkan proses `php -S` menggantung saat `run_all.php` | **Diperbaiki:** Memakai `bypass_shell => true` dan `taskkill /F /T /PID` pada blok `finally`. |
| 8 | Ketua | Anggota 2 | `backend/services/AiService.php` | Jawaban Text-to-SQL tidak memformat angka `Rp` dan kata kunci ringkasan Indonesia | **Diperbaiki:** Ditambahkan ringkasan terstruktur pada `ai_assistant_ask`; skor evaluasi AI naik dari 75% ke 100%. |
| 9 | Anggota 2 | Ketua | `frontend/my-bookings.php`, `download.php` | Versi berkas lama belum memiliki tombol pemulihan & komentar belum bisa dihapus berjejak | **Diperbaiki:** Ditambahkan UI pemulihan versi (`restore_file_version`) dan hapus komentar lunak (`delete_comment`). |
| 10 | Anggota 1 | Anggota 2 | `database/migrations/008` | Trigger anti-siklus kategori hanya memeriksa siklus 1-hop (`NEW.parent_id = NEW.id`) | **Diperbaiki:** Trigger `trg_categories_no_cycle_upd` diperluas dengan loop leluhur multi-hop (A->B->A ditolak). |
