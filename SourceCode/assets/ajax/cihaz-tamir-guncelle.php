<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/functions.php';
require_once __DIR__ . '/../../config/data.php';
require_once __DIR__ . '/../../config/shipping.php';
require_once __DIR__ . '/../../config/logger.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Yalnızca POST isteği kabul edilir.');
}

$deviceId = trim((string) ($_POST['cihaz_id'] ?? ''));
$returnId = trim((string) ($_POST['iade_id'] ?? ''));

try {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        throw new RuntimeException('Oturum doğrulaması başarısız.');
    }
    $result = update_device_repair($currentUser, $deviceId, $_POST);
    $returnId = (string) ($result['return_id'] ?? $returnId);
    $return = db_one('SELECT iade_no FROM public.iadeler WHERE id = $1', [$returnId]);
    system_log_add(
        (string) $currentUser['id'],
        'cihaz_tamir_guncellendi',
        'Arızalı cihazın inceleme/tamir bilgileri güncellendi.',
        'tamir',
        $deviceId,
        (string) ($return['iade_no'] ?? ''),
        is_array($result['before'] ?? null) ? $result['before'] : null,
        is_array($result['after'] ?? null) ? array_merge($result['after'], ['servis_asamasi' => $result['stage'] ?? null]) : null
    );
    flash_set('success', ($result['stage'] ?? '') === 'tamamlandi' ? 'Cihaz tamir edilemedi olarak sonuçlandırıldı ve arıza talebi kapatıldı.' : 'Cihaz tamir kaydı güncellendi.');
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        'cihaz_tamir_guncelleme_basarisiz',
        'Cihaz tamir kaydı güncellenemedi.',
        'tamir',
        $deviceId,
        null,
        null,
        ['gonderilen_veri' => $_POST],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../talepler.php?tab=return&detail=' . rawurlencode($returnId));
