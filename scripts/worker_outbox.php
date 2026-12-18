<?php
declare(strict_types=1);
/**
 * Background Worker for Scheduled Reports, External API Import, Email Outbox & Webhooks
 * Covers Features: 104, 132, 133, 135, 136
 */
require_once dirname(__DIR__) . '/backend/config/app.php';

$reportsQueued = process_scheduled_reports();
$fxSync = import_currency_rates_from_api();
$emails = process_email_outbox(50);
$webhooks = process_pending_webhooks(20);
echo "Worker complete: reports_queued={$reportsQueued}, fx_imported={$fxSync['imported']} ({$fxSync['source']}), emails_sent={$emails}, webhooks=" . json_encode($webhooks) . "\n";
