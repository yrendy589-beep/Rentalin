# Matriks Hak Akses & Bukti Uji — DriveX RentAll (Fitur 20)

| Izin (`permission.code`) | Customer | Operator (`+Customer`) | Branch Manager (`+Operator`) | Superadmin (`+Manager`) | Uji Positif / Negatif |
| :--- | :---: | :---: | :---: | :---: | :--- |
| `catalog.view`, `booking.create`, `booking.view_own`, `ai.use` | ✅ | ✅ (waris) | ✅ (waris) | ✅ (waris) | `tests/rbac_test.php` |
| `booking.view_branch`, `booking.process_return`, `payment.mark_paid` | ❌ | ✅ | ✅ (waris) | ✅ (waris) | Customer ditolak HTTP 403 |
| `booking.approve_l1`, `master.manage`, `master.import_export`, `report.view` | ❌ | ❌ | ✅ | ✅ (waris) | `tests/rbac_test.php` |
| `booking.view_all`, `booking.approve_l2`, `audit.view`, `rbac.manage`, `period.close`, `ai.manage`, `ops.manage` | ❌ | ❌ | ❌ | ✅ | `tests/rbac_test.php` |

## Akun Basis Data Berlapis (Hak Minimum - Fitur 19)
- `rentall_app` (`127.0.0.1` / `localhost`): `SELECT, INSERT, UPDATE, DELETE` pada tabel operasional + `EXECUTE` pada prosedur/fungsi, namun **HANYA `SELECT, INSERT`** (tanpa `UPDATE`/`DELETE`) pada `audit_logs`, `activity_logs`, dan `error_logs`.
- `rentall_readonly`: **HANYA `SELECT`** pada `VIEW` aman (`v_public_catalog`, `v_customer_safe_users`, `v_dashboard_kpi`, `v_category_revenue`, `v_branch_performance`, `v_customer_bookings`). Digunakan oleh fitur Text-to-SQL AI.
