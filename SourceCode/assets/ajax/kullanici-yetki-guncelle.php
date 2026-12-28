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

$targetUserId = trim((string) ($_POST['kullanici_id'] ?? ''));
$role = trim((string) ($_POST['rol'] ?? ''));
$active = isset($_POST['aktif']);
$target = null;
$before = null;

try {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        throw new RuntimeException('Oturum doğrulaması başarısız.');
    }

    $target = db_one(
        'SELECT id, ad_soyad, eposta, rol::text AS rol, aktif FROM public.profiles WHERE id = $1',
        [$targetUserId]
    );
    $before = $target;

    $result = update_user_access($currentUser, $targetUserId, $role, $active);

    system_log_add(
        (string) $currentUser['id'],
        'kullanici_yetki_guncellendi',
        'Kullanıcının rolü veya hesap durumu güncellendi: ' . (string) ($result['after']['ad_soyad'] ?? 'Bilinmeyen kullanıcı'),
        'kullanici',
        $targetUserId,
        (string) ($result['after']['eposta'] ?? ''),
        $result['before'],
        $result['after']
    );

    flash_set('success', 'Kullanıcı yetkisi güncellendi.');
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        'kullanici_yetki_guncelleme_basarisiz',
        'Kullanıcı yetkisi güncellenemedi.',
        'kullanici',
        $targetUserId,
        (string) ($target['eposta'] ?? ''),
        is_array($before) ? $before : null,
        ['rol' => $role, 'aktif' => $active],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../kullanicilar.php');
