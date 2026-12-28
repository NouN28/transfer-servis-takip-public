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

$requestId = trim((string) ($_POST['talep_id'] ?? ''));
$action = trim((string) ($_POST['action'] ?? ''));
$ownerCityId = isset($_POST['sahip_il_id']) && $_POST['sahip_il_id'] !== '' ? (int) $_POST['sahip_il_id'] : null;
$reason = trim((string) ($_POST['red_sebebi'] ?? ''));
$photoRejectReason = trim((string) ($_POST['foto_red_nedeni'] ?? ''));
$cargoInput = [
    'kargo_firmasi' => $_POST['kargo_firmasi'] ?? '',
    'takip_no' => $_POST['takip_no'] ?? '',
    'takip_url' => $_POST['takip_url'] ?? '',
    'tahmini_teslim_tarihi' => $_POST['tahmini_teslim_tarihi'] ?? '',
    'kargo_notu' => $_POST['kargo_notu'] ?? '',
];

$actionTypes = [
    'approve' => ['transfer_onaylandi', 'Transfer talebi onaylandı.'],
    'reject' => ['transfer_reddedildi', 'Transfer talebi reddedildi.'],
    'upload_photo' => ['transfer_sevk_fotografi_gonderildi', 'Transfer sevk fotoğrafı onaya gönderildi.'],
    'approve_photo' => ['transfer_sevk_fotografi_onaylandi', 'Transfer sevk fotoğrafı onaylandı.'],
    'reject_photo' => ['transfer_sevk_fotografi_reddedildi', 'Transfer sevk fotoğrafı reddedildi.'],
    'dispatch' => ['transfer_yola_cikti', 'Transfer kargo bilgileriyle yola çıkarıldı.'],
    'receive' => ['transfer_teslim_alindi', 'Transfer teslim alındı.'],
];
$logType = $actionTypes[$action][0] ?? 'transfer_durum_guncellendi';
$logDescription = $actionTypes[$action][1] ?? 'Transfer talebinin durumu güncellendi.';
$before = null;

try {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        throw new RuntimeException('Oturum doğrulaması başarısız.');
    }

    $before = db_one(
        'SELECT id, talep_no, durum::text AS durum, sahip_il_id, red_sebebi,
                sevk_foto_durumu, sevk_foto_red_nedeni, sevk_foto_onaylayan_id,
                sevk_foto_onay_tarihi, teslim_tarihi
         FROM public.talepler WHERE id = $1',
        [$requestId]
    );

    switch ($action) {
        case 'upload_photo':
            submit_transfer_photo_for_approval($currentUser, $requestId, $_FILES['sevk_fotografi'] ?? []);
            break;
        case 'approve_photo':
            review_transfer_photo($currentUser, $requestId, 'approve_photo');
            break;
        case 'reject_photo':
            review_transfer_photo($currentUser, $requestId, 'reject_photo', $photoRejectReason);
            break;
        case 'dispatch':
            dispatch_transfer_with_shipment($currentUser, $requestId, $cargoInput);
            break;
        default:
            update_transfer_request_status($currentUser, $requestId, $action, $ownerCityId, $reason);
            if ($action === 'receive') {
                $connection = db_connect();
                if (pg_query($connection, 'BEGIN')) {
                    try {
                        shipment_mark_delivered($connection, 'transfer', $requestId, 'gidis');
                        pg_query($connection, 'COMMIT');
                    } catch (Throwable) {
                        @pg_query($connection, 'ROLLBACK');
                    }
                }
            }
            break;
    }

    $after = db_one(
        'SELECT id, talep_no, durum::text AS durum, sahip_il_id, red_sebebi,
                sevk_foto_durumu, sevk_foto_red_nedeni, sevk_foto_onaylayan_id,
                sevk_foto_onay_tarihi, teslim_tarihi
         FROM public.talepler WHERE id = $1',
        [$requestId]
    );
    $newLogData = $after;
    if ($action === 'dispatch') {
        $newLogData['kargo'] = shipment_validate_cargo($cargoInput);
    }
    if ($action === 'upload_photo') {
        $newLogData['foto_yuklendi'] = true;
    }

    system_log_add(
        (string) $currentUser['id'],
        $logType,
        $logDescription,
        'transfer',
        $requestId,
        (string) ($after['talep_no'] ?? $before['talep_no'] ?? ''),
        $before,
        $newLogData
    );

    $successMessage = match ($action) {
        'upload_photo' => 'Sevk fotoğrafı admin onayına gönderildi.',
        'approve_photo' => 'Sevk fotoğrafı onaylandı. İl sorumlusu artık kargo bilgilerini girebilir.',
        'reject_photo' => $photoRejectReason === 'fotograf_duzgun_degil'
            ? 'Fotoğraf yenilenmek üzere reddedildi.'
            : 'Transfer iptal edildi.',
        'dispatch' => 'Transfer yola çıkarıldı ve takip bilgileri kaydedildi.',
        default => 'Transfer talebinin durumu güncellendi.',
    };
    flash_set('success', $successMessage);
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        $logType,
        'Transfer durum işlemi başarısız oldu.',
        'transfer',
        $requestId,
        (string) ($before['talep_no'] ?? ''),
        $before,
        [
            'action' => $action,
            'sahip_il_id' => $ownerCityId,
            'red_sebebi' => $reason,
            'foto_red_nedeni' => $photoRejectReason,
            'kargo' => $cargoInput,
        ],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../talepler.php?tab=transfer&detail=' . rawurlencode($requestId));
