<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';
$user = require_login('notifications.php');
$pdo = db();
$uid = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_read') {
        $nid = (int) ($_POST['notif_id'] ?? 0);
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([$nid, $uid]);
    } elseif ($action === 'mark_all') {
        $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$uid]);
    }
    header('Location: ' . base_url('notifications.php'));
    exit;
}

$notifs = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 50');
$notifs->execute([$uid]);
$notifs = $notifs->fetchAll();

$pageTitle = 'Pusat Notifikasi';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-banner">
    <div class="container" style="display:flex; justify-content:space-between; align-items:center;">
        <div>
            <h1>Pusat Notifikasi</h1>
            <p>Pemberitahuan keamanan, status booking, penyebutan dokumen, dan sistem.</p>
        </div>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="mark_all">
            <button type="submit" class="btn btn-gold btn-sm">Tandai Semua Dibaca</button>
        </form>
    </div>
</div>

<div class="container" style="padding:28px 0 60px;">
    <div class="panel">
        <?php if (empty($notifs)): ?>
            <p style="color:var(--text-muted); text-align:center; padding:24px;">Belum ada notifikasi.</p>
        <?php else: ?>
            <?php foreach ($notifs as $n): ?>
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; padding:12px; border-bottom:1px solid var(--border); background:<?= (int) $n['is_read'] ? '#fff' : '#FEF9C3' ?>;">
                    <div>
                        <span class="badge badge-info"><?= e(strtoupper($n['notif_type'])) ?></span>
                        <strong style="margin-left:6px;"><?= e($n['title']) ?></strong>
                        <p style="font-size:13px; color:#334155; margin:4px 0;"><?= e($n['message']) ?></p>
                        <small style="color:var(--text-muted);"><?= e($n['created_at']) ?></small>
                    </div>
                    <?php if (!(int) $n['is_read']): ?>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="notif_id" value="<?= (int) $n['id'] ?>">
                            <button type="submit" class="btn btn-outline btn-sm">Tandai Dibaca</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
