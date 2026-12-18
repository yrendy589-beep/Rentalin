# Pustaka Prosedur, Fungsi, Trigger & Event Basis Data (Fitur 71)

## 1. Stored Functions
- `fn_calc_rental_total(daily_price, discount_pct, days, promo_type, promo_val)`: Menghitung total harga sewa setelah diskon unit dan kode promo.
- `fn_calc_late_fee(daily_price, late_hours)`: Menghitung denda keterlambatan (15% tarif harian per jam).
- `fn_is_valid_nik(nik)`: Memvalidasi NIK KTP tepat 16 digit angka (atau NULL jika opsional).
- `fn_is_valid_booking_code(code)`: Memvalidasi pola nomor dokumen `^DRX-[0-9]{8}-[A-Z0-9]{3,8}$`.

## 2. Stored Procedures
- `sp_next_document_number(IN p_seq_key, OUT p_doc_code)`: Penomoran atomik bebas bentrok menggunakan `SELECT ... FOR UPDATE`.
- `sp_create_booking(..., OUT p_status_code, OUT p_message, OUT p_booking_id, OUT p_booking_code)`: Proses inti pembuatan booking dalam transaksi atomik (`START TRANSACTION`, `FOR UPDATE`, `SAVEPOINT sp_before_addon`, idempotensi, rincian `booking_items`, mutasi stok, persetujuan bertingkat, outbox email, `EXIT HANDLER FOR SQLEXCEPTION`).
- `sp_cancel_booking(booking_id, actor_id, reason, OUT status, OUT msg)`: Pembatalan aman beserta pembalikan mutasi stok dan pencegahan pembatalan ganda.
- `sp_batch_flag_overdue_bookings(OUT p_processed)`: Prosedur batch memakai `CURSOR` untuk menandai dan mengirim pengingat booking terlambat secara idempoten.
- `sp_refresh_daily_summary()`: Memperbarui tabel ringkasan `daily_revenue_summary` (dipanggil harian oleh `evt_daily_revenue_rekap`).
- `sp_archive_old_logs(retention_days, OUT archived_count)`: Mengarsipkan `audit_logs` lama ke `audit_logs_archive`.
- `sp_anonymize_user(user_id, actor_id, OUT status, OUT msg)`: Menganonimkan data PII pengguna sambil mempertahankan integritas laporan keuangan.

## 3. Triggers
- `trg_audit_logs_no_update` / `trg_audit_logs_no_delete`: Menjamin audit log tidak bisa diubah/dihapus sembarangan.
- `trg_booking_approvals_sod_ins/upd` & `trg_role_requests_sod_upd`: Menjaga Pemisahan Tugas (pembuat != penyetuju) langsung di level basis data.
- `trg_bookings_before_ins/upd`: Mengunci transaksi pada `accounting_periods` yang sudah ditutup & memvalidasi format kode booking.
- `trg_inventory_mutations_guard`: Menolak mutasi yang menyebabkan stok negatif.
- `trg_booking_items_after_ins/upd/del`: Menghitung ulang `base_price` & `total_price` otomatis dari rincian.
- `trg_*_audit_*`: Trigger audit otomatis berantai SHA-256 pada tabel `bookings`, `rental_items`, `payments`, dan `user_roles`.
