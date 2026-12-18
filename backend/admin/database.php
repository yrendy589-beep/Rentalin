<?php
declare(strict_types=1);
$pageTitle = 'Struktur Skema Database';
require_once __DIR__ . '/_header.php';

$pdo = db();
$tables = $pdo->query("SELECT TABLE_NAME, ENGINE, TABLE_ROWS, TABLE_TYPE FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY TABLE_TYPE, TABLE_NAME")->fetchAll();
$routines = $pdo->query("SELECT ROUTINE_NAME, ROUTINE_TYPE, DTD_IDENTIFIER FROM information_schema.routines WHERE routine_schema = DATABASE() ORDER BY ROUTINE_TYPE, ROUTINE_NAME")->fetchAll();
$triggers = $pdo->query("SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_TIMING FROM information_schema.triggers WHERE trigger_schema = DATABASE() ORDER BY EVENT_OBJECT_TABLE")->fetchAll();
$partitions = $pdo->query("SELECT PARTITION_NAME, PARTITION_METHOD, TABLE_ROWS FROM information_schema.partitions WHERE table_schema = DATABASE() AND table_name = 'telemetry_logs'")->fetchAll();
?>

<div class="container" style="padding: 28px 0 60px; display:grid; gap:22px;">
    <div class="panel">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
            <div>
                <h2 style="font-size: 20px; font-weight: 800;">Skema Database Enterprise (<?= count($tables) ?> Tabel &amp; View)</h2>
                <p style="color: var(--text-muted);">Terdiri dari tabel inti, tabel audit immutable, RBAC hierarkis, AI, API, outbox, dan tabel terpartisi.</p>
            </div>
            <span class="badge badge-success" style="font-size:13px;">Total: <?= count($tables) ?> Objek</span>
        </div>

        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>#</th><th>Nama Objek</th><th>Tipe</th><th>Engine</th><th>Perkiraan Baris</th></tr></thead>
                <tbody>
                    <?php foreach ($tables as $idx => $tb): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><code><?= e($tb['TABLE_NAME']) ?></code></td>
                            <td><span class="badge <?= $tb['TABLE_TYPE'] === 'VIEW' ? 'badge-info' : 'badge-neutral' ?>"><?= e($tb['TABLE_TYPE']) ?></span></td>
                            <td><?= e($tb['ENGINE'] ?? 'VIEW') ?></td>
                            <td><strong><?= (int) $tb['TABLE_ROWS'] ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:22px;">
        <div class="panel data-table-wrap">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:12px;">Stored Procedures &amp; Functions (<?= count($routines) ?>)</h3>
            <table class="data-table">
                <thead><tr><th>Nama</th><th>Tipe</th><th>Return</th></tr></thead>
                <tbody>
                    <?php foreach ($routines as $rt): ?>
                        <tr>
                            <td><code><?= e($rt['ROUTINE_NAME']) ?></code></td>
                            <td><span class="badge badge-info"><?= e($rt['ROUTINE_TYPE']) ?></span></td>
                            <td><?= e($rt['DTD_IDENTIFIER'] ?? 'OUT/Result') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="panel data-table-wrap">
            <h3 style="font-size:16px; font-weight:800; margin-bottom:12px;">Database Triggers (<?= count($triggers) ?>) &amp; Partisi</h3>
            <table class="data-table" style="margin-bottom:16px;">
                <thead><tr><th>Trigger</th><th>Tabel</th><th>Waktu</th></tr></thead>
                <tbody>
                    <?php foreach ($triggers as $tg): ?>
                        <tr>
                            <td><code><?= e($tg['TRIGGER_NAME']) ?></code></td>
                            <td><?= e($tg['EVENT_OBJECT_TABLE']) ?></td>
                            <td><?= e($tg['ACTION_TIMING'] . ' ' . $tg['EVENT_MANIPULATION']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <h4 style="font-size:14px; font-weight:800; margin-bottom:8px;">Partisi Tabel <code>telemetry_logs</code></h4>
            <table class="data-table">
                <thead><tr><th>Partisi</th><th>Metode</th><th>Baris</th></tr></thead>
                <tbody>
                    <?php foreach ($partitions as $pt): ?>
                        <tr><td><code><?= e($pt['PARTITION_NAME'] ?? '-') ?></code></td><td><?= e($pt['PARTITION_METHOD'] ?? '-') ?></td><td><?= (int) $pt['TABLE_ROWS'] ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../frontend/includes/footer.php'; ?>
