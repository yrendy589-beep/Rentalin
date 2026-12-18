<?php
declare(strict_types=1);
$pageTitle = 'Dokumentasi REST API v1 & v2';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-banner">
    <div class="container">
        <h1>Dokumentasi REST API DriveX RentAll (v1 &amp; v2)</h1>
        <p>Otentikasi menggunakan header <code>X-API-Key</code> (kelola di Profil), dilengkapi pembatasan laju (429) dan versi v1/v2 berdampingan.</p>
    </div>
</div>

<div class="container" style="padding:28px 0 60px; display:grid; gap:20px;">
    <div class="panel">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Daftar Endpoint Resmi</h3>
        <table class="data-table">
            <thead><tr><th>Method</th><th>Endpoint</th><th>Auth</th><th>Deskripsi</th><th>Uji Langsung</th></tr></thead>
            <tbody>
                <tr>
                    <td><span class="badge badge-info">GET</span></td>
                    <td><code><?= e(base_url('api/v1/units.php')) ?></code></td>
                    <td>Publik / Key</td>
                    <td>Daftar seluruh unit aktif (v1)</td>
                    <td><button type="button" class="btn btn-outline btn-sm" onclick="testEndpoint('<?= e(base_url('api/v1/units.php')) ?>')">Coba GET</button></td>
                </tr>
                <tr>
                    <td><span class="badge badge-info">GET</span></td>
                    <td><code><?= e(base_url('api/v2/units.php?currency=USD')) ?></code></td>
                    <td>Publik / Key</td>
                    <td>Daftar unit v2 dengan envelope <code>meta</code> &amp; konversi kurs</td>
                    <td><button type="button" class="btn btn-outline btn-sm" onclick="testEndpoint('<?= e(base_url('api/v2/units.php?currency=USD')) ?>')">Coba v2</button></td>
                </tr>
                <tr>
                    <td><span class="badge badge-warning">POST/PUT/DEL</span></td>
                    <td><code><?= e(base_url('api/v1/units.php')) ?></code></td>
                    <td><code>X-API-Key</code> (master.manage)</td>
                    <td>Tambah, ubah, atau soft-delete unit</td>
                    <td><small>201 / 200 / 401 / 403 / 404</small></td>
                </tr>
                <tr>
                    <td><span class="badge badge-info">GET / POST</span></td>
                    <td><code><?= e(base_url('api/v1/bookings.php')) ?></code></td>
                    <td><code>X-API-Key</code> / Sesi</td>
                    <td>Lihat booking milik pengguna atau buat booking atomik</td>
                    <td><button type="button" class="btn btn-outline btn-sm" onclick="testEndpoint('<?= e(base_url('api/v1/bookings.php')) ?>')">Coba GET</button></td>
                </tr>
                <tr>
                    <td><span class="badge badge-warning">POST</span></td>
                    <td><code><?= e(base_url('api/payment_webhook.php')) ?></code></td>
                    <td><code>X-Signature</code> (HMAC-SHA256)</td>
                    <td>Webhook penyedia pembayaran asinkron &amp; idempoten</td>
                    <td><small>401 jika signature salah</small></td>
                </tr>
                <tr>
                    <td><span class="badge badge-info">GET</span></td>
                    <td><code><?= e(base_url('api/health.php')) ?></code></td>
                    <td>Admin / Key</td>
                    <td>Pemeriksaan kesehatan database &amp; disk</td>
                    <td><button type="button" class="btn btn-outline btn-sm" onclick="testEndpoint('<?= e(base_url('api/health.php')) ?>')">Coba Health</button></td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h3 style="font-size:15px; font-weight:800; margin-bottom:8px;">Pratinjau Respons Langsung (<span id="apiStatus">Klik "Coba" di atas</span>)</h3>
        <pre id="apiOutput" style="background:#0F172A; color:#E2E8F0; padding:14px; border-radius:8px; max-height:320px; overflow:auto; font-size:12px;">{}</pre>
    </div>
</div>

<script>
async function testEndpoint(url) {
    const out = document.getElementById('apiOutput');
    const st = document.getElementById('apiStatus');
    st.textContent = 'Memanggil ' + url + '...';
    const res = await fetch(url);
    st.textContent = `HTTP ${res.status} ${res.statusText}`;
    out.textContent = await res.text();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
