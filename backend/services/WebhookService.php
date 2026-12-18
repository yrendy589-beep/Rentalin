<?php
declare(strict_types=1);

/**
 * Outgoing HMAC Webhook Dispatcher & Email Outbox Worker (Features 132, 133)
 */
function dispatch_webhook_event(string $eventName, array $payload): int
{
    $pdo = db();
    $subs = $pdo->query("SELECT * FROM webhook_subscriptions WHERE is_active = 1")->fetchAll();
    $queued = 0;
    $json = json_encode([
        'event' => $eventName,
        'timestamp' => gmdate('c'),
        'data' => $payload,
    ]);

    foreach ($subs as $sub) {
        $types = array_map('trim', explode(',', (string) $sub['event_types']));
        if (!in_array($eventName, $types, true) && !in_array('*', $types, true)) {
            continue;
        }
        $sig = hash_hmac('sha256', $json, (string) $sub['secret_key']);
        $pdo->prepare('
            INSERT INTO webhook_deliveries (subscription_id, event_name, payload_json, signature, attempt_count, status)
            VALUES (?, ?, ?, ?, 0, "pending")
        ')->execute([(int) $sub['id'], $eventName, $json, $sig]);
        $queued++;
    }
    return $queued;
}

function process_pending_webhooks(int $limit = 10): array
{
    $pdo = db();
    $stmt = $pdo->prepare('
        SELECT wd.*, ws.target_url
        FROM webhook_deliveries wd
        JOIN webhook_subscriptions ws ON ws.id = wd.subscription_id
        WHERE wd.status IN ("pending", "retrying")
          AND (wd.next_retry_at IS NULL OR wd.next_retry_at <= NOW())
        ORDER BY wd.id ASC
        LIMIT ?
    ');
    $stmt->execute([$limit]);
    $rows = $stmt->fetchAll();

    $results = ['delivered' => 0, 'retrying' => 0, 'failed' => 0];
    foreach ($rows as $row) {
        $attempt = (int) $row['attempt_count'] + 1;
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nX-DriveX-Signature: sha256={$row['signature']}\r\nX-DriveX-Event: {$row['event_name']}\r\n",
                'content' => $row['payload_json'],
                'timeout' => 3,
                'ignore_errors' => true,
            ],
        ]);
        $resp = @file_get_contents($row['target_url'], false, $ctx);
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }

        if ($code >= 200 && $code < 300) {
            $pdo->prepare('UPDATE webhook_deliveries SET status = "delivered", http_status = ?, attempt_count = ? WHERE id = ?')
                ->execute([$code, $attempt, $row['id']]);
            $results['delivered']++;
        } elseif ($attempt >= (int) $row['max_attempts']) {
            $pdo->prepare('UPDATE webhook_deliveries SET status = "failed", http_status = ?, attempt_count = ?, last_error = ? WHERE id = ?')
                ->execute([$code, $attempt, $resp === false ? 'Connection failed' : "HTTP {$code}", $row['id']]);
            $results['failed']++;
        } else {
            // Exponential backoff: 1m, 5m, 15m
            $delayMin = (int) pow(3, $attempt);
            $pdo->prepare('UPDATE webhook_deliveries SET status = "retrying", http_status = ?, attempt_count = ?, next_retry_at = DATE_ADD(NOW(), INTERVAL ? MINUTE), last_error = ? WHERE id = ?')
                ->execute([$code, $attempt, $delayMin, "Retry scheduled (+{$delayMin}m)", $row['id']]);
            $results['retrying']++;
        }
    }
    return $results;
}

function process_email_outbox(int $limit = 20): int
{
    $pdo = db();
    $rows = $pdo->query("SELECT * FROM email_outbox WHERE status = 'pending' ORDER BY id ASC LIMIT " . max(1, $limit))->fetchAll();
    $sent = 0;
    foreach ($rows as $row) {
        // Record to local mail log sink in dev/xampp + mark sent idempotently
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0775, true);
        }
        $entry = "[" . date('Y-m-d H:i:s') . "] TO: {$row['recipient_email']} | SUBJECT: {$row['subject']}\n{$row['body_text']}\n---\n";
        file_put_contents($logDir . '/mail_outbox.log', $entry, FILE_APPEND);

        $upd = $pdo->prepare("UPDATE email_outbox SET status = 'sent', attempts = attempts + 1, sent_at = NOW() WHERE id = ? AND status = 'pending'");
        $upd->execute([$row['id']]);
        if ($upd->rowCount() > 0) {
            $sent++;
        }
    }
    return $sent;
}

/**
 * Queue Due Scheduled Reports into email_outbox (Feature 104)
 */
function process_scheduled_reports(): int
{
    $pdo = db();
    $rows = $pdo->query("
        SELECT * FROM scheduled_reports
        WHERE is_active = 1
          AND (
              last_sent_at IS NULL
              OR (frequency = 'daily' AND last_sent_at < DATE_SUB(NOW(), INTERVAL 1 DAY))
              OR (frequency = 'weekly' AND last_sent_at < DATE_SUB(NOW(), INTERVAL 7 DAY))
              OR (frequency = 'monthly' AND last_sent_at < DATE_SUB(NOW(), INTERVAL 30 DAY))
          )
    ")->fetchAll();

    if (empty($rows)) {
        return 0;
    }

    $kpi = $pdo->query('SELECT * FROM v_dashboard_kpi LIMIT 1')->fetch() ?: [];
    $queued = 0;
    $insOut = $pdo->prepare('INSERT INTO email_outbox (recipient_email, subject, body_text) VALUES (?, ?, ?)');
    $updRep = $pdo->prepare('UPDATE scheduled_reports SET last_sent_at = NOW() WHERE id = ?');

    foreach ($rows as $rep) {
        $body = sprintf(
            "Laporan Terjadwal (%s)\nTanggal: %s\nTotal Pendapatan Terbayar: Rp %s\nBooking Aktif: %d\nBooking Terlambat: %d\nTotal Unit: %d",
            strtoupper($rep['frequency']),
            date('Y-m-d H:i'),
            number_format((float) ($kpi['total_paid_revenue'] ?? 0), 0, ',', '.'),
            (int) ($kpi['active_bookings'] ?? 0),
            (int) ($kpi['overdue_bookings'] ?? 0),
            (int) ($kpi['total_units'] ?? 0)
        );
        $insOut->execute([$rep['recipient_email'], 'Laporan Pendapatan Terjadwal DriveX (' . strtoupper($rep['frequency']) . ')', $body]);
        $updRep->execute([$rep['id']]);
        $queued++;
    }
    return $queued;
}
