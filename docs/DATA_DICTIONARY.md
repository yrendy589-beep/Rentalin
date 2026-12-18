# Kamus Data Lengkap & Aturan Kunci Asing — DriveX RentAll (Fitur 24 & 26)

Dokumen ini dihasilkan langsung dari skema aktif `rentall_db` (**78 tabel dasar** dan **6 view**).

## 1. Aturan Kunci Asing (Foreign Key) & Alasannya (Fitur 26)
- `ON DELETE RESTRICT` pada `bookings.user_id`, `bookings.item_id`, `rental_items.category_id`, `rental_items.brand_id`, `rental_items.location_id`, `currency_rates.currency_code`: mencegah penghapusan fisik data induk yang masih memiliki transaksi keuangan atau unit aktif. Penghapusan dilakukan melalui *soft delete* (`deleted_at`) atau prosedur anonimisasi (`sp_anonymize_user`).
- `ON DELETE CASCADE` pada `booking_items.booking_id`, `payments.booking_id`, `item_specifications.item_id`, `user_sessions.user_id`, `role_permissions`, `user_roles`, `booking_attachments.booking_id`, `file_versions.attachment_id`: data rincian/anak tidak bermakna tanpa induknya.
- `ON DELETE SET NULL` pada `bookings.promo_id`, `reviews.booking_id`, `roles.parent_role_id`, `login_history.user_id`, `account_status_logs.actor_user_id`: menjaga rekaman riwayat transaksi/log tetap utuh meskipun promo/aktor induk dihapus.
- `ON UPDATE CASCADE`: menjamin konsistensi integritas referensial jika kunci utama berubah.

## 2. Kamus Data Seluruh Tabel & View (78 Tabel + 6 View)

### `access_reviews` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `target_user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `role_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `reviewer_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `decision` | `enum('retain','revoke')` | TIDAK | - | `contoh_teks` |
| `notes` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `reviewed_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `accounting_periods` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `period_ym` | `char(7)` | TIDAK | PRI | `contoh_teks` |
| `is_closed` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `closed_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `closed_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `reopen_reason` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `reopened_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `reopened_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |

### `account_status_logs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `target_user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `actor_user_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `old_status` | `varchar(30)` | TIDAK | - | `contoh_teks` |
| `new_status` | `varchar(30)` | TIDAK | - | `contoh_teks` |
| `reason` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `activity_logs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `page` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `action` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `details` | `text` | YA | DEFAULT NULL | `contoh_teks` |
| `ip_address` | `varchar(45)` | TIDAK | - | `127.0.0.1` |
| `created_at` | `timestamp` | TIDAK | MUL, DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `ai_action_approvals` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `action_name` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `payload_json` | `text` | TIDAK | - | `{"key":"val"}` |
| `ai_rationale` | `text` | TIDAK | - | `contoh_teks` |
| `status` | `enum('pending','approved','rejected')` | TIDAK | DEFAULT 'pending' | `contoh_teks` |
| `reviewed_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `review_notes` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `reviewed_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `ai_call_logs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `feature_code` | `varchar(40)` | TIDAK | - | `contoh_teks` |
| `model_name` | `varchar(60)` | TIDAK | DEFAULT 'drivex-local-nlp-v1' | `contoh_teks` |
| `prompt_masked` | `text` | TIDAK | - | `contoh_teks` |
| `response_text` | `longtext` | YA | DEFAULT NULL | `contoh_teks` |
| `tokens_in` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `tokens_out` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `estimated_cost_idr` | `decimal(10,2)` | TIDAK | DEFAULT 0.00 | `100.00` |
| `status` | `enum('success','blocked_quota','blocked_policy','error')` | TIDAK | DEFAULT 'success' | `contoh_teks` |
| `latency_ms` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `ai_document_summaries` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `doc_type` | `varchar(40)` | TIDAK | MUL | `contoh_teks` |
| `doc_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `source_hash` | `char(64)` | TIDAK | - | `a3f9...64hex` |
| `summary_text` | `text` | TIDAK | - | `contoh_teks` |
| `model_version` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `flagged_inaccurate` | `tinyint(1)` | TIDAK | DEFAULT 0 | `15850.0000` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `ai_eval_cases` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `question` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `expected_keywords` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `category` | `varchar(40)` | TIDAK | DEFAULT 'general' | `contoh_teks` |

### `ai_eval_runs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `model_version` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `total_cases` | `int(10) unsigned` | TIDAK | - | `10` |
| `passed_cases` | `int(10) unsigned` | TIDAK | - | `10` |
| `score_percent` | `decimal(5,2)` | TIDAK | - | `100.00` |
| `details_json` | `longtext` | YA | DEFAULT NULL | `{"key":"val"}` |
| `run_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `ai_user_quotas` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `user_id` | `int(10) unsigned` | TIDAK | PRI | `1` |
| `daily_limit` | `int(10) unsigned` | TIDAK | DEFAULT 30 | `10` |
| `updated_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `updated_at` | `timestamp` | TIDAK | DEFAULT current_timestamp(), on update current_timestamp() | `2026-12-18 10:00:00` |

