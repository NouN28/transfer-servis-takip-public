<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/functions.php';
require_once __DIR__ . '/../../config/editing.php';
require_once __DIR__ . '/../../config/logger.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Yalnızca POST isteği kabul edilir.');
}

$requestId = trim((string) ($_POST['talep_id'] ?? ''));
$requestNo = '';
$oldData = null;

try {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        throw new RuntimeException('Oturum doğrulaması başarısız.');
    }
    $result = update_transfer_request_data(
        $currentUser,
        $requestId,
        (int) ($_POST['talep_eden_il_id'] ?? 0),
        (string) ($_POST['malzeme'] ?? ''),
        (int) ($_POST['adet'] ?? 0),
        (string) ($_POST['sebep'] ?? ''),
        isset($_POST['sahip_il_id']) && $_POST['sahip_il_id'] !== '' ? (int) $_POST['sahip_il_id'] : null
    );
    $oldData = $result['before'];
    $newData = $result['after'];
    $requestNo = (string) ($newData['talep_no'] ?? '');

    if ($oldData !== $newData) {
        system_log_add(
            (string) $currentUser['id'],
            'transfer_guncellendi',
            'Transfer talebi düzenlendi.',
            'transfer',
            $requestId,
            $requestNo,
            $oldData,
            $newData
        );
        flash_set('success', 'Transfer talebi güncellendi.');
    } else {
        flash_set('success', 'Değişiklik yapılmadı.');
    }
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        'transfer_guncelleme_basarisiz',
        'Transfer talebi düzenlenemedi.',
        'transfer',
        $requestId,
        $requestNo,
        $oldData,
        ['gonderilen_veri' => $_POST],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../talepler.php?tab=transfer&detail=' . rawurlencode($requestId));
