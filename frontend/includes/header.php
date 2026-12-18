<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/config/app.php';
$user = current_user();
$flash = get_flash();
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$activeType = $_GET['type'] ?? '';
$unreadNotif = $user ? unread_notification_count((int) $user['id']) : 0;
$lang = current_lang();
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? setting('site_name', 'DriveX RentAll')) ?> — Sewa Mobil, Motor &amp; HP</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(base_url('assets/css/style.css')) ?>">
    <style>
        .skip-link{position:absolute;left:-9999px;top:0;background:#111827;color:#fff;padding:8px 14px;z-index:9999;border-radius:0 0 8px 0;font-weight:700}
        .skip-link:focus{left:8px;top:8px}
        .notif-pill{position:relative;display:inline-flex;align-items:center;gap:4px;padding:6px 10px;border-radius:999px;background:#F1F5F9;font-size:12px;font-weight:700;color:#0F172A}
        .notif-badge{background:#DC2626;color:#fff;border-radius:999px;padding:1px 6px;font-size:10px;font-weight:800}
        .lang-switch{display:inline-flex;gap:4px;align-items:center;font-size:11px;font-weight:800;margin-left:8px}
        .lang-switch a{padding:2px 6px;border-radius:4px;color:inherit;opacity:.75;border:1px solid rgba(255,255,255,.25)}
        .lang-switch a.active{opacity:1;background:rgba(255,255,255,.2)}
    </style>
</head>
<body>
<a href="#main-content" class="skip-link">Lewati navigasi ke konten utama</a>

<!-- Top Info Bar -->
<div class="topbar">
    <div class="container topbar-inner">
        <div class="topbar-left">
            <span class="topbar-item">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                <?= e(setting('address', 'Gedong Tataan, Kabupaten Pesawaran, Lampung')) ?>
            </span>
            <span class="topbar-item">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                <?= e(setting('email', 'support@drivexrent.id')) ?>
            </span>
            <span class="topbar-item">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                <?= e(setting('phone', '(021) 555-7890')) ?>
            </span>
        </div>
        <div class="topbar-right">
            <span class="topbar-item">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/></svg>
                <?= e(setting('support_hours', '24/7 Customer Support')) ?>
            </span>
            <span class="lang-switch" aria-label="Pilih Bahasa">
                <a href="?lang=id" class="<?= $lang === 'id' ? 'active' : '' ?>">ID</a>
                <a href="?lang=en" class="<?= $lang === 'en' ? 'active' : '' ?>">EN</a>
            </span>
        </div>
    </div>
</div>

<!-- Main Navbar -->
<header class="navbar">
    <div class="container navbar-inner">
        <a href="<?= e(base_url('index.php')) ?>" class="brand">
            <img class="brand-logo" src="<?= e(base_url('assets/images/rentalin-logo.png')) ?>" alt="Rentalin Mobility Rental">
        </a>

        <button class="nav-toggle" id="navToggle" aria-label="Menu">
            <span></span><span></span><span></span>
        </button>

        <nav class="nav-links" id="navMenu" aria-label="Navigasi Utama">
            <a href="<?= e(base_url('index.php')) ?>" class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>"><?= e(t('nav_home', 'HOME')) ?></a>
            <div class="nav-dropdown">
                <a href="<?= e(base_url('catalog.php')) ?>" class="nav-link <?= $currentPage === 'catalog.php' && $activeType === '' ? 'active' : '' ?>">
                    <?= e(t('nav_catalog', 'KATALOG SEWA')) ?>
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </a>
                <div class="dropdown-menu">
                    <a href="<?= e(base_url('catalog.php?type=mobil')) ?>">🚗 Sewa Mobil</a>
                    <a href="<?= e(base_url('catalog.php?type=motor')) ?>">🏍️ Sewa Motor</a>
                    <a href="<?= e(base_url('catalog.php?type=hp')) ?>">📱 Sewa HP / Smartphone</a>
                    <a href="<?= e(base_url('catalog.php')) ?>">✨ Semua Unit</a>
                </div>
            </div>
            <a href="<?= e(base_url('catalog.php?deals=1')) ?>" class="nav-link"><?= e(t('nav_deals', 'PROMO DEALS')) ?></a>
            <a href="<?= e(base_url('assistant.php')) ?>" class="nav-link <?= $currentPage === 'assistant.php' ? 'active' : '' ?>">🤖 <?= e(t('nav_assistant', 'ASISTEN AI')) ?></a>
            <a href="<?= e(base_url('api-docs.php')) ?>" class="nav-link <?= $currentPage === 'api-docs.php' ? 'active' : '' ?>">API</a>
            <?php if ($user && is_admin()): ?>
                <a href="<?= e(base_url('admin/index.php')) ?>" class="nav-link nav-admin">ADMIN PANEL</a>
            <?php endif; ?>
        </nav>

        <div class="nav-actions">
            <?php if ($user): ?>
                <a href="<?= e(base_url('notifications.php')) ?>" class="notif-pill" title="Notifikasi">
                    🔔<?php if ($unreadNotif > 0): ?><span class="notif-badge"><?= $unreadNotif ?></span><?php endif; ?>
                </a>
                <div class="user-pill">
                    <a href="<?= e(base_url('profile.php')) ?>" style="font-weight:700; color:inherit;" title="Profil & Keamanan"><?= e(explode(' ', $user['name'])[0]) ?></a>
                    <a href="<?= e(base_url('logout.php')) ?>" class="logout-mini" title="Keluar"><?= e(t('nav_logout', 'Keluar')) ?></a>
                </div>
            <?php else: ?>
                <a href="<?= e(base_url('login.php')) ?>" class="auth-link">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <span>Masuk /<br><small>Daftar</small></span>
                </a>
            <?php endif; ?>
            <a href="<?= e(base_url('my-bookings.php')) ?>" class="btn btn-gold btn-sm"><?= e(t('nav_my_bookings', 'Booking Saya')) ?></a>
        </div>
    </div>
</header>

<div id="main-content" tabindex="-1"></div>

<?php if ($flash): ?>
    <div class="container">
        <div class="alert alert-<?= e($flash['type']) ?>" style="margin-top: 16px;">
            <?= e($flash['message']) ?>
        </div>
    </div>
<?php endif; ?>
