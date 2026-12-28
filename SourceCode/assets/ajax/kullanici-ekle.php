<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/functions.php';
require_once __DIR__ . '/../../config/data.php';
require_once __DIR__ . '/../../config/logger.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Yalnızca POST isteği kabul edilir.');
}

$name = trim((string) ($_POST['ad_soyad'] ?? ''));
$email = trim((string) ($_POST['eposta'] ?? ''));
$role = trim((string) ($_POST['rol'] ?? 'il_sorumlusu'));
$password = (string) ($_POST['sifre'] ?? '');
$active = isset($_POST['aktif']);
$cityIds = isset($_POST['il_ids']) && is_array($_POST['il_ids']) ? $_POST['il_ids'] : [];

try {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        throw new RuntimeException('Oturum doğrulaması başarısız.');
    }

    $created = create_user_account(
        $currentUser,
        $name,
        $email,
        $password,
        $role,
        $active,
        $cityIds
    );

    system_log_add(
        (string) $currentUser['id'],
        'kullanici_olusturuldu',
        'Yeni kullanıcı hesabı oluşturuldu: ' . $created['ad_soyad'],
        'kullanici',
        $created['id'],
        $created['eposta'],
        null,
        $created
    );

    flash_set('success', 'Kullanıcı hesabı oluşturuldu.');
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        'kullanici_olusturma_basarisiz',
        'Kullanıcı hesabı oluşturulamadı.',
        'kullanici',
        null,
        $email,
        null,
        ['ad_soyad' => $name, 'eposta' => $email, 'rol' => $role, 'aktif' => $active],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../kullanicilar.php');
