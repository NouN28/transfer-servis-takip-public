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
    system_log_add((string) $currentUser['id'], 'ariza_olusturuldu', 'Arıza oluşturma isteği CSRF doğrulamasında reddedildi.', 'ariza', null, null, null, null, false, 'Oturum doğrulaması başarısız.');
    flash_set('error', 'Oturum doğrulaması başarısız. Lütfen tekrar deneyin.');
    redirect_to('../../talepler.php?tab=return');
}

$cityId = (int) ($_POST['il_id'] ?? 0);
$description = trim((string) ($_POST['aciklama'] ?? ''));
$devices = is_array($_POST['cihazlar'] ?? null) ? $_POST['cihazlar'] : [];

try {
    $row = create_return_request($currentUser, $cityId, $description, $devices);
    $returnId = (string) ($row['id'] ?? '');
    if ($returnId === '') {
        throw new RuntimeException('Arıza talebi oluşturuldu ancak tutanak bağlantısı hazırlanamadı.');
    }

    system_log_add(
        (string) $currentUser['id'],
        'ariza_olusturuldu',
        'Yeni arıza talebi oluşturuldu.',
        'ariza',
        $returnId,
        (string) ($row['iade_no'] ?? ''),
        null,
        [
            'il_id' => $cityId,
            'aciklama' => $description,
            'cihaz_sayisi' => count($devices),
            'cihazlar' => array_map(static fn(array $device): array => [
                'marka_model' => (string) ($device['marka_model'] ?? ''),
                'seri_no' => (string) ($device['seri_no'] ?? ''),
                'ariza_tanimi' => (string) ($device['ariza_tanimi'] ?? ''),
            ], array_values(array_filter($devices, 'is_array'))),
        ]
    );

    redirect_to('../../ariza-tutanagi.php?iade_id=' . rawurlencode($returnId) . '&created=1');
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        'ariza_olusturuldu',
        'Arıza talebi oluşturulamadı.',
        'ariza',
        null,
        null,
        null,
        ['il_id' => $cityId, 'cihaz_sayisi' => count($devices)],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
    redirect_to('../../talepler.php?tab=return');
}
