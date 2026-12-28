<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/db.php';

send_security_headers();
send_no_store_headers();
secure_session_start();

$redirectToLogin = static function (): never {
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
    $projectBase = preg_replace('#/assets/(?:ajax|fetch)/[^/]+$#', '', $scriptName);
    if ($projectBase === null || $projectBase === $scriptName) {
        $projectBase = rtrim(str_replace('\\', '/', dirname($scriptName)), '/.');
    }
    header('Location: ' . ($projectBase !== '' ? $projectBase : '') . '/login.php');
    exit;
};

if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
    $redirectToLogin();
}

$currentUser = $_SESSION['user'];

try {
    $profile = db_one(
        'SELECT id, ad_soyad, eposta, rol::text AS rol, aktif, sifre_degistirme_zorunlu
         FROM public.profiles
         WHERE id = $1
         LIMIT 1',
        [(string) ($currentUser['id'] ?? '')]
    );

    if ($profile === null || $profile['aktif'] !== 't') {
        $_SESSION = [];
        session_destroy();
        $redirectToLogin();
    }

    $_SESSION['user'] = [
        'id' => (string) $profile['id'],
        'name' => (string) $profile['ad_soyad'],
        'role' => (string) $profile['rol'],
        'role_label' => role_label((string) $profile['rol']),
        'email' => (string) $profile['eposta'],
        'must_change_password' => $profile['sifre_degistirme_zorunlu'] === 't',
    ];
    $currentUser = $_SESSION['user'];

    $script = basename(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    $allowedWhileForced = ['sifre-degistir.php', 'logout.php'];
    if (!empty($currentUser['must_change_password']) && !in_array($script, $allowedWhileForced, true)) {
        header('Location: sifre-degistir.php');
        exit;
    }
} catch (Throwable $exception) {
    app_log_error($exception, 'session-validation');
    throw $exception;
}
