<?php
declare(strict_types=1);
require_once __DIR__ . '/../backend/config/app.php';

if (!empty($_SESSION['user_id']) && !empty($_SESSION['session_token'])) {
    try {
        db()->prepare('UPDATE user_sessions SET revoked_at = NOW() WHERE user_id = ? AND session_token_hash = ?')
            ->execute([(int) $_SESSION['user_id'], hash('sha256', (string) $_SESSION['session_token'])]);
        log_activity((int) $_SESSION['user_id'], 'logout.php', 'logout', 'Keluar dari sesi');
    } catch (Throwable) {
    }
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
}
session_destroy();
header('Location: ' . base_url('index.php'));
exit;