### `api_keys` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `key_prefix` | `varchar(12)` | TIDAK | - | `contoh_teks` |
| `key_hash` | `char(64)` | TIDAK | UNI | `a3f9...64hex` |
| `rate_limit_per_min` | `int(10) unsigned` | TIDAK | DEFAULT 60 | `15850.0000` |
| `last_used_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `revoked_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `api_rate_limits` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `bucket_key` | `varchar(100)` | TIDAK | PRI | `contoh_teks` |
| `window_start` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `request_count` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |

### `approval_rules` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `rule_name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `min_amount` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `max_amount` | `decimal(12,2)` | YA | DEFAULT NULL | `500000.00` |
| `required_levels` | `tinyint(3) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `approver_role_code` | `varchar(40)` | TIDAK | - | `contoh_teks` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |

### `app_settings` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `setting_key` | `varchar(80)` | TIDAK | UNI | `contoh_teks` |
| `setting_value` | `text` | TIDAK | - | `contoh_teks` |
| `updated_at` | `timestamp` | TIDAK | DEFAULT current_timestamp(), on update current_timestamp() | `2026-12-18 10:00:00` |

### `audit_logs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `table_name` | `varchar(60)` | TIDAK | MUL | `contoh_teks` |
| `record_id` | `varchar(60)` | TIDAK | - | `1` |
| `action` | `enum('INSERT','UPDATE','DELETE')` | TIDAK | - | `contoh_teks` |
| `old_values` | `longtext` | YA | DEFAULT NULL | `contoh_teks` |
| `new_values` | `longtext` | YA | DEFAULT NULL | `contoh_teks` |
| `ip_address` | `varchar(45)` | YA | DEFAULT NULL | `127.0.0.1` |
| `prev_hash` | `char(64)` | TIDAK | - | `a3f9...64hex` |
| `row_hash` | `char(64)` | TIDAK | - | `a3f9...64hex` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `audit_logs_archive` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI | `1` |
| `user_id` | `int(10) unsigned` | YA | DEFAULT NULL | `1` |
| `table_name` | `varchar(60)` | TIDAK | MUL | `contoh_teks` |
| `record_id` | `varchar(60)` | TIDAK | - | `1` |
| `action` | `enum('INSERT','UPDATE','DELETE')` | TIDAK | - | `contoh_teks` |
| `old_values` | `longtext` | YA | DEFAULT NULL | `contoh_teks` |
| `new_values` | `longtext` | YA | DEFAULT NULL | `contoh_teks` |
| `ip_address` | `varchar(45)` | YA | DEFAULT NULL | `127.0.0.1` |
| `prev_hash` | `char(64)` | TIDAK | - | `a3f9...64hex` |
| `row_hash` | `char(64)` | TIDAK | - | `a3f9...64hex` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp(), on update current_timestamp() | `2026-12-18 10:00:00` |
| `archived_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `background_jobs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `job_type` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `payload_json` | `longtext` | YA | DEFAULT NULL | `{"key":"val"}` |
| `status` | `enum('pending','running','completed','failed')` | TIDAK | MUL, DEFAULT 'pending' | `contoh_teks` |
| `attempts` | `tinyint(3) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `max_attempts` | `tinyint(3) unsigned` | TIDAK | DEFAULT 3 | `10` |
| `result_text` | `text` | YA | DEFAULT NULL | `contoh_teks` |
| `created_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `started_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `finished_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `bookings` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `organization_id` | `int(10) unsigned` | TIDAK | MUL, DEFAULT 1 | `1` |
| `booking_code` | `varchar(30)` | TIDAK | UNI | `DRX-20261218-00001` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `item_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `pickup_location_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `dropoff_location_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `promo_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `rental_mode` | `enum('harian','one_way','jangka_panjang')` | TIDAK | DEFAULT 'harian' | `contoh_teks` |
| `pickup_date` | `date` | TIDAK | - | `2026-12-18` |
| `pickup_time` | `time` | TIDAK | DEFAULT '09:00:00' | `09:00:00` |
| `dropoff_date` | `date` | TIDAK | - | `2026-12-18` |
| `dropoff_time` | `time` | TIDAK | DEFAULT '09:00:00' | `09:00:00` |
| `due_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `total_days` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `base_price` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `discount_amount` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `deposit_amount` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `total_price` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `currency_code` | `char(3)` | TIDAK | DEFAULT 'IDR' | `IDR` |
| `exchange_rate` | `decimal(14,4)` | TIDAK | DEFAULT 1.0000 | `15850.0000` |
| `notes` | `text` | YA | DEFAULT NULL | `contoh_teks` |
| `idempotency_key` | `varchar(64)` | YA | UNI, DEFAULT NULL | `contoh_teks` |
| `status` | `enum('draft','pending','confirmed','active','completed','cancelled')` | TIDAK | DEFAULT 'pending' | `contoh_teks` |
| `approval_status` | `enum('not_required','pending_l1','pending_l2','approved','rejected')` | TIDAK | DEFAULT 'not_required' | `contoh_teks` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `booking_approvals` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `level_no` | `tinyint(3) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `approver_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `decision` | `enum('pending','approved','rejected')` | TIDAK | DEFAULT 'pending' | `contoh_teks` |
| `reason` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `decided_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `booking_attachments` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `uploaded_by` | `int(10) unsigned` | TIDAK | MUL | `10` |
| `original_name` | `varchar(180)` | TIDAK | - | `contoh_teks` |
| `stored_name` | `varchar(120)` | TIDAK | - | `contoh_teks` |
| `mime_type` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `file_size` | `int(10) unsigned` | TIDAK | - | `10` |
| `current_version` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `is_archived` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `booking_comments` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `comment_text` | `text` | TIDAK | - | `contoh_teks` |
| `mentioned_user_ids` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `deleted_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `deleted_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `booking_items` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `item_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `line_type` | `enum('unit','addon','insurance','driver')` | TIDAK | DEFAULT 'unit' | `contoh_teks` |
| `description` | `varchar(140)` | TIDAK | - | `contoh_teks` |
| `qty` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `days` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `unit_price` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `subtotal` | `decimal(12,2)` | TIDAK | - | `100.00` |
| `returned_qty` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `booking_refund_items` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `booking_item_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `refund_qty` | `int(10) unsigned` | TIDAK | - | `10` |
| `refund_amount` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `reason` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `processed_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `booking_status_history` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `old_status` | `varchar(30)` | YA | DEFAULT NULL | `contoh_teks` |
| `new_status` | `varchar(30)` | TIDAK | - | `contoh_teks` |
| `changed_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `reason` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `brands` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `type` | `enum('mobil','motor','hp','all')` | TIDAK | DEFAULT 'all' | `contoh_teks` |
| `country` | `varchar(60)` | YA | DEFAULT NULL | `contoh_teks` |
| `deleted_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `categories` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `parent_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `type` | `enum('mobil','motor','hp')` | TIDAK | - | `contoh_teks` |
| `name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `slug` | `varchar(90)` | TIDAK | UNI | `contoh_teks` |
| `description` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `icon` | `varchar(50)` | TIDAK | DEFAULT 'car' | `contoh_teks` |
| `image` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `starting_price` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `spec_primary_label` | `varchar(60)` | TIDAK | DEFAULT '' | `contoh_teks` |
| `spec_secondary_label` | `varchar(60)` | TIDAK | DEFAULT '' | `contoh_teks` |
| `sort_order` | `int(11)` | TIDAK | DEFAULT 0 | `10` |
| `deleted_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `currency_rates` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `currency_code` | `char(3)` | TIDAK | MUL | `IDR` |
| `rate_to_idr` | `decimal(14,4)` | TIDAK | - | `15850.0000` |
| `valid_from` | `date` | TIDAK | - | `2026-12-18` |
| `valid_until` | `date` | TIDAK | - | `2026-12-18` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `daily_revenue_summary` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `summary_date` | `date` | TIDAK | PRI | `2026-12-18` |
| `item_type` | `enum('mobil','motor','hp')` | TIDAK | PRI | `contoh_teks` |
| `total_bookings` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `total_revenue` | `decimal(14,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `avg_booking_value` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `100.00` |
| `updated_at` | `timestamp` | TIDAK | DEFAULT current_timestamp(), on update current_timestamp() | `2026-12-18 10:00:00` |

### `document_sequences` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `seq_key` | `varchar(30)` | TIDAK | PRI | `contoh_teks` |
| `prefix` | `varchar(20)` | TIDAK | - | `contoh_teks` |
| `current_val` | `bigint(20) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `updated_at` | `timestamp` | TIDAK | DEFAULT current_timestamp(), on update current_timestamp() | `2026-12-18 10:00:00` |

