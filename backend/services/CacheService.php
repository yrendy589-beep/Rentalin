<?php
declare(strict_types=1);

/**
 * Query Cache Service with TTL & Tag-based Invalidation (Feature 115)
 */
function cache_get(string $key): mixed
{
    try {
        $stmt = db()->prepare('SELECT payload_json FROM query_cache_store WHERE cache_key = ? AND expires_at > NOW() LIMIT 1');
        $stmt->execute([$key]);
        $raw = $stmt->fetchColumn();
        if ($raw === false) {
            return null;
        }
        return json_decode((string) $raw, true);
    } catch (Throwable) {
        return null;
    }
}

function cache_set(string $key, mixed $value, int $ttlSeconds = 120, string $tag = 'general'): void
{
    try {
        $json = json_encode($value);
        db()->prepare('
            INSERT INTO query_cache_store (cache_key, payload_json, tag, expires_at)
            VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))
            ON DUPLICATE KEY UPDATE payload_json = VALUES(payload_json), tag = VALUES(tag), expires_at = VALUES(expires_at)
        ')->execute([$key, $json, $tag, max(5, $ttlSeconds)]);
    } catch (Throwable) {
    }
}

function cache_invalidate_tag(string $tag): void
{
    try {
        db()->prepare('DELETE FROM query_cache_store WHERE tag = ?')->execute([$tag]);
    } catch (Throwable) {
    }
}
