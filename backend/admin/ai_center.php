<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';
$adminUser = require_permission('ai.manage');
$pdo = db();
$uid = (int) $adminUser['id'];
$evalRes = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $act = $_POST['action'] ?? '';
    if ($act === 'update_quota') {
        $targetUid = (int) ($_POST['user_id'] ?? 0);
        $limit = max(1, (int) ($_POST['daily_limit'] ?? 30));
        $pdo->prepare('INSERT INTO ai_user_quotas (user_id, daily_limit, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE daily_limit = VALUES(daily_limit), updated_by = VALUES(updated_by)')
            ->execute([$targetUid, $limit, $uid]);
        log_activity($uid, 'admin/ai_center.php', 'update_ai_quota', "Ubah kuota user #{$targetUid} -> {$limit}/hari");
        set_flash('success', "Kuota AI user #{$targetUid} diperbarui menjadi {$limit}/hari.");
    } elseif ($act === 'correct_sentiment') {
        $revId = (int) ($_POST['review_id'] ?? 0);
        $final = in_array($_POST['final_sentiment'] ?? '', ['positif', 'netral', 'negatif'], true) ? $_POST['final_sentiment'] : 'positif';
        $pdo->prepare('UPDATE reviews SET final_sentiment = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?')
            ->execute([$final, $uid, $revId]);
        set_flash('success', 'Koreksi label sentimen manusia tersimpan.');
    } elseif ($act === 'decide_ai_action') {
        $aid = (int) ($_POST['approval_id'] ?? 0);
        $dec = ($_POST['decision'] ?? 'approved') === 'rejected' ? 'rejected' : 'approved';
        $notes = trim((string) ($_POST['review_notes'] ?? 'Ditinjau admin'));
        $pdo->prepare('UPDATE ai_action_approvals SET status = ?, reviewed_by = ?, review_notes = ?, reviewed_at = NOW() WHERE id = ?')
            ->execute([$dec, $uid, $notes, $aid]);
        set_flash('success', "Keputusan tindakan AI ({$dec}) dicatat.");
    } elseif ($act === 'run_eval') {
        $evalRes = ai_run_evaluation($uid);
    }

    if ($evalRes === null) {
        header('Location: ' . base_url('admin/ai_center.php'));
        exit;
    }
}

$pageTitle = 'AI Governance & Evaluation Center';
require_once __DIR__ . '/_header.php';

$quotas = $pdo->query('SELECT u.id, u.name, u.email, COALESCE(q.daily_limit, 30) AS daily_limit, (SELECT COUNT(*) FROM ai_call_logs l WHERE l.user_id = u.id AND DATE(l.created_at) = CURDATE()) AS used_today FROM users u LEFT JOIN ai_user_quotas q ON q.user_id = u.id ORDER BY u.id ASC')->fetchAll();
$aiLogs = $pdo->query('SELECT l.*, u.name AS user_name FROM ai_call_logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 20')->fetchAll();
$reviews = $pdo->query('SELECT rv.*, u.name AS user_name, r.name AS item_name FROM reviews rv JOIN users u ON u.id = rv.user_id JOIN rental_items r ON r.id = rv.item_id ORDER BY rv.id DESC')->fetchAll();
$approvals = $pdo->query('SELECT a.*, u.name AS user_name FROM ai_action_approvals a JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 15')->fetchAll();
$evalRuns = $pdo->query('SELECT * FROM ai_eval_runs ORDER BY id DESC LIMIT 8')->fetchAll();