### `email_outbox` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `recipient_email` | `varchar(120)` | TIDAK | - | `budi@gmail.com` |
| `subject` | `varchar(180)` | TIDAK | - | `contoh_teks` |
| `body_text` | `longtext` | TIDAK | - | `contoh_teks` |
| `status` | `enum('pending','sent','failed')` | TIDAK | MUL, DEFAULT 'pending' | `contoh_teks` |
| `attempts` | `tinyint(3) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `last_error` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `sent_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `email_verification_tokens` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `token_hash` | `char(64)` | TIDAK | UNI | `a3f9...64hex` |
| `expires_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `verified_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `error_logs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `severity` | `enum('INFO','WARNING','ERROR','CRITICAL')` | TIDAK | MUL, DEFAULT 'ERROR' | `contoh_teks` |
| `message` | `text` | TIDAK | - | `contoh_teks` |
| `file_path` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `line_no` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `context_json` | `longtext` | YA | DEFAULT NULL | `{"key":"val"}` |
| `user_id` | `int(10) unsigned` | YA | DEFAULT NULL | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `external_api_cache` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `cache_key` | `varchar(100)` | TIDAK | PRI | `contoh_teks` |
| `provider` | `varchar(40)` | TIDAK | - | `contoh_teks` |
| `payload_json` | `longtext` | TIDAK | - | `{"key":"val"}` |
| `expires_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `fetched_at` | `timestamp` | TIDAK | DEFAULT current_timestamp(), on update current_timestamp() | `2026-12-18 10:00:00` |

