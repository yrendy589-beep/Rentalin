<?php
declare(strict_types=1);

/**
 * Public External API Service with DB Cache & Graceful Offline Fallback (Features 134, 135)
 */
function fetch_branch_weather(string $city = 'Bandar Lampung'): array
{
    $cacheKey = 'weather_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', $city));
    $pdo = db();

    $stmt = $pdo->prepare('SELECT payload_json FROM external_api_cache WHERE cache_key = ? AND expires_at > NOW() LIMIT 1');
    $stmt->execute([$cacheKey]);
    $cached = $stmt->fetchColumn();
    if ($cached !== false) {
        $data = json_decode((string) $cached, true);
        if (is_array($data)) {
            $data['from_cache'] = true;
            return $data;
        }
    }

    $coords = match (true) {
        stripos($city, 'Bandung') !== false => [-6.9175, 107.6191],
        stripos($city, 'Jakarta') !== false || stripos($city, 'Tangerang') !== false => [-6.2088, 106.8456],
        stripos($city, 'Yogyakarta') !== false => [-7.7956, 110.3695],
        stripos($city, 'Bali') !== false || stripos($city, 'Denpasar') !== false => [-8.6705, 115.2126],
        default => [-5.3971, 105.2668], // Bandar Lampung / Pesawaran
    };

    $url = "https://api.open-meteo.com/v1/forecast?latitude={$coords[0]}&longitude={$coords[1]}&current_weather=true";
    $ctx = stream_context_create(['http' => ['timeout' => 2]]);
    $raw = @file_get_contents($url, false, $ctx);
    $result = null;

    if ($raw !== false) {
        $json = json_decode($raw, true);
        if (isset($json['current_weather']['temperature'])) {
            $result = [
                'city' => $city,
                'temp_c' => (float) $json['current_weather']['temperature'],
                'wind_kmh' => (float) ($json['current_weather']['windspeed'] ?? 0),
                'condition' => 'Live Open-Meteo',
                'from_cache' => false,
            ];
        }
    }

    if ($result === null) {
        $result = [
            'city' => $city,
            'temp_c' => 29.5,
            'wind_kmh' => 11.0,
            'condition' => 'Cerah Berawan (Fallback Lokal)',
            'from_cache' => false,
        ];
    }

    $pdo->prepare('
        INSERT INTO external_api_cache (cache_key, provider, payload_json, expires_at)
        VALUES (?, "open-meteo", ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))
        ON DUPLICATE KEY UPDATE payload_json = VALUES(payload_json), expires_at = VALUES(expires_at)
    ')->execute([$cacheKey, json_encode($result)]);

    return $result;
}

/**
 * Scheduled Idempotent Import of Currency Rates from External Public API (Feature 135)
 */
function import_currency_rates_from_api(): array
{
    $pdo = db();
    $url = 'https://api.frankfurter.app/latest?from=USD&to=IDR,SGD';
    $ctx = stream_context_create(['http' => ['timeout' => 3]]);
    $raw = @file_get_contents($url, false, $ctx);
    $source = 'fallback_local';
    $usdToIdr = 15850.0;
    $sgdToIdr = 11750.0;

    if ($raw !== false) {
        $json = json_decode($raw, true);
        if (!empty($json['rates']['IDR'])) {
            $usdToIdr = (float) $json['rates']['IDR'];
            $usdToSgd = (float) ($json['rates']['SGD'] ?? 1.35);
            $sgdToIdr = $usdToSgd > 0 ? round($usdToIdr / $usdToSgd, 4) : 11750.0;
            $source = 'frankfurter_live';
        }
    }

    $today = date('Y-m-d');
    $until = date('Y-m-d', strtotime('+30 days'));
    $rows = [
        ['USD', round($usdToIdr, 4)],
        ['SGD', round($sgdToIdr, 4)],
    ];
    $imported = 0;
    $errors = [];

    $stmt = $pdo->prepare('
        INSERT INTO currency_rates (currency_code, rate_to_idr, valid_from, valid_until)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE rate_to_idr = VALUES(rate_to_idr), valid_until = VALUES(valid_until)
    ');
    foreach ($rows as [$code, $rate]) {
        if ($rate <= 0) {
            $errors[] = "Kurs {$code} tidak valid ({$rate})";
            continue;
        }
        $stmt->execute([$code, $rate, $today, $until]);
        $imported++;
    }

    $pdo->prepare('
        INSERT INTO external_api_cache (cache_key, provider, payload_json, expires_at)
        VALUES ("fx_import_last", ?, ?, DATE_ADD(NOW(), INTERVAL 6 HOUR))
        ON DUPLICATE KEY UPDATE provider = VALUES(provider), payload_json = VALUES(payload_json), expires_at = VALUES(expires_at)
    ')->execute([$source, json_encode(['USD' => $usdToIdr, 'SGD' => $sgdToIdr, 'date' => $today])]);

    return ['source' => $source, 'imported' => $imported, 'errors' => $errors, 'rates' => ['USD' => $usdToIdr, 'SGD' => $sgdToIdr]];
}
