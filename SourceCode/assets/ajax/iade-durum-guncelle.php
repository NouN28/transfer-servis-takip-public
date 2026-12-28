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

$returnId = trim((string) ($_POST['iade_id'] ?? ''));
$action = trim((string) ($_POST['action'] ?? ''));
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
    'approve' => ['ariza_onaylandi', 'Arıza talebi onaylandı.'],
    'reject' => ['ariza_reddedildi', 'Arıza talebi reddedildi.'],
    'upload_photo' => ['ariza_sevk_fotografi_gonderildi', 'Arıza sevk fotoğrafı onaya gönderildi.'],
    'approve_photo' => ['ariza_sevk_fotografi_onaylandi', 'Arıza sevk fotoğrafı onaylandı.'],
    'reject_photo' => ['ariza_sevk_fotografi_reddedildi', 'Arıza sevk fotoğrafı reddedildi.'],
    'dispatch' => ['ariza_kargoya_verildi', 'Arıza kargo bilgileriyle İstanbul’a gönderildi.'],
    'receive' => ['ariza_istanbul_teslim_aldi', 'Arıza kargosu İstanbul tarafından teslim alındı.'],
    'return_dispatch' => ['ariza_geri_kargolandi', 'Tamir işlemleri tamamlanan cihazlar ilgili ile geri kargolandı.'],
    'return_receive' => ['ariza_sureci_tamamlandi', 'İl sorumlusu dönüş kargosunu teslim aldı ve süreç tamamlandı.'],
    'start_service' => ['ariza_tamir_sureci_baslatildi', 'Arıza kaydı tamir sürecine alındı.'],
];
[$logType, $logDescription] = $actionTypes[$action] ?? ['ariza_durum_guncellendi', 'Arıza talebinin durumu güncellendi.'];
$before = null;

try {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        throw new RuntimeException('Oturum doğrulaması başarısız.');
    }
    $before = db_one(
        'SELECT id, iade_no, durum::text AS durum, red_sebebi, servis_asamasi,
                sevk_foto_durumu, sevk_foto_red_nedeni, sevk_foto_onaylayan_id,
                sevk_foto_onay_tarihi, istanbul_teslim_tarihi, tamamlanma_tarihi
         FROM public.iadeler WHERE id = $1',
        [$returnId]
    );

    switch ($action) {
        case 'upload_photo':
            submit_return_photo_for_approval($currentUser, $returnId, $_FILES['sevk_fotografi'] ?? []);
            break;
        case 'approve_photo':
            review_return_photo($currentUser, $returnId, 'approve_photo');
            break;
        case 'reject_photo':
            review_return_photo($currentUser, $returnId, 'reject_photo', $photoRejectReason);
            break;
        case 'dispatch':
            dispatch_return_with_shipment($currentUser, $returnId, $cargoInput);
            break;
        case 'receive':
            receive_return_in_istanbul($currentUser, $returnId);
            break;
        case 'return_dispatch':
            dispatch_repaired_return($currentUser, $returnId, $cargoInput, $_FILES['sevk_fotografi'] ?? []);
            break;
        case 'return_receive':
            receive_repaired_return($currentUser, $returnId);
            break;
        case 'start_service':
            initialize_return_service($currentUser, $returnId);
            break;
        default:
            update_return_request_status($currentUser, $returnId, $action, $reason);
            break;
    }

    $after = db_one(
        'SELECT id, iade_no, durum::text AS durum, red_sebebi, servis_asamasi,
                sevk_foto_durumu, sevk_foto_red_nedeni, sevk_foto_onaylayan_id,
                sevk_foto_onay_tarihi, istanbul_teslim_tarihi, tamamlanma_tarihi
         FROM public.iadeler WHERE id = $1',
        [$returnId]
    );
    $newLogData = $after;
    if (in_array($action, ['dispatch', 'return_dispatch'], true)) {
        $newLogData['kargo'] = shipment_validate_cargo($cargoInput);
    }
    if ($action === 'upload_photo' || $action === 'return_dispatch') {
        $newLogData['foto_yuklendi'] = true;
    }

    system_log_add(
        (string) $currentUser['id'],
        $logType,
        $logDescription,
        'ariza',
        $returnId,
        (string) ($after['iade_no'] ?? $before['iade_no'] ?? ''),
        $before,
        $newLogData
    );
    $successMessage = match ($action) {
        'upload_photo' => 'Arıza sevk fotoğrafı admin onayına gönderildi.',
        'approve_photo' => 'Arıza sevk fotoğrafı onaylandı. İl sorumlusu artık kargo bilgilerini girebilir.',
        'reject_photo' => $photoRejectReason === 'fotograf_duzgun_degil'
            ? 'Arıza fotoğrafı yenilenmek üzere reddedildi.'
            : 'Arıza talebi iptal edildi.',
        'dispatch' => 'Arıza cihazları İstanbul’a kargoya verildi.',
        'receive' => 'Arıza kargosu İstanbul’da teslim alındı.',
        'return_dispatch' => 'Tamir edilen cihazlar ilgili ile geri gönderildi.',
        'return_receive' => 'Geri gelen cihazlar teslim alındı ve süreç tamamlandı.',
        default => 'Arıza işlemi başarıyla tamamlandı.',
    };
    flash_set('success', $successMessage);
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        $logType,
        'Arıza işlemi başarısız oldu.',
        'ariza',
        $returnId,
        (string) ($before['iade_no'] ?? ''),
        $before,
        [
            'action' => $action,
            'red_sebebi' => $reason,
            'foto_red_nedeni' => $photoRejectReason,
            'kargo' => $cargoInput,
        ],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../talepler.php?tab=return&detail=' . rawurlencode($returnId));