### `file_versions` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `attachment_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `version_no` | `int(10) unsigned` | TIDAK | - | `10` |
| `stored_name` | `varchar(120)` | TIDAK | - | `contoh_teks` |
| `file_size` | `int(10) unsigned` | TIDAK | - | `10` |
| `uploaded_by` | `int(10) unsigned` | TIDAK | - | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `idempotency_keys` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `idem_key` | `varchar(64)` | TIDAK | UNI | `contoh_teks` |
| `user_id` | `int(10) unsigned` | YA | DEFAULT NULL | `1` |
| `endpoint` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `response_json` | `longtext` | YA | DEFAULT NULL | `{"key":"val"}` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `inventory_mutations` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `item_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `ref_type` | `enum('initial','booking','cancel_reversal','return','partial_return','adjustment')` | TIDAK | - | `contoh_teks` |
| `ref_id` | `int(10) unsigned` | YA | DEFAULT NULL | `1` |
| `qty_delta` | `int(11)` | TIDAK | - | `10` |
| `balance_after` | `int(11)` | TIDAK | - | `10` |
| `notes` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `created_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `item_embeddings` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `item_id` | `int(10) unsigned` | TIDAK | PRI | `1` |
| `model_version` | `varchar(40)` | TIDAK | DEFAULT 'tfidf-v1' | `contoh_teks` |
| `vector_json` | `longtext` | TIDAK | - | `{"key":"val"}` |
| `updated_at` | `timestamp` | TIDAK | DEFAULT current_timestamp(), on update current_timestamp() | `2026-12-18 10:00:00` |

### `item_specifications` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `item_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `spec_key` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `spec_value` | `varchar(120)` | TIDAK | - | `contoh_teks` |

### `locations` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `organization_id` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `1` |
| `name` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `city` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `address` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `phone` | `varchar(30)` | TIDAK | - | `081288991122` |
| `open_hours` | `varchar(60)` | TIDAK | DEFAULT '07:00 - 22:00 WIB' | `contoh_teks` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `deleted_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `login_history` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `identifier` | `varchar(120)` | TIDAK | - | `contoh_teks` |
| `ip_address` | `varchar(45)` | TIDAK | MUL | `127.0.0.1` |
| `user_agent` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `device_label` | `varchar(100)` | TIDAK | DEFAULT 'Web Browser' | `contoh_teks` |
| `login_method` | `varchar(30)` | TIDAK | DEFAULT 'password' | `contoh_teks` |
| `success` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `failure_reason` | `varchar(120)` | YA | DEFAULT NULL | `contoh_teks` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `magic_login_tokens` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `token_hash` | `char(64)` | TIDAK | UNI | `a3f9...64hex` |
| `expires_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `used_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `master_versions` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `entity_type` | `varchar(40)` | TIDAK | MUL | `contoh_teks` |
| `entity_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `version_no` | `int(10) unsigned` | TIDAK | - | `10` |
| `snapshot_json` | `longtext` | TIDAK | - | `{"key":"val"}` |
| `changed_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `change_reason` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `merged_records_archive` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `entity_type` | `varchar(40)` | TIDAK | - | `contoh_teks` |
| `source_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `target_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `snapshot_json` | `longtext` | TIDAK | - | `{"key":"val"}` |
| `merged_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `notifications` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `notif_type` | `enum('security','booking','promo','system','mention')` | TIDAK | DEFAULT 'system' | `contoh_teks` |
| `title` | `varchar(140)` | TIDAK | - | `contoh_teks` |
| `message` | `text` | TIDAK | - | `contoh_teks` |
| `link_url` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `is_read` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `notification_preferences` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `user_id` | `int(10) unsigned` | TIDAK | PRI | `1` |
| `notif_type` | `enum('security','booking','promo','system','mention')` | TIDAK | PRI | `contoh_teks` |
| `is_enabled` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |

