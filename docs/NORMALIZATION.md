# Normalisasi Skema sampai Bentuk Normal Ketiga (3NF) — DriveX RentAll

## 1. Sebelum Normalisasi (Unnormalized / 1NF)
Pada rancangan awal konseptual, satu baris penyewaan menyimpan seluruh atribut secara berulang:
`pesanan(kode_booking, nama_pelanggan, email_pelanggan, nama_unit, merek, negara_merek, kategori, kota_cabang, daftar_addon, status_teks, metode_bayar_teks)`

Masalah:
- **Redundansi**: nama merek, negara asal merek, alamat cabang, dan data pelanggan ditulis ulang di setiap transaksi.
- **Anomali Pembaruan & Penyisipan**: mengubah nama cabang atau menambah addon baru sulit dilakukan tanpa mengubah baris pesanan.
- **Ketergantungan Transitif**: `negara_merek` bergantung pada `merek`, bukan pada `kode_booking`.

## 2. Penerapan Normalisasi hingga 3NF
1. **1NF (Atomik & Tanpa Grup Berulang)**:
   - Daftar spesifikasi unit dipisah menjadi tabel `item_specifications(id, item_id, spec_key, spec_value)`.
   - Rincian item & add-on per booking dipisah menjadi `booking_items(id, booking_id, line_type, description, qty, days, unit_price, subtotal)`.
2. **2NF (Ketergantungan Fungsional Penuh pada Kunci Utama)**:
   - Pada relasi banyak-ke-banyak `role_permissions(role_id, permission_id)` dan `user_roles(user_id, role_id)`, seluruh atribut non-kunci (`expires_at`) bergantung penuh pada pasangan kunci.
3. **3NF (Menghilangkan Ketergantungan Transitif)**:
   - Atribut merek (`brands`), kategori (`categories`), lokasi (`locations`), mata uang (`ref_currencies`), status acuan (`ref_statuses`), dan organisasi (`organizations`) dipisahkan ke tabel induk masing-masing yang dirujuk melalui `FOREIGN KEY`.

## 3. Denormalisasi Terkendali dengan Alasan Tertulis
- `bookings.base_price` & `bookings.total_price` disimpan pada tabel `bookings` untuk mempercepat agregasi laporan tanpa menghitung ulang ribuan baris `booking_items` setiap saat, dan dijaga konsistensinya secara otomatis oleh trigger `trg_booking_items_after_ins/upd/del`.
- `daily_revenue_summary` merupakan tabel ringkasan terjadwal (*materialized summary*) untuk mempercepat grafik dashboard dan diperbarui berkala oleh `sp_refresh_daily_summary`.
