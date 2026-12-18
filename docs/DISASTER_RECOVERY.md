# Rencana Pemulihan Bencana & Simulasi Backup/Restore/PITR — DriveX RentAll (Fitur 75, 76, 81)

## 1. Sasaran Pemulihan (RTO & RPO) & Penanggung Jawab
| Komponen | Target RTO (Maks. Downtime) | Target RPO (Maks. Kehilangan Data) | Penanggung Jawab |
| :--- | :--- | :--- | :--- |
| Basis Data Utama (`rentall_db`) | 30 menit | <= 5 menit (dengan `binary log`), <= 24 jam (backup harian) | Superadmin / DBA |
| Berkas Unggahan (`storage/uploads`) | 30 menit | 24 jam | Operator Infrastruktur |
| Layanan Web PHP | 15 menit | 0 (kode di repositori Git) | Lead Developer |

## 2. Prosedur Backup Terjadwal & Restore (Fitur 75)
1. **Backup Logis Otomatis (`mysqldump --routines --triggers --events --single-transaction`):**
   ```powershell
   php scripts/backup_db.php
   ```
   Berkas tersimpan di `storage/backups/backup_rentall_db_YYYYMMDD_HHMMSS.sql`.
2. **Simulasi Restore & Verifikasi Integritas ke DB Terisolasi (`rentall_db_verify`):**
   ```powershell
   php scripts/restore_db.php
   ```
   Memastikan jumlah tabel, view, dan baris transaksi sama persis dengan basis data sumber.

## 3. Pemulihan ke Titik Waktu Tertentu / Point-in-Time Recovery (Fitur 76)
Skrip [`scripts/pitr_recover.php`](../scripts/pitr_recover.php) menggabungkan cadangan penuh terakhir dengan `mysqlbinlog --stop-datetime="..."` untuk mengembalikan kondisi tepat sebelum kesalahan manusia (mis. penghapusan tidak sengaja):
```powershell
php scripts/pitr_recover.php --stop-datetime="2026-12-18 15:45:00"
```
*Catatan konfigurasi produksi:* Pastikan `log-bin=mysql-bin` aktif pada `my.ini` agar catatan perubahan biner terus direkam.

## 4. Bukti Hasil Uji Simulasi Terbaru
Simulasi dijalankan langsung pada lingkungan proyek:
- `php scripts/backup_db.php`:
  `Backup created: D:\SMT 5\rentall/storage/backups/backup_rentall_db_20261218_154742.sql (3990.1 KB)`
- `php scripts/restore_db.php`:
  `Tables: source=84, restored=84`
  `Bookings: source=4, restored=4`
  `Restore verification PASSED!`
- `php scripts/pitr_recover.php`:
  `Step 1 OK: Base backup restored to rentall_db_pitr.`
  `Verification: rentall_db_pitr.bookings count = 4`
  `PITR verification complete and staging DB cleaned up.`
