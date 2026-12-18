# Analisis Kinerja, Indeks, Partisi & Pengujian Beban — DriveX RentAll (Fitur 72, 73, 74, 78, 114, 115)

## 1. Pembangkit Data Uji Skala Besar (Fitur 72)
- Skrip: [`scripts/seed_large_data.php`](../scripts/seed_large_data.php)
- Tabel target: `telemetry_logs` (**50.000 baris** tersebar pada 4 rentang periode tanggal `2026-05` s.d. `2027-03`).

## 2. Analisis `EXPLAIN` & Perbandingan Sebelum vs Sesudah Indeks (Fitur 73)

### Kueri 1: Filter Telemetri per Unit & Durasi (`WHERE item_id = 5 AND duration_ms > 50`)
| Metrik | Sebelum Indeks (`idx_tel_item_dur`) | Sesudah Indeks (`idx_tel_item_dur(item_id, duration_ms)`) |
| :--- | :--- | :--- |
| `type` | `ALL` (Full Table Scan) | `range` (Covering Index Scan) |
| `key` | `NULL` | `idx_tel_item_dur` |
| `rows` diperiksa | `50.091` | `1.983` |
| `Extra` | `Using where` | `Using where; Using index` |
| Waktu eksekusi terukur | **126,30 ms** | **3,83 ms** (~33x lebih cepat) |

### Kueri 2: Pencarian Katalog `LIKE` vs `FULLTEXT` (Fitur 153)
| Metrik | `WHERE name LIKE '%Hybrid%'` | `WHERE MATCH(name, description, spec_one, spec_two) AGAINST ('Hybrid')` |
| :--- | :--- | :--- |
| `type` | `ALL` | `fulltext` |
| `key` | `NULL` | `ft_rental_items_search` |
| `rows` diperiksa | Seluruh tabel | `1` (skor relevansi tertinggi muncul paling atas) |

## 3. Pemangkasan Partisi (`Partition Pruning` - Fitur 114)
Tabel `telemetry_logs` dipartisi menggunakan `PARTITION BY RANGE COLUMNS (created_at)` (`p202606`, `p202612`, `p202706`, `pmax`).
Hasil `EXPLAIN PARTITIONS SELECT COUNT(*) FROM telemetry_logs WHERE created_at >= '2026-01-01' AND created_at < '2026-07-01'`:
- `partitions`: **`p202606`** (hanya 1 dari 4 partisi yang disentuh!)
- `rows`: `12.359` (bukan `50.000`)
- Waktu eksekusi: **12,64 ms** (turun dari 131,71 ms sebelum optimasi `RANGE COLUMNS`).

## 4. Pengujian Beban & Query Cache (Fitur 78 & 115)
Dijalankan melalui [`tests/load_test.php`](../tests/load_test.php) (100x kueri katalog + 100x lookup cache KPI):
- **Uncached `v_public_catalog` (100 permintaan):** total `1723,18 ms`, rata-rata **`17,23 ms/req`**, `0` galat basis data.
- **Cached `query_cache_store` (100 permintaan):** total `117,85 ms`, rata-rata **`1,18 ms/req`** (~14,6x lebih cepat), dengan invalidasi otomatis per tag (`cache_invalidate_tag`).

## 5. Pemantauan Query Lambat (Fitur 74)
Helper `db_timed_fetch_all()` mencatat otomatis setiap kueri melebihi ambang (`150 ms`) ke tabel `slow_query_logs`, lengkap dengan alur tindak lanjut status (`open` -> `indexed` / `ignored`) di [`backend/admin/operations.php`](../backend/admin/operations.php).
