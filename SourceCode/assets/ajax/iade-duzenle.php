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

$returnId = trim((string) ($_POST['iade_id'] ?? ''));
$returnNo = '';
$oldData = null;

try {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        throw new RuntimeException('Oturum doğrulaması başarısız.');
    }
    $devices = is_array($_POST['cihazlar'] ?? null) ? $_POST['cihazlar'] : [];
    $result = update_return_request_data(
        $currentUser,
        $returnId,
        (int) ($_POST['il_id'] ?? 0),
        (string) ($_POST['aciklama'] ?? ''),
        $devices
    );
    $oldData = $result['before'];
    $newData = $result['after'];
    $returnNo = (string) ($newData['talep']['iade_no'] ?? '');

    if ($oldData !== $newData) {
        system_log_add(
            (string) $currentUser['id'],
            'ariza_guncellendi',
            'Arıza talebi ve cihaz bilgileri düzenlendi.',
            'ariza',
            $returnId,
            $returnNo,
            $oldData,
            $newData
        );
        flash_set('success', 'Arıza talebi güncellendi.');
    } else {
        flash_set('success', 'Değişiklik yapılmadı.');
    }
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        'ariza_guncelleme_basarisiz',
        'Arıza talebi düzenlenemedi.',
        'ariza',
        $returnId,
        $returnNo,
        $oldData,
        ['cihaz_sayisi' => is_array($_POST['cihazlar'] ?? null) ? count($_POST['cihazlar']) : 0],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../talepler.php?tab=return&detail=' . rawurlencode($returnId));
