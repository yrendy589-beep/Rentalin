<?php
declare(strict_types=1);

/**
 * Environment Loader (Features 146, 162)
 * Loads configuration from .env or .env.test outside source code secrets.
 */
function load_app_env(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $root = dirname(__DIR__, 2);
    $appEnv = getenv('APP_ENV') ?: 'dev';
    $envFile = $appEnv === 'test' ? $root . '/.env.test' : $root . '/.env';
    if (!file_exists($envFile)) {
        $envFile = $root . '/.env.example';
    }
    if (!file_exists($envFile)) {
        return;
    }

    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if (getenv($k) === false) {
            putenv("{$k}={$v}");
            $_ENV[$k] = $v;
        }
    }
}

function env_val(string $key, string $default = ''): string
{
    load_app_env();
    $v = getenv($key);
    return $v !== false ? (string) $v : $default;
}