### `organizations` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `code` | `varchar(30)` | TIDAK | UNI | `contoh_teks` |
| `name` | `varchar(120)` | TIDAK | - | `contoh_teks` |
| `city` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `password_reset_tokens` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `token_hash` | `char(64)` | TIDAK | UNI | `a3f9...64hex` |
| `expires_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `used_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `payments` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `payment_method` | `enum('qris','bca_va','mandiri_va','gopay','ovo','credit_card','cash')` | TIDAK | DEFAULT 'qris' | `contoh_teks` |
| `amount` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `payment_status` | `enum('unpaid','pending','paid','failed','expired','refunded','partial_refund')` | TIDAK | DEFAULT 'unpaid' | `contoh_teks` |
| `transaction_ref` | `varchar(60)` | YA | DEFAULT NULL | `contoh_teks` |
| `paid_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `permissions` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `code` | `varchar(60)` | TIDAK | UNI | `contoh_teks` |
| `module` | `varchar(40)` | TIDAK | - | `contoh_teks` |
| `description` | `varchar(255)` | TIDAK | - | `contoh_teks` |

### `privacy_consents` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `policy_version` | `varchar(20)` | TIDAK | DEFAULT 'v2.0' | `contoh_teks` |
| `ip_address` | `varchar(45)` | TIDAK | - | `127.0.0.1` |
| `consented_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `privacy_deletion_requests` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `reason` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `status` | `enum('pending','completed','rejected')` | TIDAK | DEFAULT 'pending' | `contoh_teks` |
| `due_date` | `date` | TIDAK | - | `2026-12-18` |
| `processed_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `processed_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `promos` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `organization_id` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `1` |
| `code` | `varchar(30)` | TIDAK | UNI | `contoh_teks` |
| `title` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `subtitle` | `varchar(160)` | YA | DEFAULT NULL | `contoh_teks` |
| `discount_type` | `enum('percent','fixed')` | TIDAK | DEFAULT 'percent' | `contoh_teks` |
| `discount_value` | `decimal(12,2)` | TIDAK | - | `100.00` |
| `min_days` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `applicable_type` | `enum('all','mobil','motor','hp')` | TIDAK | DEFAULT 'all' | `contoh_teks` |
| `max_usage` | `int(10) unsigned` | TIDAK | DEFAULT 1000 | `10` |
| `used_count` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `valid_from` | `date` | TIDAK | - | `2026-12-18` |
| `valid_until` | `date` | TIDAK | - | `2026-12-18` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `deleted_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `query_cache_store` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `cache_key` | `varchar(120)` | TIDAK | PRI | `contoh_teks` |
| `payload_json` | `longtext` | TIDAK | - | `{"key":"val"}` |
| `tag` | `varchar(40)` | TIDAK | MUL, DEFAULT 'general' | `contoh_teks` |
| `expires_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `recurring_bookings` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `item_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `location_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `interval_days` | `int(10) unsigned` | TIDAK | DEFAULT 30 | `10` |
| `duration_days` | `int(10) unsigned` | TIDAK | DEFAULT 7 | `10` |
| `next_run_date` | `date` | TIDAK | - | `2026-12-18` |
| `last_run_period` | `varchar(20)` | YA | DEFAULT NULL | `contoh_teks` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `ref_currencies` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `code` | `char(3)` | TIDAK | PRI | `contoh_teks` |
| `name` | `varchar(50)` | TIDAK | - | `contoh_teks` |
| `symbol` | `varchar(8)` | TIDAK | - | `contoh_teks` |

### `ref_statuses` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `domain` | `varchar(30)` | TIDAK | MUL | `contoh_teks` |
| `code` | `varchar(30)` | TIDAK | - | `contoh_teks` |
| `label_id` | `varchar(60)` | TIDAK | - | `1` |
| `label_en` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `badge_class` | `varchar(30)` | TIDAK | DEFAULT 'badge-neutral' | `contoh_teks` |

