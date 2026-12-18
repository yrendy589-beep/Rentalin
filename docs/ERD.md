# Entity Relationship Diagram (ERD) — DriveX RentAll Enterprise

Dokumen ini memetakan arsitektur skema relasional **78 tabel** dan **6 view** pada database `rentall_db` (MariaDB InnoDB, `utf8mb4_unicode_ci`).

```mermaid
erDiagram
    organizations ||--o{ users : "isolasi tenant"
    organizations ||--o{ rental_items : "milik cabang/org"
    organizations ||--o{ bookings : "transaksi org"
    users ||--o{ user_roles : "penugasan"
    roles ||--o{ user_roles : "memiliki"
    roles ||--o{ roles : "pewarisan parent_role_id"
    roles ||--o{ role_permissions : "izin"
    permissions ||--o{ role_permissions : "diberikan"
    users ||--o{ user_sessions : "sesi perangkat"
    users ||--o{ user_external_identities : "OAuth"
    users ||--o{ login_history : "riwayat masuk"
    users ||--o{ api_keys : "kunci API"
    categories ||--o{ categories : "hierarki parent_id"
    categories ||--o{ rental_items : "mengelompokkan"
    brands ||--o{ rental_items : "merek"
    locations ||--o{ rental_items : "lokasi unit"
    rental_items ||--o{ item_specifications : "spek detail"
    rental_items ||--o{ inventory_mutations : "mutasi stok"
    rental_items ||--o{ item_embeddings : "vektor semantik"
    users ||--o{ bookings : "memesan"
    rental_items ||--o{ bookings : "disewa"
    promos ||--o{ bookings : "diskon"
    bookings ||--|{ booking_items : "rincian 1:N"
    bookings ||--o{ payments : "pembayaran"
    bookings ||--o| rental_returns : "pengembalian"
    bookings ||--o{ booking_approvals : "persetujuan bertingkat"
    bookings ||--o{ booking_status_history : "jejak status"
    bookings ||--o{ booking_attachments : "lampiran berkas"
    booking_attachments ||--o{ file_versions : "versi berkas"
    bookings ||--o{ booking_comments : "diskusi @mention"
    bookings ||--o{ reviews : "ulasan"
```
