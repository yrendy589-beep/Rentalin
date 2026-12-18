# Panduan Pengguna per Peran — DriveX RentAll (Fitur 168)

## 1. Pelanggan (`customer`)
1. **Pendaftaran & Masuk (`register.php`, `login.php`):** Daftar akun baru dengan kata sandi kuat (min. 8 karakter, huruf besar/kecil, angka) dan setujui Kebijakan Privasi. Gunakan tautan verifikasi email, login reguler, Magic Link, atau OAuth (Google/Facebook/X).
2. **Pencarian & Katalog (`catalog.php`):** Saring unit berdasarkan jenis (Mobil/Motor/HP), kategori, merek, lokasi, dan pilih mode pencarian **FULLTEXT** atau **AI Semantik**.
3. **Pemesanan & Penahanan Stok (`detail.php`):** Pilih tanggal/jam, mata uang tampilan (`IDR`/`USD`/`SGD`), layanan tambahan, dan kode promo (`WEEKEND20`, `LONGTERM30`). Klik *Tahan Sementara 15 Menit* atau langsung *Konfirmasi & Booking Sekarang*.
4. **Booking Saya & Faktur (`my-bookings.php`, `invoice.php`):** Lakukan pembayaran simulasi webhook, cetak faktur PDF, unggah lampiran KTP/SIM (mendukung versi & pemulihan versi lama), diskusi dengan `@user_1` (admin), dan berikan ulasan setelah selesai.
5. **Profil, Keamanan & Privasi (`profile.php`):** Aktifkan 2FA OTP, kelola perangkat tepercaya, kelola kunci API, atur preferensi notifikasi, unduh data pribadi (JSON), atau ajukan penghapusan data.
6. **Asisten AI (`assistant.php`):** Tanyakan status booking Anda, promo aktif, jam cabang, atau rekomendasi unit.

## 2. Operator Cabang (`operator`)
*Mewarisi seluruh izin Pelanggan + hak operasional cabang:*
1. Buka **Panel Admin -> Booking & Periode (`backend/admin/bookings.php`)**.
2. Verifikasi pembayaran tunai/transfer dengan tombol **Lunas** (`payment.mark_paid`).
3. Ubah status serah-terima (`confirmed` -> `active` -> `completed`) dan catat inspeksi pengembalian unit serta perhitungan denda/retur sebagian melalui modal **Proses Kembali** (`booking.process_return`).

## 3. Manajer Cabang (`branch_manager`)
*Mewarisi seluruh izin Operator + manajemen master & laporan cabang:*
1. **Persetujuan Level 1 (`bookings.php`):** Menyetujui/menolak transaksi bernilai >= Rp 1.000.000 (aturan SoD mencegah menyetujui booking sendiri).
2. **Unit & Data Induk (`units.php`, `master.php`):** Tambah/ubah unit (otomatis menyimpan riwayat versi), hapus lembut/pulihkan, impor CSV massal, ekspor CSV/JSON, kelola promo, kurs mata uang, dan hierarki kategori.
3. **Laporan & Analitik (`reports.php`):** Lihat perbandingan antarperiode, tabel silang, grafik interaktif, simpan filter favorit, dan jadwalkan laporan email.

## 4. Super Administrator (`superadmin`)
*Mewarisi seluruh izin Manajer Cabang + kendali penuh sistem:*
1. **Persetujuan Level 2 & Penutupan Periode (`bookings.php`):** Menyetujui transaksi >= Rp 3.000.000 serta menutup/membuka kembali periode akuntansi (mengunci perubahan transaksi pada basis data).
2. **RBAC & Pengguna (`rbac.php`):** Ajukan/setujui perubahan hak akses (Dual Control), pemberian hak sementara, tinjauan hak akses berkala, nonaktifkan/aktifkan akun beralasan, dan anonimisasi PII pengguna.
3. **Audit & Log (`audit.php`):** Verifikasi keutuhan rantai hash SHA-256, filter audit per pelaku/tanggal/tabel, arsipkan log lama, dan tindak lanjuti peringatan keamanan.
4. **AI Center & Operasional (`ai_center.php`, `operations.php`, `database.php`):** Jalankan evaluasi 20 kasus uji AI, atur kuota AI, koreksi label sentimen ulasan, tinjau aksi AI berisiko, pantau kesehatan DB/replika, kelola antrean email/webhook/job, dan tindak lanjuti query lambat.
