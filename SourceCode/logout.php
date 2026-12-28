<?php
declare(strict_types=1);

require_once __DIR__ . '/config/env.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/logger.php';

send_security_headers();
send_no_store_headers();
secure_session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_is_valid($_POST['csrf_token'] ?? null)) {
    header('Location: dashboard.php');
    exit;
}

$logoutUser = $_SESSION['user'] ?? null;
if (is_array($logoutUser)) {
    system_log_add(
        isset($logoutUser['id']) ? (string) $logoutUser['id'] : null,
        'cikis_yapildi',
        'Kullanıcı sistemden çıkış yaptı.',
        'oturum',
        null,
        isset($logoutUser['email']) ? (string) $logoutUser['email'] : null,
        [
            'eposta' => $logoutUser['email'] ?? null,
            'ad_soyad' => $logoutUser['name'] ?? null,
            'rol' => $logoutUser['role'] ?? null,
        ],
        null,
        true
    );
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        (bool) $params['secure'],
        (bool) $params['httponly']
    );
}

session_destroy();
header('Location: login.php');
exit;
