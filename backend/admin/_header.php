<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_admin();
$adminPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
require_once __DIR__ . '/../../frontend/includes/header.php';
?>
<div class="page-banner">
    <div class="container">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div>
                <h1>Panel Enterprise Admin DriveX RentAll</h1>
                <p>Kendali penuh armada, transaksi bertingkat, analitik view, audit hash-chain, RBAC, AI &amp; operasional.</p>
            </div>
            <span class="badge badge-warning" style="font-size:12.5px;">Login: <?= e($adminUser['name']) ?></span>
        </div>
        <div class="admin-nav">
            <a href="<?= e(base_url('admin/index.php')) ?>" class="<?= $adminPage === 'index.php' ? 'active' : '' ?>">📊 Dashboard</a>
            <?php if (has_permission('master.manage', $adminUser)): ?>
                <a href="<?= e(base_url('admin/units.php')) ?>" class="<?= $adminPage === 'units.php' ? 'active' : '' ?>">🚗 Unit &amp; Impor</a>
            <?php endif; ?>
            <?php if (has_permission('booking.view_branch', $adminUser) || has_permission('booking.view_all', $adminUser)): ?>
                <a href="<?= e(base_url('admin/bookings.php')) ?>" class="<?= $adminPage === 'bookings.php' ? 'active' : '' ?>">📋 Booking &amp; Periode</a>
            <?php endif; ?>
            <?php if (has_permission('master.manage', $adminUser)): ?>
                <a href="<?= e(base_url('admin/master.php')) ?>" class="<?= $adminPage === 'master.php' ? 'active' : '' ?>">⚙️ Master &amp; Kurs</a>
            <?php endif; ?>
            <?php if (has_permission('report.view', $adminUser)): ?>
                <a href="<?= e(base_url('admin/reports.php')) ?>" class="<?= $adminPage === 'reports.php' ? 'active' : '' ?>">📈 Laporan</a>
            <?php endif; ?>
            <?php if (has_permission('audit.view', $adminUser)): ?>
                <a href="<?= e(base_url('admin/audit.php')) ?>" class="<?= $adminPage === 'audit.php' ? 'active' : '' ?>">🛡️ Audit &amp; Log</a>
            <?php endif; ?>
            <?php if (has_permission('rbac.manage', $adminUser)): ?>
                <a href="<?= e(base_url('admin/rbac.php')) ?>" class="<?= $adminPage === 'rbac.php' ? 'active' : '' ?>">🔐 RBAC &amp; User</a>
            <?php endif; ?>
            <?php if (has_permission('ai.manage', $adminUser)): ?>
                <a href="<?= e(base_url('admin/ai_center.php')) ?>" class="<?= $adminPage === 'ai_center.php' ? 'active' : '' ?>">🤖 AI Center</a>
            <?php endif; ?>
            <?php if (has_permission('ops.manage', $adminUser)): ?>
                <a href="<?= e(base_url('admin/operations.php')) ?>" class="<?= $adminPage === 'operations.php' ? 'active' : '' ?>">🩺 Operasional</a>
                <a href="<?= e(base_url('admin/database.php')) ?>" class="<?= $adminPage === 'database.php' ? 'active' : '' ?>">🗄️ Skema DB</a>
            <?php endif; ?>
        </div>
    </div>
</div>
