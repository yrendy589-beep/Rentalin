<?php
declare(strict_types=1);
$footerLocations = db()->query('SELECT id, city FROM locations WHERE is_active = 1 ORDER BY id ASC LIMIT 5')->fetchAll();
?>
<!-- Dark Multi-Column Footer -->
<footer class="footer" id="lokasi">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-brand">
                <a href="<?= e(base_url('index.php')) ?>" class="brand" style="margin-bottom: 14px;">
                    <img class="brand-logo" src="<?= e(base_url('assets/images/rentalin-logo.png')) ?>" alt="Rentalin Mobility Rental">
                </a>
                <p>Partner terpercaya untuk sewa mobil, motor, dan smartphone flagship di Indonesia. Unit terawat, harga transparan, dan layanan cepat 24/7.</p>
                <div class="social-row">
                    <a href="#" aria-label="Facebook">f</a>
                    <a href="#" aria-label="Instagram">ig</a>
                    <a href="#" aria-label="X">x</a>
                    <a href="#" aria-label="YouTube">yt</a>
                </div>
            </div>

            <div>
                <h4>TAUTAN CEPAT</h4>
                <ul>
                    <li><a href="<?= e(base_url('index.php')) ?>">Beranda</a></li>
                    <li><a href="<?= e(base_url('catalog.php?type=mobil')) ?>">Sewa Mobil</a></li>
                    <li><a href="<?= e(base_url('catalog.php?type=motor')) ?>">Sewa Motor</a></li>
                    <li><a href="<?= e(base_url('catalog.php?type=hp')) ?>">Sewa HP Flagship</a></li>
                    <li><a href="<?= e(base_url('catalog.php?deals=1')) ?>">Promo &amp; Deals</a></li>
                    <li><a href="<?= e(base_url('my-bookings.php')) ?>">Cek Booking Saya</a></li>
                </ul>
            </div>

            <div>
                <h4>LAYANAN KAMI</h4>
                <ul>
                    <li><a href="<?= e(base_url('catalog.php?mode=harian')) ?>">Sewa Harian</a></li>
                    <li><a href="<?= e(base_url('catalog.php?mode=jangka_panjang')) ?>">Sewa Jangka Panjang</a></li>
                    <li><a href="<?= e(base_url('catalog.php?mode=one_way')) ?>">Antar Cabang (One Way)</a></li>
                    <li><a href="<?= e(base_url('catalog.php?type=hp')) ?>">Sewa HP Konser &amp; Event</a></li>
                    <li><a href="<?= e(base_url('admin/index.php')) ?>">Portal Admin</a></li>
                </ul>
            </div>

            <div>
                <h4>LOKASI POPULER</h4>
                <ul>
                    <?php foreach ($footerLocations as $loc): ?>
                        <li><a href="<?= e(base_url('catalog.php?location_id=' . $loc['id'])) ?>"><?= e($loc['city']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div>
                <h4>HUBUNGI KAMI</h4>
                <ul class="contact-list">
                    <li>📍 <?= e(setting('address', 'Jl. Jend. Sudirman Kav. 52, Jakarta')) ?></li>
                    <li>📞 <?= e(setting('phone', '(021) 555-7890')) ?></li>
                    <li>✉️ <?= e(setting('email', 'support@drivexrent.id')) ?></li>
                </ul>
            </div>

            <div>
                <h4>METODE PEMBAYARAN</h4>
                <div class="payment-badges">
                    <span class="pay-badge">QRIS</span>
                    <span class="pay-badge">BCA VA</span>
                    <span class="pay-badge">Mandiri</span>
                    <span class="pay-badge">GoPay</span>
                    <span class="pay-badge">OVO</span>
                    <span class="pay-badge">VISA</span>
                </div>
            </div>
        </div>

        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> <?= e(setting('site_name', 'DriveX RentAll')) ?>. Seluruh Hak Cipta Dilindungi.</span>
            <div class="footer-legal">
                <a href="#">Kebijakan Privasi</a>
                <span>|</span>
                <a href="#">Syarat &amp; Ketentuan</a>
            </div>
        </div>
    </div>
</footer>

<script src="<?= e(base_url('assets/js/main.js')) ?>"></script>
</body>
</html>
