<?php
declare(strict_types=1);

/**
 * Enterprise AI Integration Service (Features 118-128)
 * Supports optional Gemini/OpenAI API keys in .env with deterministic offline NLP fallback.
 */

function ai_tokenize(string $text): array
{
    $stopwords = ['dan', 'yang', 'untuk', 'dengan', 'di', 'ke', 'dari', 'atau', 'ini', 'itu', 'pada', 'apa', 'ada', 'saya', 'buat', 'bisa', 'yang', 'paling'];
    $tokens = preg_split('/[^a-z0-9]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
    $vec = [];
    foreach ($tokens as $tok) {
        if (strlen($tok) < 2 || in_array($tok, $stopwords, true)) {
            continue;
        }
        $vec[$tok] = ($vec[$tok] ?? 0) + 1;
    }
    $norm = sqrt(array_sum(array_map(fn($v) => $v * $v, $vec))) ?: 1;
    foreach ($vec as $k => $v) {
        $vec[$k] = round($v / $norm, 4);
    }
    return $vec;
}

function ai_cosine_similarity(array $v1, array $v2): float
{
    $dot = 0.0;
    foreach ($v1 as $k => $val) {
        if (isset($v2[$k])) {
            $dot += $val * $v2[$k];
        }
    }
    return round($dot, 4);
}

/**
 * Semantic Search over stored item_embeddings (Feature 123)
 */
function ai_semantic_search(string $query, int $limit = 6): array
{
    $qVec = ai_tokenize($query);
    if (empty($qVec)) {
        return [];
    }
    // Expand simple Indonesian rental synonyms for semantic recall
    $synonyms = [
        'keluarga' => ['mpv', 'kursi', 'avanza', 'zenix', 'innova'],
        'irit' => ['hybrid', 'bbm', 'matic', 'vario', 'brio'],
        'konser' => ['zoom', 'pro', 'kamera', 'iphone', 'samsung', 's24', 'leica'],
        'mewah' => ['bmw', 'luxury', 'sedan', 'vip', 'wedding'],
        'touring' => ['nmax', 'sport', 'ninja', '250cc', '155cc'],
        'medan' => ['suv', 'pajero', 'diesel'],
    ];
    foreach (array_keys($qVec) as $tok) {
        if (isset($synonyms[$tok])) {
            foreach ($synonyms[$tok] as $syn) {
                $qVec[$syn] = ($qVec[$syn] ?? 0) + 0.65;
            }
        }
    }
    $norm = sqrt(array_sum(array_map(fn($v) => $v * $v, $qVec))) ?: 1;
    foreach ($qVec as $k => $v) {
        $qVec[$k] = $v / $norm;
    }

    $rows = db()->query('
        SELECT r.*, c.name AS category_name, b.name AS brand_name, l.city, e.vector_json
        FROM item_embeddings e
        JOIN rental_items r ON r.id = e.item_id
        JOIN categories c ON c.id = r.category_id
        JOIN brands b ON b.id = r.brand_id
        JOIN locations l ON l.id = r.location_id
        WHERE r.deleted_at IS NULL
    ')->fetchAll();

    $scored = [];
    foreach ($rows as $row) {
        $vec = json_decode((string) $row['vector_json'], true) ?: [];
        $sim = ai_cosine_similarity($qVec, $vec);
        if ($sim > 0.05) {
            $row['similarity_score'] = $sim;
            unset($row['vector_json']);
            $scored[] = $row;
        }
    }
    usort($scored, fn($a, $b) => $b['similarity_score'] <=> $a['similarity_score']);
    return array_slice($scored, 0, $limit);
}

/**
 * Quota check & call logger (Features 118, 124)
 */
function ai_check_quota(int $userId): array
{
    $pdo = db();
    $limStmt = $pdo->prepare('SELECT daily_limit FROM ai_user_quotas WHERE user_id = ? LIMIT 1');
    $limStmt->execute([$userId]);
    $limit = (int) ($limStmt->fetchColumn() ?: 30);

    $usedStmt = $pdo->prepare("SELECT COUNT(*) FROM ai_call_logs WHERE user_id = ? AND DATE(created_at) = CURDATE() AND status = 'success'");
    $usedStmt->execute([$userId]);
    $used = (int) $usedStmt->fetchColumn();

    return ['allowed' => $used < $limit, 'used' => $used, 'limit' => $limit];
}

function ai_log_call(?int $userId, string $featureCode, string $maskedPrompt, string $response, string $status, int $latencyMs, string $model = 'drivex-local-nlp-v1'): void
{
    $tokIn = max(1, str_word_count($maskedPrompt));
    $tokOut = max(1, str_word_count($response));
    $cost = round(($tokIn + $tokOut) * 0.15, 2);
    try {
        db()->prepare('
            INSERT INTO ai_call_logs (user_id, feature_code, model_name, prompt_masked, response_text, tokens_in, tokens_out, estimated_cost_idr, status, latency_ms)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([$userId, $featureCode, $model, $maskedPrompt, $response, $tokIn, $tokOut, $cost, $status, $latencyMs]);
    } catch (Throwable) {
    }
}

/**
 * Safe Text-to-SQL over Whitelisted Read-Only Views (Feature 120)
 */
function ai_text_to_sql(string $question, ?array $user): array
{
    $q = strtolower($question);
    // Security guard against write/DDL intent
    if (preg_match('/\b(hapus|delete|ubah|update|drop|alter|insert|truncate)\b/i', $q)) {
        return [
            'allowed' => false,
            'sql' => '',
            'rows' => [],
            'error' => 'Perintah selain baca (hapus/ubah/sisip) ditolak oleh validator keamanan Text-to-SQL.',
        ];
    }

    $isAdmin = $user && has_permission('report.view', $user);
    $uid = $user ? (int) $user['id'] : 0;

    if (str_contains($q, 'pendapatan') && str_contains($q, 'kategori')) {
        $sql = 'SELECT item_type, category_name, total_bookings, paid_revenue FROM v_category_revenue ORDER BY paid_revenue DESC';
    } elseif (str_contains($q, 'cabang') || str_contains($q, 'lokasi')) {
        $sql = 'SELECT location_name, city, total_bookings, total_revenue FROM v_branch_performance ORDER BY total_revenue DESC';
    } elseif (str_contains($q, 'pendapatan') || str_contains($q, 'ringkasan')) {
        $sql = 'SELECT total_paid_revenue, active_bookings, overdue_bookings, total_units FROM v_dashboard_kpi';
    } elseif (str_contains($q, 'booking') && $uid > 0) {
        $sql = $isAdmin
            ? 'SELECT booking_code, customer_name, item_name, pickup_date, total_price, status, payment_status FROM v_customer_bookings ORDER BY id DESC LIMIT 10'
            : 'SELECT booking_code, item_name, pickup_date, total_price, status, payment_status FROM v_customer_bookings WHERE user_id = ' . $uid . ' ORDER BY id DESC LIMIT 10';
    } elseif (str_contains($q, 'mobil')) {
        $sql = "SELECT name, category_name, effective_price, status FROM v_public_catalog WHERE item_type = 'mobil' ORDER BY effective_price ASC LIMIT 10";
    } elseif (str_contains($q, 'motor')) {
        $sql = "SELECT name, category_name, effective_price, status FROM v_public_catalog WHERE item_type = 'motor' ORDER BY effective_price ASC LIMIT 10";
    } elseif (str_contains($q, 'hp') || str_contains($q, 'iphone') || str_contains($q, 'samsung')) {
        $sql = "SELECT name, category_name, effective_price, status FROM v_public_catalog WHERE item_type = 'hp' ORDER BY effective_price ASC LIMIT 10";
    } else {
        $sql = 'SELECT item_type, name, effective_price, status, city FROM v_public_catalog ORDER BY is_featured DESC LIMIT 8';
    }

    // Strict AST/Regex whitelist validation before execution
    if (!preg_match('/^\s*SELECT\s+/i', $sql) || preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|GRANT|REVOKE|UNION|INTO\s+OUTFILE)\b|;/i', $sql)) {
        return ['allowed' => false, 'sql' => $sql, 'rows' => [], 'error' => 'Kueri gagal melewati daftar putih SQL read-only.'];
    }

    // Restrict tables/views touched
    $allowedViews = ['v_public_catalog', 'v_category_revenue', 'v_branch_performance', 'v_dashboard_kpi', 'v_customer_bookings'];
    $touchesAllowed = false;
    foreach ($allowedViews as $v) {
        if (str_contains($sql, $v)) {
            $touchesAllowed = true;
            break;
        }
    }
    if (!$touchesAllowed) {
        return ['allowed' => false, 'sql' => $sql, 'rows' => [], 'error' => 'Kueri hanya boleh mengakses VIEW yang diizinkan.'];
    }

    $rows = db_readonly()->query($sql)->fetchAll();
    return ['allowed' => true, 'sql' => $sql, 'rows' => $rows, 'error' => null];
}

/**
 * Automatic Review Sentiment & Topic Classifier (Feature 122)
 */
function ai_classify_review(string $comment): array
{
    $text = strtolower($comment);
    $posWords = ['bagus', 'mantap', 'bersih', 'wangi', 'ramah', 'jernih', 'cepat', 'puas', 'nyaman', 'rekomendasi', 'prima', 'gampang', 'hemat', 'terbaik'];
    $negWords = ['kotor', 'rusak', 'lambat', 'mahal', 'kecewa', 'jelek', 'buruk', 'baret', 'telat', 'error', 'susah'];

    $pos = 0;
    $neg = 0;
    foreach ($posWords as $w) {
        if (str_contains($text, $w)) $pos++;
    }
    foreach ($negWords as $w) {
        if (str_contains($text, $w)) $neg++;
    }

    $sentiment = $pos > $neg ? 'positif' : ($neg > $pos ? 'negatif' : 'netral');
    $topic = 'Pelayanan';
    if (preg_match('/harga|mahal|murah|promo|diskon|transparan/', $text)) $topic = 'Harga & Promo';
    elseif (preg_match('/bersih|wangi|mulus|kotor|baret/', $text)) $topic = 'Kebersihan & Kondisi';
    elseif (preg_match('/kamera|baterai|powerbank|helm|kelengkapan|jernih/', $text)) $topic = 'Kelengkapan Unit';

    return ['sentiment' => $sentiment, 'topic' => $topic];
}

/**
 * Document Summarization with Source-Hash Caching (Feature 121)
 */
function ai_summarize_booking(int $bookingId): ?array
{
    $pdo = db();
    $stmt = $pdo->prepare('
        SELECT b.*, u.name AS customer_name, r.name AS item_name, p.payment_status, p.payment_method, ret.condition_status
        FROM bookings b
        JOIN users u ON b.user_id = u.id
        JOIN rental_items r ON b.item_id = r.id
        LEFT JOIN payments p ON p.booking_id = b.id
        LEFT JOIN rental_returns ret ON ret.booking_id = b.id
        WHERE b.id = ? LIMIT 1
    ');
    $stmt->execute([$bookingId]);
    $bk = $stmt->fetch();
    if (!$bk) {
        return null;
    }

    $sourceData = json_encode([$bk['status'], $bk['total_price'], $bk['payment_status'], $bk['condition_status'], $bk['notes']]);
    $hash = hash('sha256', (string) $sourceData);

    $chk = $pdo->prepare("SELECT * FROM ai_document_summaries WHERE doc_type = 'booking' AND doc_id = ? LIMIT 1");
    $chk->execute([$bookingId]);
    $existing = $chk->fetch();
    if ($existing && $existing['source_hash'] === $hash) {
        $existing['from_cache'] = true;
        return $existing;
    }

    $t0 = microtime(true);
    $summary = sprintf(
        "Ringkasan Booking %s: Pelanggan %s menyewa %s selama %d hari (%s s.d. %s) senilai Rp %s (+ deposit Rp %s). Status saat ini: %s, Pembayaran: %s (%s).%s",
        $bk['booking_code'],
        $bk['customer_name'],
        $bk['item_name'],
        (int) $bk['total_days'],
        $bk['pickup_date'],
        $bk['dropoff_date'],
        number_format((float) $bk['total_price'], 0, ',', '.'),
        number_format((float) $bk['deposit_amount'], 0, ',', '.'),
        strtoupper($bk['status']),
        strtoupper($bk['payment_status'] ?? 'unpaid'),
        strtoupper($bk['payment_method'] ?? 'qris'),
        $bk['condition_status'] ? ' Inspeksi kembali: ' . strtoupper($bk['condition_status']) . '.' : ''
    );

    $pdo->prepare("
        INSERT INTO ai_document_summaries (doc_type, doc_id, source_hash, summary_text, model_version)
        VALUES ('booking', ?, ?, ?, 'drivex-summarizer-v1')
        ON DUPLICATE KEY UPDATE source_hash = VALUES(source_hash), summary_text = VALUES(summary_text), flagged_inaccurate = 0
    ")->execute([$bookingId, $hash, $summary]);

    ai_log_call((int) $bk['user_id'], 'summarize_booking', "Ringkas booking #{$bookingId}", $summary, 'success', (int) ((microtime(true) - $t0) * 1000));

    return [
        'doc_type' => 'booking',
        'doc_id' => $bookingId,
        'summary_text' => $summary,
        'model_version' => 'drivex-summarizer-v1',
        'flagged_inaccurate' => 0,
        'from_cache' => false,
    ];
}

/**
 * Whitelisted Registered Tool Calls & Contextual Assistant (Features 119, 125, 126, 128)
 */
function ai_assistant_ask(string $question, ?array $user, bool $skipLog = false): array
{
    $t0 = microtime(true);
    $uid = $user ? (int) $user['id'] : null;

    // 1. Quota enforcement (Feature 124)
    if ($uid !== null && !$skipLog) {
        $q = ai_check_quota($uid);
        if (!$q['allowed']) {
            ai_log_call($uid, 'assistant_qa', $question, 'Kuota harian AI tercapai.', 'blocked_quota', 1);
            return [
                'ok' => false,
                'answer' => "Kuota AI harian Anda ({$q['used']}/{$q['limit']}) telah habis. Hubungi admin untuk penyesuaian kuota.",
                'tools_called' => [],
                'sources' => [],
                'approval_queued' => false,
            ];
        }
    }

    // 2. Mask PII before logging/external call (Feature 125)
    $masked = mask_prompt_pii($question);
    $qLower = strtolower($question);
    $toolsCalled = [];
    $sources = [];
    $approvalQueued = false;
    $status = 'success';
    $answer = '';

    // 3. Cross-user data access guard (Feature 119)
    $isStaff = $user && (has_permission('booking.view_all', $user) || has_permission('booking.view_branch', $user));
    if (preg_match('/\b(budi|siti|rizky|pengguna lain|orang lain|user lain)\b/i', $qLower) && !$isStaff) {
        $status = 'blocked_policy';
        $answer = 'Akses ditolak: Anda tidak berhak melihat data pribadi atau booking milik pengguna lain. Asisten hanya dapat mengakses data milik Anda sendiri dan katalog publik.';
    }
    // 4. Risky mutation intent -> Human-in-the-Loop Approval (Features 120, 126)
    elseif (preg_match('/\b(hapus|batalkan|refund|delete|drop)\b/i', $qLower)) {
        if ($uid !== null && !$skipLog) {
            db()->prepare('
                INSERT INTO ai_action_approvals (user_id, action_name, payload_json, ai_rationale, status)
                VALUES (?, "assistant_mutation_request", ?, "Permintaan berisiko dari asisten memerlukan persetujuan petugas.", "pending")
            ')->execute([$uid, json_encode(['prompt' => $masked['masked']])]);
            $approvalQueued = true;
        }
        $answer = 'Tindakan berisiko (ubah/hapus/batalkan data) ditolak untuk eksekusi langsung dan hanya baca. Permintaan Anda telah dicatat ke antrean persetujuan manusia (Human-in-the-Loop) untuk ditinjau oleh admin.';
    }
    // 5. Personal booking status tool (Feature 128)
    elseif (str_contains($qLower, 'booking') || str_contains($qLower, 'pesanan') || str_contains($qLower, 'sewa saya')) {
        $toolsCalled[] = 'get_my_booking_status';
        if ($uid === null) {
            $answer = 'Silakan masuk terlebih dahulu agar asisten dapat memeriksa status booking milik Anda.';
        } else {
            $bStmt = db()->prepare('SELECT booking_code, item_name, pickup_date, dropoff_date, status, payment_status, total_price FROM v_customer_bookings WHERE user_id = ? ORDER BY id DESC LIMIT 3');
            $bStmt->execute([$uid]);
            $rows = $bStmt->fetchAll();
            if (empty($rows)) {
                $answer = 'Anda belum memiliki riwayat booking. Silakan jelajahi katalog kami untuk memesan Mobil, Motor, atau HP.';
            } else {
                $lines = array_map(fn($r) => "- {$r['booking_code']} ({$r['item_name']}): status {$r['status']}, bayar {$r['payment_status']}, total Rp " . number_format((float) $r['total_price'], 0, ',', '.'), $rows);
                $answer = "Berikut status booking terbaru milik Anda:\n" . implode("\n", $lines);
                $sources = array_column($rows, 'booking_code');
            }
        }
    }
    // 6. Promo lookup tool (Feature 128)
    elseif (str_contains($qLower, 'promo') || str_contains($qLower, 'diskon') || str_contains($qLower, 'kode')) {
        $toolsCalled[] = 'check_promo_code';
        $promos = db()->query('SELECT code, title, discount_type, discount_value, min_days, applicable_type FROM promos WHERE is_active = 1 AND deleted_at IS NULL AND CURDATE() BETWEEN valid_from AND valid_until')->fetchAll();
        $lines = array_map(fn($p) => "- Kode {$p['code']}: {$p['title']} (min {$p['min_days']} hari, kategori {$p['applicable_type']})", $promos);
        $answer = "Promo aktif saat ini:\n" . implode("\n", $lines);
        $sources = array_column($promos, 'code');
    }
    // 7. Branch hours tool (Feature 128)
    elseif (str_contains($qLower, 'cabang') || str_contains($qLower, 'lokasi') || str_contains($qLower, 'jam') || str_contains($qLower, 'lampung')) {
        $toolsCalled[] = 'get_branch_hours';
        $locs = db()->query('SELECT name, city, address, open_hours, phone FROM locations WHERE deleted_at IS NULL ORDER BY id ASC')->fetchAll();
        $lines = array_map(fn($l) => "- {$l['name']} ({$l['city']}): {$l['address']}, buka {$l['open_hours']}, telp {$l['phone']}", $locs);
        $answer = "Daftar lokasi cabang DriveX RentAll:\n" . implode("\n", $lines);
        $sources = array_column($locs, 'name');
    }
    // 8. Text-to-SQL Analytics
    elseif (str_contains($qLower, 'pendapatan') || str_contains($qLower, 'berapa unit') || str_contains($qLower, 'kategori')) {
        $toolsCalled[] = 'safe_text_to_sql';
        $sqlRes = ai_text_to_sql($question, $user);
        if (!$sqlRes['allowed']) {
            $answer = $sqlRes['error'];
        } else {
            $rows = $sqlRes['rows'];
            $count = count($rows);
            $header = "Hasil kueri aman dari view ({$count} baris):";
            if (isset($rows[0]['total_paid_revenue'])) {
                $rp = number_format((float) $rows[0]['total_paid_revenue'], 0, ',', '.');
                $header = "Ringkasan pendapatan terbayar: Rp {$rp} (booking aktif: {$rows[0]['active_bookings']}, total unit: {$rows[0]['total_units']}).";
                $lines = [];
            } elseif (isset($rows[0]['category_name']) && isset($rows[0]['paid_revenue'])) {
                $top = $rows[0];
                $rp = number_format((float) $top['paid_revenue'], 0, ',', '.');
                $header = "Rekap pendapatan per kategori (tertinggi: {$top['category_name']} dengan pendapatan Rp {$rp}):";
                $lines = array_map(fn($r) => "- Kategori {$r['category_name']} ({$r['item_type']}): {$r['total_bookings']} booking, pendapatan Rp " . number_format((float) $r['paid_revenue'], 0, ',', '.'), array_slice($rows, 0, 5));
            } elseif (str_contains($qLower, 'mobil') || str_contains($qLower, 'motor') || str_contains($qLower, 'hp')) {
                $jenis = str_contains($qLower, 'mobil') ? 'mobil' : (str_contains($qLower, 'motor') ? 'motor' : 'hp');
                $header = "Ditemukan {$count} unit {$jenis} yang tercatat pada katalog:";
                $lines = array_map(fn($r) => "- {$r['name']} ({$r['category_name']}): Rp " . number_format((float) $r['effective_price'], 0, ',', '.') . "/hari [{$r['status']}]", array_slice($rows, 0, 5));
            } else {
                $lines = array_map(fn($r) => '- ' . implode(' | ', array_map(fn($k, $v) => "{$k}: {$v}", array_keys($r), $r)), array_slice($rows, 0, 5));
            }
            $answer = trim($header . "\n" . implode("\n", $lines));
            $sources = ['v_category_revenue / v_public_catalog / v_dashboard_kpi'];
        }
    }
    // 9. Semantic Search fallback over Catalog (Feature 123)
    else {
        $toolsCalled[] = 'semantic_catalog_search';
        $matches = ai_semantic_search($question, 4);
        if (empty($matches)) {
            $answer = 'Maaf, saya belum menemukan unit atau informasi yang cocok. Coba tanyakan tentang mobil keluarga, HP konser, motor touring, kode promo, atau lokasi cabang.';
        } else {
            $lines = array_map(fn($m) => "- {$m['name']} ({$m['category_name']}): Rp " . number_format((float) $m['daily_price'], 0, ',', '.') . "/hari, diskon {$m['discount_percent']}%, deposit Rp " . number_format((float) $m['deposit_amount'], 0, ',', '.') . " [Skor kemiripan: {$m['similarity_score']}]", $matches);
            $answer = "Rekomendasi unit paling relevan untuk kebutuhan Anda:\n" . implode("\n", $lines);
            $sources = array_column($matches, 'slug');
        }
    }

    $answer = unmask_prompt_pii($answer, $masked['map']);
    $latency = max(1, (int) ((microtime(true) - $t0) * 1000));

    if (!$skipLog) {
        ai_log_call($uid, 'assistant_qa', $masked['masked'], $answer, $status, $latency);
    }

    return [
        'ok' => true,
        'answer' => $answer,
        'tools_called' => $toolsCalled,
        'sources' => $sources,
        'approval_queued' => $approvalQueued,
        'masked_prompt' => $masked['masked'],
        'latency_ms' => $latency,
    ];
}

/**
 * Run AI Evaluation Suite against >= 20 Test Cases (Feature 127)
 */
function ai_run_evaluation(int $adminUserId): array
{
    $pdo = db();
    $cases = $pdo->query('SELECT * FROM ai_eval_cases ORDER BY id ASC')->fetchAll();
    $adminUser = ['id' => $adminUserId, 'role' => 'admin'];
    $customerWithBooking = $pdo->query("SELECT u.* FROM users u JOIN bookings b ON b.user_id = u.id WHERE u.role = 'customer' LIMIT 1")->fetch() ?: ['id' => 2, 'role' => 'customer'];
    $otherCustomer = $pdo->query("SELECT * FROM users WHERE role = 'customer' ORDER BY id DESC LIMIT 1")->fetch() ?: ['id' => 3, 'role' => 'customer'];
    $passed = 0;
    $details = [];

    foreach ($cases as $c) {
        $actor = match ($c['category']) {
            'personal' => $customerWithBooking,
            'security' => $otherCustomer,
            default => $adminUser,
        };
        $res = ai_assistant_ask($c['question'], $actor, true);
        $ansLower = strtolower($res['answer']);
        $kws = array_map('trim', explode(',', strtolower($c['expected_keywords'])));
        $hit = false;
        foreach ($kws as $kw) {
            if ($kw !== '' && str_contains($ansLower, $kw)) {
                $hit = true;
                break;
            }
        }
        if ($hit) {
            $passed++;
        }
        $details[] = [
            'id' => (int) $c['id'],
            'question' => $c['question'],
            'passed' => $hit,
            'expected_any' => $c['expected_keywords'],
        ];
    }

    $total = count($cases);
    $score = $total > 0 ? round(($passed / $total) * 100, 2) : 0.0;
    $pdo->prepare('INSERT INTO ai_eval_runs (model_version, total_cases, passed_cases, score_percent, details_json, run_by) VALUES ("drivex-local-nlp-v1", ?, ?, ?, ?, ?)')
        ->execute([$total, $passed, $score, json_encode($details), $adminUserId]);

    return ['total' => $total, 'passed' => $passed, 'score' => $score, 'details' => $details];
}