### `rental_items` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `organization_id` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `1` |
| `category_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `brand_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `location_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `item_type` | `enum('mobil','motor','hp')` | TIDAK | - | `contoh_teks` |
| `name` | `varchar(120)` | TIDAK | MUL | `contoh_teks` |
| `slug` | `varchar(140)` | TIDAK | UNI | `contoh_teks` |
| `plate_or_imei` | `varchar(50)` | TIDAK | - | `contoh_teks` |
| `year` | `smallint(5) unsigned` | TIDAK | - | `10` |
| `color` | `varchar(40)` | TIDAK | - | `contoh_teks` |
| `spec_one` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `spec_two` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `daily_price` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `discount_percent` | `tinyint(3) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `deposit_amount` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `stock_qty` | `int(11)` | TIDAK | DEFAULT 1 | `10` |
| `status` | `enum('available','rented','maintenance')` | TIDAK | DEFAULT 'available' | `10` |
| `is_featured` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `is_top_deal` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `image` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `description` | `text` | TIDAK | - | `contoh_teks` |
| `deleted_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `version_no` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `rental_returns` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | TIDAK | UNI | `1` |
| `returned_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `condition_status` | `enum('good','minor_damage','major_damage')` | TIDAK | DEFAULT 'good' | `contoh_teks` |
| `late_hours` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `late_fee` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `damage_fee` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `deposit_refunded` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `100.00` |
| `inspector_notes` | `text` | YA | DEFAULT NULL | `contoh_teks` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `reviews` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `booking_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `item_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `rating` | `tinyint(3) unsigned` | TIDAK | DEFAULT 5 | `10` |
| `comment` | `text` | TIDAK | - | `contoh_teks` |
| `ai_sentiment` | `enum('positif','netral','negatif')` | YA | DEFAULT NULL | `contoh_teks` |
| `ai_topic` | `varchar(60)` | YA | DEFAULT NULL | `contoh_teks` |
| `final_sentiment` | `enum('positif','netral','negatif')` | YA | DEFAULT NULL | `contoh_teks` |
| `reviewed_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `reviewed_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `is_featured` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `roles` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `code` | `varchar(40)` | TIDAK | UNI | `contoh_teks` |
| `name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `description` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `parent_role_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `role_change_requests` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `target_user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `role_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `action_type` | `enum('grant','revoke','grant_temp')` | TIDAK | - | `contoh_teks` |
| `expires_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `reason` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `requested_by` | `int(10) unsigned` | TIDAK | MUL | `10` |
| `status` | `enum('pending','approved','rejected')` | TIDAK | DEFAULT 'pending' | `contoh_teks` |
| `approved_by` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `10` |
| `decision_notes` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `decided_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `role_permissions` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `role_id` | `int(10) unsigned` | TIDAK | PRI | `1` |
| `permission_id` | `int(10) unsigned` | TIDAK | PRI | `1` |

