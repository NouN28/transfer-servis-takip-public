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

if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
    system_log_add((string) $currentUser['id'], 'transfer_olusturuldu', 'Transfer oluşturma isteği CSRF doğrulamasında reddedildi.', 'transfer', null, null, null, null, false, 'Oturum doğrulaması başarısız.');
    flash_set('error', 'Oturum doğrulaması başarısız. Lütfen tekrar deneyin.');
    redirect_to('../../talepler.php?tab=transfer');
}

$cityId = (int) ($_POST['talep_eden_il_id'] ?? 0);
$material = trim((string) ($_POST['malzeme'] ?? ''));
$quantity = (int) ($_POST['adet'] ?? 0);
$reason = trim((string) ($_POST['sebep'] ?? ''));
$ownerCityId = isset($_POST['sahip_il_id']) && $_POST['sahip_il_id'] !== '' ? (int) $_POST['sahip_il_id'] : null;

try {
    $row = create_transfer_request($currentUser, $cityId, $material, $quantity, $reason, $ownerCityId);

    system_log_add(
        (string) $currentUser['id'],
        'transfer_olusturuldu',
        'Yeni transfer talebi oluşturuldu.',
        'transfer',
        (string) ($row['id'] ?? ''),
        (string) ($row['talep_no'] ?? ''),
        null,
        [
            'talep_eden_il_id' => $cityId,
            'sahip_il_id' => $ownerCityId,
            'malzeme' => $material,
            'adet' => $quantity,
            'sebep' => $reason,
            'durum' => (string) ($row['status'] ?? 'beklemede'),
        ]
    );

    $message = ($row['status'] ?? '') === 'onaylandi'
        ? 'Onaylı transfer oluşturuldu: ' . (string) $row['talep_no']
        : 'Transfer talebi oluşturuldu: ' . (string) $row['talep_no'];
    flash_set('success', $message);
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        'transfer_olusturuldu',
        'Transfer talebi oluşturulamadı.',
        'transfer',
        null,
        null,
        null,
        ['talep_eden_il_id' => $cityId, 'sahip_il_id' => $ownerCityId, 'malzeme' => $material, 'adet' => $quantity],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../talepler.php?tab=transfer');
