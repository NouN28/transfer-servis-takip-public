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
$cityIds = isset($_POST['il_ids']) && is_array($_POST['il_ids']) ? $_POST['il_ids'] : [];

if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
    system_log_add((string) $currentUser['id'], 'kullanici_il_atamasi_guncellendi', 'İl atama isteği CSRF doğrulamasında reddedildi.', 'kullanici', $targetUserId, null, null, null, false, 'Oturum doğrulaması başarısız.');
    flash_set('error', 'Oturum doğrulaması başarısız. Lütfen tekrar deneyin.');
    redirect_to('../../kullanicilar.php');
}

$target = null;
$oldAssignments = [];

try {
    $target = db_one('SELECT id, ad_soyad, eposta FROM public.profiles WHERE id = $1', [$targetUserId]);
    $oldAssignments = db_all(
        'SELECT il.id, il.ad FROM public.kullanici_iller ki JOIN public.iller il ON il.id = ki.il_id WHERE ki.kullanici_id = $1 ORDER BY il.ad',
        [$targetUserId]
    );

    update_user_city_assignments($currentUser, $targetUserId, $cityIds);

    $newAssignments = db_all(
        'SELECT il.id, il.ad FROM public.kullanici_iller ki JOIN public.iller il ON il.id = ki.il_id WHERE ki.kullanici_id = $1 ORDER BY il.ad',
        [$targetUserId]
    );

    system_log_add(
        (string) $currentUser['id'],
        'kullanici_il_atamasi_guncellendi',
        'Kullanıcının il yetkileri güncellendi: ' . (string) ($target['ad_soyad'] ?? 'Bilinmeyen kullanıcı'),
        'kullanici',
        $targetUserId,
        (string) ($target['eposta'] ?? ''),
        ['iller' => $oldAssignments],
        ['iller' => $newAssignments]
    );
    flash_set('success', 'Kullanıcının il yetkileri güncellendi.');
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        'kullanici_il_atamasi_guncellendi',
        'Kullanıcı il yetkileri güncellenemedi.',
        'kullanici',
        $targetUserId,
        (string) ($target['eposta'] ?? ''),
        ['iller' => $oldAssignments],
        ['secilen_il_idleri' => $cityIds],
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../kullanicilar.php');