### `saved_report_filters` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `filter_json` | `text` | TIDAK | - | `{"key":"val"}` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `scheduled_reports` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `report_type` | `varchar(50)` | TIDAK | - | `contoh_teks` |
| `recipient_email` | `varchar(120)` | TIDAK | - | `budi@gmail.com` |
| `frequency` | `enum('daily','weekly','monthly')` | TIDAK | DEFAULT 'weekly' | `contoh_teks` |
| `last_sent_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `security_alerts` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `alert_type` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `severity` | `enum('low','medium','high','critical')` | TIDAK | DEFAULT 'medium' | `contoh_teks` |
| `user_id` | `int(10) unsigned` | YA | DEFAULT NULL | `1` |
| `ip_address` | `varchar(45)` | YA | DEFAULT NULL | `127.0.0.1` |
| `description` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `is_resolved` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `resolved_by` | `int(10) unsigned` | YA | DEFAULT NULL | `10` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `slow_query_logs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `query_hash` | `char(64)` | TIDAK | MUL | `a3f9...64hex` |
| `sql_text` | `text` | TIDAK | - | `contoh_teks` |
| `duration_ms` | `decimal(10,2)` | TIDAK | - | `100.00` |
| `page` | `varchar(100)` | YA | DEFAULT NULL | `contoh_teks` |
| `status` | `enum('open','indexed','ignored')` | TIDAK | DEFAULT 'open' | `contoh_teks` |
| `resolution_notes` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `stock_holds` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `item_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `pickup_date` | `date` | TIDAK | - | `2026-12-18` |
| `dropoff_date` | `date` | TIDAK | - | `2026-12-18` |
| `qty` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `expires_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `released_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `telemetry_logs` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `event_type` | `varchar(40)` | TIDAK | MUL | `contoh_teks` |
| `user_id` | `int(10) unsigned` | YA | DEFAULT NULL | `1` |
| `item_id` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `1` |
| `duration_ms` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `meta_json` | `varchar(255)` | YA | DEFAULT NULL | `{"key":"val"}` |
| `created_at` | `datetime` | TIDAK | PRI, DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `two_factor_codes` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `code_hash` | `char(64)` | TIDAK | - | `a3f9...64hex` |
| `expires_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `used_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `ui_translations` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `t_key` | `varchar(80)` | TIDAK | PRI | `contoh_teks` |
| `text_id` | `varchar(255)` | TIDAK | - | `1` |
| `text_en` | `varchar(255)` | TIDAK | - | `contoh_teks` |

### `users` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `name` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `username` | `varchar(60)` | YA | UNI, DEFAULT NULL | `contoh_teks` |
| `email` | `varchar(120)` | TIDAK | UNI | `budi@gmail.com` |
| `phone` | `varchar(25)` | TIDAK | - | `081288991122` |
| `password_hash` | `varchar(255)` | TIDAK | - | `a3f9...64hex` |
| `has_password` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `role` | `enum('customer','admin')` | TIDAK | DEFAULT 'customer' | `contoh_teks` |
| `organization_id` | `int(10) unsigned` | TIDAK | MUL, DEFAULT 1 | `1` |
| `branch_id` | `int(10) unsigned` | YA | DEFAULT NULL | `1` |
| `address` | `text` | YA | DEFAULT NULL | `contoh_teks` |
| `ktp_number` | `varchar(32)` | YA | DEFAULT NULL | `contoh_teks` |
| `ktp_encrypted` | `text` | YA | DEFAULT NULL | `contoh_teks` |
| `sim_number` | `varchar(32)` | YA | DEFAULT NULL | `contoh_teks` |
| `sim_encrypted` | `text` | YA | DEFAULT NULL | `contoh_teks` |
| `encryption_key_version` | `tinyint(3) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `avatar` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `preferred_lang` | `enum('id','en')` | TIDAK | DEFAULT 'id' | `contoh_teks` |
| `last_login_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `storage_quota_bytes` | `bigint(20) unsigned` | TIDAK | DEFAULT 10485760 | `10` |
| `deleted_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `account_status` | `enum('pending_verification','active','locked','disabled','anonymized')` | TIDAK | DEFAULT 'active' | `contoh_teks` |
| `email_verified_at` | `datetime` | YA | DEFAULT NULL | `budi@gmail.com` |
| `failed_login_attempts` | `tinyint(3) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `locked_until` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `two_factor_enabled` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `user_external_identities` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `provider` | `enum('google','facebook','x')` | TIDAK | MUL | `contoh_teks` |
| `provider_user_id` | `varchar(120)` | TIDAK | - | `1` |
| `provider_email` | `varchar(120)` | YA | DEFAULT NULL | `budi@gmail.com` |
| `display_name` | `varchar(120)` | YA | DEFAULT NULL | `contoh_teks` |
| `linked_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `user_roles` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `role_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `assigned_by` | `int(10) unsigned` | YA | MUL, DEFAULT NULL | `10` |
| `expires_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `user_sessions` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `session_token_hash` | `char(64)` | TIDAK | UNI | `a3f9...64hex` |
| `device_name` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `ip_address` | `varchar(45)` | TIDAK | - | `127.0.0.1` |
| `user_agent` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `is_trusted` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `last_activity_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `expires_at` | `datetime` | TIDAK | - | `2026-12-18 10:00:00` |
| `revoked_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `webhook_deliveries` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `subscription_id` | `int(10) unsigned` | TIDAK | MUL | `1` |
| `event_name` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `payload_json` | `longtext` | TIDAK | - | `{"key":"val"}` |
| `signature` | `varchar(128)` | TIDAK | - | `a3f9...64hex` |
| `http_status` | `int(11)` | YA | DEFAULT NULL | `10` |
| `attempt_count` | `tinyint(3) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `max_attempts` | `tinyint(3) unsigned` | TIDAK | DEFAULT 4 | `10` |
| `status` | `enum('pending','delivered','retrying','failed')` | TIDAK | DEFAULT 'pending' | `contoh_teks` |
| `next_retry_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `last_error` | `varchar(255)` | YA | DEFAULT NULL | `contoh_teks` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `webhook_events` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `bigint(20) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `event_id` | `varchar(80)` | TIDAK | UNI | `1` |
| `provider` | `varchar(40)` | TIDAK | DEFAULT 'midtrans_sim' | `contoh_teks` |
| `booking_code` | `varchar(30)` | TIDAK | - | `DRX-20261218-00001` |
| `status` | `varchar(30)` | TIDAK | - | `contoh_teks` |
| `payload_json` | `longtext` | TIDAK | - | `{"key":"val"}` |
| `signature` | `varchar(128)` | TIDAK | - | `a3f9...64hex` |
| `processed_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `webhook_subscriptions` (BASE TABLE)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | PRI, auto_increment | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `target_url` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `secret_key` | `varchar(120)` | TIDAK | - | `contoh_teks` |
| `event_types` | `varchar(255)` | TIDAK | DEFAULT 'booking.created,payment.paid' | `contoh_teks` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `v_branch_performance` (VIEW)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `location_id` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `1` |
| `location_name` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `city` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `organization_id` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `1` |
| `total_bookings` | `bigint(21)` | TIDAK | DEFAULT 0 | `10` |
| `total_revenue` | `decimal(34,2)` | YA | DEFAULT NULL | `500000.00` |