$reviewedCount = count(array_filter($reviews, fn($x) => !empty($x['final_sentiment'])));
$acceptedCount = count(array_filter($reviews, fn($x) => !empty($x['final_sentiment']) && $x['final_sentiment'] === $x['ai_sentiment']));
$acceptPct = $reviewedCount > 0 ? round(($acceptedCount / $reviewedCount) * 100, 1) : 100.0;
?>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <?php if ($evalRes !== null): ?>
        <div class="alert alert-success">
            🤖 <strong>Evaluasi Mutu AI Selesai:</strong> <?= $evalRes['passed'] ?> / <?= $evalRes['total'] ?> uji lulus (Skor: <strong><?= $evalRes['score'] ?>%</strong>).
        </div>
    <?php endif; ?>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <h3 style="font-size:16px; font-weight:800;">Evaluasi Mutu AI (20 Kumpulan Uji - Feature 127)</h3>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="run_eval"><button class="btn btn-gold btn-sm">▶ Jalankan Uji AI</button></form>
            </div>
            <table class="data-table">
                <thead><tr><th>Versi Model</th><th>Lulus / Total</th><th>Skor</th><th>Waktu</th></tr></thead>
                <tbody>
                    <?php foreach ($evalRuns as $er): ?>
                        <tr><td><code><?= e($er['model_version']) ?></code></td><td><?= (int) $er['passed_cases'] ?> / <?= (int) $er['total_cases'] ?></td><td><strong><?= e((string) $er['score_percent']) ?>%</strong></td><td><?= e($er['created_at']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="panel data-table-wrap">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Kuota Harian AI per Pengguna (Feature 124)</h3>
            <table class="data-table">
                <thead><tr><th>Pengguna</th><th>Dipakai Hari Ini</th><th>Batas Harian</th></tr></thead>
                <tbody>
                    <?php foreach ($quotas as $qt): ?>
                        <tr>
                            <td><?= e($qt['name']) ?></td>
                            <td><?= (int) $qt['used_today'] ?></td>
                            <td>
                                <form method="post" style="display:flex; gap:4px;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_quota"><input type="hidden" name="user_id" value="<?= (int) $qt['id'] ?>">
                                    <input type="number" name="daily_limit" value="<?= (int) $qt['daily_limit'] ?>" min="1" class="form-control" style="width:70px; font-size:12px;">
                                    <button class="btn btn-outline btn-sm">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel data-table-wrap">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:6px;">Pelabelan Otomatis Ulasan &amp; Koreksi Manusia (Feature 122)</h3>
        <p style="font-size:12.5px; color:var(--text-muted); margin-bottom:10px;">Tingkat penerimaan usulan AI oleh petugas: <strong><?= $acceptPct ?>%</strong> (<?= $acceptedCount ?>/<?= $reviewedCount ?> dikoreksi).</p>
        <table class="data-table">
            <thead><tr><th>Unit &amp; Pelanggan</th><th>Ulasan</th><th>Usulan AI</th><th>Label Akhir (Koreksi Manusia)</th></tr></thead>
            <tbody>
                <?php foreach ($reviews as $rv): ?>
                    <tr>
                        <td><strong><?= e($rv['item_name']) ?></strong><br><small><?= e($rv['user_name']) ?></small></td>
                        <td><small><?= e($rv['comment']) ?></small></td>
                        <td><span class="badge badge-info"><?= e(strtoupper($rv['ai_sentiment'] ?? 'belum')) ?></span> <small><?= e($rv['ai_topic'] ?? '') ?></small></td>
                        <td>
                            <form method="post" style="display:flex; gap:4px;">
                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="correct_sentiment"><input type="hidden" name="review_id" value="<?= (int) $rv['id'] ?>">
                                <select name="final_sentiment" class="form-control" style="font-size:12px; width:110px;">
                                    <?php foreach (['positif', 'netral', 'negatif'] as $s): ?>
                                        <option value="<?= $s ?>" <?= ($rv['final_sentiment'] ?? $rv['ai_sentiment']) === $s ? 'selected' : '' ?>><?= strtoupper($s) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-dark btn-sm">Simpan</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel data-table-wrap">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Persetujuan Manusia untuk Keluaran AI Berisiko (Feature 126)</h3>
        <table class="data-table">
            <thead><tr><th>Pengguna</th><th>Aksi</th><th>Perintah</th><th>Status</th><th>Keputusan</th></tr></thead>
            <tbody>
                <?php foreach ($approvals as $ap): ?>
                    <tr>
                        <td><?= e($ap['user_name']) ?></td>
                        <td><code><?= e($ap['action_name']) ?></code></td>
                        <td><small><?= e($ap['payload_json']) ?></small></td>
                        <td><span class="badge <?= status_badge_class($ap['status']) ?>"><?= e(strtoupper($ap['status'])) ?></span></td>
                        <td>
                            <?php if ($ap['status'] === 'pending'): ?>
                                <form method="post" style="display:flex; gap:4px;">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="decide_ai_action"><input type="hidden" name="approval_id" value="<?= (int) $ap['id'] ?>">
                                    <button name="decision" value="approved" class="btn btn-gold btn-sm">Setujui</button>
                                    <button name="decision" value="rejected" class="btn btn-danger btn-sm">Tolak</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel data-table-wrap">
        <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Log Pemanggilan AI &amp; Perkiraan Biaya (Feature 118)</h3>
        <table class="data-table">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Fitur</th><th>Prompt (Tersamarkan)</th><th>Token (In/Out)</th><th>Biaya (Rp)</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($aiLogs as $al): ?>
                    <tr>
                        <td><?= e($al['created_at']) ?></td>
                        <td><?= e($al['user_name'] ?? 'Guest') ?></td>
                        <td><code><?= e($al['feature_code']) ?></code></td>
                        <td><small><?= e(substr($al['prompt_masked'], 0, 70)) ?></small></td>
                        <td><?= (int) $al['tokens_in'] ?> / <?= (int) $al['tokens_out'] ?></td>
                        <td>Rp <?= number_format((float) $al['estimated_cost_idr'], 2, ',', '.') ?></td>
                        <td><span class="badge <?= $al['status'] === 'success' ? 'badge-success' : 'badge-danger' ?>"><?= e($al['status']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
