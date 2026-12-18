<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';
$user = current_user();
$pdo = db();

$qaResult = null;
$sqlResult = null;
$semResult = null;
$sumResult = null;
$question = trim((string) ($_POST['question'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf()) {
    $act = $_POST['action'] ?? '';
    if ($act === 'ask_assistant' && $question !== '') {
        $qaResult = ai_assistant_ask($question, $user);
    } elseif ($act === 'text_to_sql' && $question !== '') {
        $sqlResult = ai_text_to_sql($question, $user);
        ai_log_call($user ? (int) $user['id'] : null, 'text_to_sql', $question, json_encode($sqlResult['rows'] ?? []), $sqlResult['allowed'] ? 'success' : 'blocked_policy', 12);
    } elseif ($act === 'semantic_search' && $question !== '') {
        $semResult = ai_semantic_search($question, 6);
        ai_log_call($user ? (int) $user['id'] : null, 'semantic_search', $question, count($semResult) . ' hasil ditemukan', 'success', 8);
    } elseif ($act === 'summarize_booking' && $user) {
        $bid = (int) ($_POST['booking_id'] ?? 0);
        // Verify ownership before summarizing (Feature 119)
        $chk = $pdo->prepare('SELECT user_id FROM bookings WHERE id = ?');
        $chk->execute([$bid]);
        $owner = (int) $chk->fetchColumn();
        if ($owner === (int) $user['id'] || is_admin()) {
            $sumResult = ai_summarize_booking($bid);
        } else {
            set_flash('error', 'Anda tidak berhak meringkas booking pengguna lain.');
        }
    } elseif ($act === 'flag_summary' && $user) {
        $bid = (int) ($_POST['booking_id'] ?? 0);
        $pdo->prepare("UPDATE ai_document_summaries SET flagged_inaccurate = 1 WHERE doc_type = 'booking' AND doc_id = ?")->execute([$bid]);
        set_flash('info', 'Ringkasan ditandai kurang tepat untuk peninjauan tim.');
    }
}

$myBookings = [];
if ($user) {
    $bStmt = $pdo->prepare('SELECT id, booking_code FROM bookings WHERE user_id = ? ORDER BY id DESC LIMIT 10');
    $bStmt->execute([(int) $user['id']]);
    $myBookings = $bStmt->fetchAll();
}

$quotaInfo = $user ? ai_check_quota((int) $user['id']) : ['used' => 0, 'limit' => 30];
$pageTitle = 'Asisten AI & Pencarian Semantik';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-banner">
    <div class="container">
        <h1>Asisten AI DriveX RentAll</h1>
        <p>Tanya jawab kontekstual aman, Text-to-SQL tervalidasi view, pencarian semantik kosinus, &amp; ringkasan otomatis. Kuota hari ini: <strong><?= $quotaInfo['used'] ?>/<?= $quotaInfo['limit'] ?></strong>.</p>
    </div>
</div>

<div class="container" style="padding:28px 0 60px; display:grid; gap:22px;">
    <div style="display:grid; grid-template-columns:1.3fr 1fr; gap:22px;">
        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Tanya Asisten AI (PII Masking + Tool Whitelist + Human-in-the-Loop)</h3>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="ask_assistant">
                <div class="filter-group">
                    <label for="question">Pertanyaan Anda</label>
                    <input type="text" name="question" id="question" class="form-control" value="<?= e($question) ?>" placeholder="Contoh: Mobil keluarga irit? / Status booking saya? / Promo akhir pekan?" required>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <button type="submit" class="btn btn-gold btn-sm">🤖 Tanya Asisten</button>
                    <button type="submit" name="action" value="text_to_sql" class="btn btn-dark btn-sm">🗄️ Uji Text-to-SQL Aman</button>
                    <button type="submit" name="action" value="semantic_search" class="btn btn-outline btn-sm">🔍 Pencarian Makna (Vektor)</button>
                </div>
            </form>

            <?php if ($qaResult !== null): ?>
                <div style="margin-top:16px; padding:14px; background:#F8FAFC; border:1px solid var(--border); border-radius:8px;">
                    <div style="white-space:pre-line; font-size:13.5px;"><?= e($qaResult['answer']) ?></div>
                    <div style="margin-top:10px; font-size:11.5px; color:var(--text-muted);">
                        Prompt tercatat (tersamarkan): <code><?= e($qaResult['masked_prompt'] ?? '') ?></code> ·
                        Alat dipanggil: <code><?= e(implode(', ', $qaResult['tools_called']) ?: 'none') ?></code> ·
                        Sumber: <code><?= e(implode(', ', $qaResult['sources']) ?: '-') ?></code>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($sqlResult !== null): ?>
                <div style="margin-top:16px; padding:14px; background:#F8FAFC; border:1px solid var(--border); border-radius:8px;">
                    <?php if (!$sqlResult['allowed']): ?>
                        <div class="alert alert-error"><?= e($sqlResult['error']) ?></div>
                    <?php else: ?>
                        <div style="font-size:12px; margin-bottom:8px;"><strong>SQL Read-Only Tervalidasi:</strong> <code><?= e($sqlResult['sql']) ?></code></div>
                        <pre style="font-size:11.5px; overflow:auto; max-height:220px;"><?= e(json_encode($sqlResult['rows'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($semResult !== null): ?>
                <div style="margin-top:16px;">
                    <strong style="font-size:13px;">Hasil Kemiripan Kosinus (<code>item_embeddings</code>):</strong>
                    <?php foreach ($semResult as $sr): ?>
                        <div style="padding:8px 0; border-bottom:1px solid var(--border); font-size:13px;">
                            <a href="<?= e(base_url('detail.php?slug=' . urlencode($sr['slug']))) ?>" style="font-weight:700;"><?= e($sr['name']) ?></a>
                            — Skor Kosinus: <span class="badge badge-info"><?= number_format((float) $sr['similarity_score'], 3) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:10px;">Ringkasan Otomatis Dokumen Booking (Feature 121)</h3>
            <?php if (!$user): ?>
                <p style="font-size:13px; color:var(--text-muted);">Silakan <a href="<?= e(base_url('login.php')) ?>" style="font-weight:700;">masuk</a> untuk meringkas booking Anda.</p>
            <?php elseif (empty($myBookings)): ?>
                <p style="font-size:13px; color:var(--text-muted);">Anda belum memiliki dokumen booking untuk diringkas.</p>
            <?php else: ?>
                <form method="post" style="display:flex; gap:8px; margin-bottom:14px;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="summarize_booking">
                    <select name="booking_id" class="form-control">
                        <?php foreach ($myBookings as $mb): ?><option value="<?= (int) $mb['id'] ?>"><?= e($mb['booking_code']) ?></option><?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-gold btn-sm">Ringkas</button>
                </form>
                <?php if ($sumResult): ?>
                    <div style="padding:12px; background:#FEF9C3; border-radius:8px; font-size:13px;">
                        <p><?= e($sumResult['summary_text']) ?></p>
                        <small style="color:var(--text-muted);">Model: <?= e($sumResult['model_version']) ?> · <?= !empty($sumResult['from_cache']) ? 'Dari Cache Hash' : 'Baru Dibuat' ?></small>
                        <form method="post" style="margin-top:8px;">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="flag_summary">
                            <input type="hidden" name="booking_id" value="<?= (int) $sumResult['doc_id'] ?>">
                            <button class="btn btn-outline btn-sm">Tandai Kurang Tepat</button>
                        </form>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