### `v_category_revenue` (VIEW)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `item_type` | `enum('mobil','motor','hp')` | YA | - | `contoh_teks` |
| `category_name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `total_bookings` | `bigint(21)` | TIDAK | DEFAULT 0 | `10` |
| `paid_revenue` | `decimal(34,2)` | YA | DEFAULT NULL | `500000.00` |
| `avg_booking_value` | `decimal(16,6)` | YA | DEFAULT NULL | `100.00` |

### `v_customer_bookings` (VIEW)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `1` |
| `booking_code` | `varchar(30)` | TIDAK | - | `DRX-20261218-00001` |
| `organization_id` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `1` |
| `user_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `customer_name` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `item_id` | `int(10) unsigned` | TIDAK | - | `1` |
| `item_name` | `varchar(120)` | TIDAK | - | `contoh_teks` |
| `item_type` | `enum('mobil','motor','hp')` | TIDAK | - | `contoh_teks` |
| `pickup_location` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `dropoff_location` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `rental_mode` | `enum('harian','one_way','jangka_panjang')` | TIDAK | DEFAULT 'harian' | `contoh_teks` |
| `pickup_date` | `date` | TIDAK | - | `2026-12-18` |
| `dropoff_date` | `date` | TIDAK | - | `2026-12-18` |
| `total_days` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `10` |
| `base_price` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `discount_amount` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `deposit_amount` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `total_price` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `status` | `enum('draft','pending','confirmed','active','completed','cancelled')` | TIDAK | DEFAULT 'pending' | `contoh_teks` |
| `approval_status` | `enum('not_required','pending_l1','pending_l2','approved','rejected')` | TIDAK | DEFAULT 'not_required' | `contoh_teks` |
| `due_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |
| `payment_status` | `varchar(14)` | YA | DEFAULT NULL | `contoh_teks` |
| `payment_method` | `varchar(11)` | YA | DEFAULT NULL | `contoh_teks` |

### `v_customer_safe_users` (VIEW)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `1` |
| `username` | `varchar(60)` | YA | DEFAULT NULL | `contoh_teks` |
| `name` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `masked_email` | `varchar(126)` | TIDAK | DEFAULT '' | `budi@gmail.com` |
| `masked_phone` | `varchar(10)` | TIDAK | DEFAULT '' | `081288991122` |
| `role` | `enum('customer','admin')` | TIDAK | DEFAULT 'customer' | `contoh_teks` |
| `organization_id` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `1` |
| `account_status` | `enum('pending_verification','active','locked','disabled','anonymized')` | TIDAK | DEFAULT 'active' | `contoh_teks` |
| `is_active` | `tinyint(1)` | TIDAK | DEFAULT 1 | `1` |
| `last_login_at` | `datetime` | YA | DEFAULT NULL | `2026-12-18 10:00:00` |
| `created_at` | `timestamp` | TIDAK | DEFAULT current_timestamp() | `2026-12-18 10:00:00` |

### `v_dashboard_kpi` (VIEW)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `total_paid_revenue` | `decimal(34,2)` | YA | DEFAULT NULL | `500000.00` |
| `active_bookings` | `bigint(21)` | YA | DEFAULT NULL | `10` |
| `overdue_bookings` | `bigint(21)` | YA | DEFAULT NULL | `10` |
| `total_units` | `bigint(21)` | YA | DEFAULT NULL | `10` |
| `total_customers` | `bigint(21)` | YA | DEFAULT NULL | `10` |

### `v_public_catalog` (VIEW)

| Kolom | Tipe Data | Boleh Kosong | Kunci / Default | Contoh Isi |
| :--- | :--- | :---: | :--- | :--- |
| `id` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `1` |
| `organization_id` | `int(10) unsigned` | TIDAK | DEFAULT 1 | `1` |
| `item_type` | `enum('mobil','motor','hp')` | TIDAK | - | `contoh_teks` |
| `name` | `varchar(120)` | TIDAK | - | `contoh_teks` |
| `slug` | `varchar(140)` | TIDAK | - | `contoh_teks` |
| `year` | `smallint(5) unsigned` | TIDAK | - | `10` |
| `color` | `varchar(40)` | TIDAK | - | `contoh_teks` |
| `spec_one` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `spec_two` | `varchar(60)` | TIDAK | - | `contoh_teks` |
| `daily_price` | `decimal(12,2)` | TIDAK | - | `500000.00` |
| `discount_percent` | `tinyint(3) unsigned` | TIDAK | DEFAULT 0 | `10` |
| `effective_price` | `decimal(17,2)` | YA | DEFAULT NULL | `500000.00` |
| `deposit_amount` | `decimal(12,2)` | TIDAK | DEFAULT 0.00 | `500000.00` |
| `stock_qty` | `int(11)` | TIDAK | DEFAULT 1 | `10` |
| `status` | `enum('available','rented','maintenance')` | TIDAK | DEFAULT 'available' | `10` |
| `is_featured` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `is_top_deal` | `tinyint(1)` | TIDAK | DEFAULT 0 | `1` |
| `image` | `varchar(255)` | TIDAK | - | `contoh_teks` |
| `description` | `text` | TIDAK | - | `contoh_teks` |
| `category_id` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `1` |
| `category_name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `category_slug` | `varchar(90)` | TIDAK | - | `contoh_teks` |
| `brand_id` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `1` |
| `brand_name` | `varchar(80)` | TIDAK | - | `contoh_teks` |
| `location_id` | `int(10) unsigned` | TIDAK | DEFAULT 0 | `1` |
| `location_name` | `varchar(100)` | TIDAK | - | `contoh_teks` |
| `city` | `varchar(80)` | TIDAK | - | `contoh_teks` |

