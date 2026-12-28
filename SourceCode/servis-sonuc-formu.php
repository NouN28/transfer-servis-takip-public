<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/data.php';
require_once __DIR__ . '/config/settings.php';

$deviceId = trim((string) ($_GET['cihaz_id'] ?? ''));
$row = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $deviceId)
    ? db_one('SELECT iade_id FROM public.iade_cihazlari WHERE id = $1', [$deviceId])
    : null;
$return = is_array($row) ? return_request_document($currentUser, (string) $row['iade_id']) : null;
$device = null;
if ($return !== null) {
    foreach ($return['devices'] as $candidate) {
        if ((string) $candidate['id'] === $deviceId) {
            $device = $candidate;
            break;
        }
    }
}
if ($return === null || $device === null) {
    http_response_code(404);
    exit('Servis sonucu bulunamadı veya bu kaydı görüntüleme yetkiniz yok.');
}

$settings = system_settings();
$institutionName = $settings['kurum_adi'] !== '' ? $settings['kurum_adi'] : PROJECT_NAME;
$pageTitle = 'Servis Sonuç Formu';
$pageCss = 'ariza-tutanagi.css';

function service_form_value(?string $value, int $limit = 220): string
{
    $text = trim((string) $value);
    if ($text === '') {
        return '—';
    }
    if (mb_strlen($text, 'UTF-8') <= $limit) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, max(1, $limit - 1), 'UTF-8')) . '…';
}
?>
<!doctype html>
<html lang="tr">
<head><?php require __DIR__ . '/layout/components/head/head.php'; ?></head>
<body class="printDocumentBody serviceResultBody">
<header class="documentToolbar noPrint"><a class="btn btnDefault" href="talepler.php?tab=return&detail=<?= e((string) $return['id']) ?>"><?= icon('arrow-left',16) ?> Talebe Dön</a><button class="btn btnPrimary" type="button" onclick="window.print()"><?= icon('printer',16) ?> Yazdır</button></header>
<main class="documentStack">
<section class="documentPage">
    <div class="documentHeader"><div><h1><?= e($institutionName) ?> — Servis Sonuç Formu</h1></div><div class="documentNumber"><b><?= e((string) $return['iade_no']) ?></b><span><?= e(service_form_value((string) $device['seri_no'], 70)) ?></span></div></div>
    <section class="documentSection"><h2>Cihaz Bilgileri</h2><dl class="documentFields"><div><dt>İl:</dt><dd><?= e((string) $return['il_adi']) ?></dd></div><div><dt>Personel:</dt><dd><?= e(service_form_value((string) $device['ad_soyad'], 70)) ?></dd></div><div><dt>Marka / Model:</dt><dd><?= e(service_form_value((string) $device['marka_model'], 90)) ?></dd></div><div><dt>Seri No:</dt><dd><?= e(service_form_value((string) $device['seri_no'], 70)) ?></dd></div></dl></section>
    <section class="documentSection"><h2>İlk Arıza Bildirimi</h2><dl class="documentFields"><div><dt>Tespit Tarihi:</dt><dd><?= e(format_date_tr((string) $device['ariza_tespit_tarihi'])) ?></dd></div><div><dt>Arıza Tanımı:</dt><dd><?= e(service_form_value((string) $device['ariza_tanimi'], 180)) ?></dd></div></dl></section>
    <section class="documentSection"><h2>Servis Sonucu</h2><dl class="documentFields"><div><dt>Sonuç:</dt><dd><?= e(repair_status_label((string) $device['tamir_durumu'])) ?></dd></div><div><dt>Servis Sonrası:</dt><dd><?= (string) $device['tamir_durumu'] === 'tamir_edildi' ? e(service_after_action_label($device['servis_sonrasi_islem'] ?? 'ile_geri_gonder')) : '—' ?></dd></div><div><dt>Teknisyen:</dt><dd><?= e(service_form_value((string) ($device['teknisyen_adi'] ?? ''), 70)) ?></dd></div><div><dt>Arıza Tespiti:</dt><dd><?= e(service_form_value((string) ($device['ariza_tespiti'] ?? ''), 230)) ?></dd></div><div><dt>Yapılan İşlem:</dt><dd><?= e(service_form_value((string) ($device['yapilan_islem'] ?? ''), 260)) ?></dd></div><div><dt>Değişen Parçalar:</dt><dd><?= e(service_form_value((string) ($device['degisen_parcalar'] ?? ''), 140)) ?></dd></div><div><dt>Stok Notu:</dt><dd><?= (string) ($device['servis_sonrasi_islem'] ?? '') === 'istanbul_stok' ? e(service_form_value((string) ($device['stok_notu'] ?? ''), 140)) : '—' ?></dd></div><div><dt>Teknisyen Notu:</dt><dd><?= e(service_form_value((string) ($device['teknisyen_notu'] ?? ''), 180)) ?></dd></div></dl></section>
    <section class="signatureGrid"><div class="signatureBlock"><h3>IT Teknisyeni</h3><p>Ad Soyad : <span></span></p><p>İmza&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <span></span></p></div><div class="signatureBlock"><h3>Teslim Alan İl Sorumlusu</h3><p>Ad Soyad : <span></span></p><p>İmza&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <span></span></p></div></section>
</section>
</main>
</body>
</html>
