<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/data.php';
require_once __DIR__ . '/config/settings.php';

$returnId = trim((string) ($_GET['iade_id'] ?? ''));
$return = return_request_document($currentUser, $returnId);

if ($return === null) {
    http_response_code(404);
    exit('Arıza talebi bulunamadı veya bu kaydı görüntüleme yetkiniz yok.');
}

$devices = is_array($return['devices'] ?? null) ? $return['devices'] : [];
$pageTitle = 'Cihaz Arıza Tutanağı';
$pageCss = 'ariza-tutanagi.css';
$createdNow = ($_GET['created'] ?? '') === '1';
$documentSettings = system_settings();
$institutionName = $documentSettings['kurum_adi'] !== '' ? $documentSettings['kurum_adi'] : PROJECT_NAME;
$institutionAddress = $documentSettings['kurum_adresi'];
$institutionPhone = $documentSettings['kurum_telefon'];
$institutionEmail = $documentSettings['kurum_eposta'];
$returnDestination = $documentSettings['ariza_kargo_hedefi'];
?>
<!doctype html>
<html lang="tr">
<head><?php require __DIR__ . '/layout/components/head/head.php'; ?></head>
<body class="printDocumentBody">
<header class="documentToolbar noPrint">
    <a class="btn btnDefault" href="talepler.php?tab=return"><?= icon('arrow-left', 16) ?> Taleplere Dön</a>
    <button class="btn btnPrimary" type="button" onclick="window.print()"><?= icon('printer', 16) ?> Yazdır</button>
    <span class="toolbarHint"><?= count($devices) ?> cihaz için <?= count($devices) ?> ayrı A4 sayfası hazırlanmıştır.</span>
</header>

<?php if ($createdNow): ?>
<div class="documentNotice noPrint" data-document-notice role="status">
    <span class="documentNoticeIcon"><?= icon('check', 18) ?></span>
    <span>Arıza talebi kaydedildi. Bilgileri kontrol edip yazdırabilir, ardından imzaları tamamlayabilirsiniz.</span>
    <button type="button" data-document-notice-close aria-label="Bildirimi kapat"><?= icon('close', 16) ?></button>
</div>
<?php endif; ?>

<main class="documentStack">
<?php if ($devices === []): ?>
    <section class="emptyDocument">Bu arıza talebine bağlı cihaz kaydı bulunamadı.</section>
<?php endif; ?>

<?php foreach ($devices as $index => $device):
    $sequence = (int) ($device['sira'] ?? ($index + 1));
    $documentNo = (string) $return['iade_no'];
    $description = trim((string) ($device['aciklama'] ?? ''));
    if ($description === '') {
        $description = trim((string) ($return['aciklama'] ?? ''));
    }
?>
<section class="documentPage">
    <div class="documentHeader">
        <div><h1><?= e($institutionName) ?> — Cihaz Arıza Tutanağı</h1><?php if ($institutionAddress !== ''): ?><p class="documentInstitution"><?= e($institutionAddress) ?></p><?php endif; ?></div>
        <div class="documentNumber">
            <b><?= e($documentNo) ?></b>
            <span>Cihaz <?= $sequence ?> / <?= count($devices) ?></span>
        </div>
    </div>

    <section class="documentSection">
        <h2>Personel Bilgileri</h2>
        <dl class="documentFields">
            <div><dt>Ad Soyad:</dt><dd><?= e((string) $device['ad_soyad']) ?></dd></div>
            <div><dt>Sicil No:</dt><dd><?= e((string) $device['sicil_no']) ?></dd></div>
            <div><dt>Departman:</dt><dd><?= e((string) $device['departman']) ?></dd></div>
            <div><dt>Tarih:</dt><dd><?= e(format_date_tr((string) $device['tarih'])) ?></dd></div>
            <div><dt>İl:</dt><dd><?= e((string) $return['il_adi']) ?></dd></div>
            <div><dt>Kargo Hedefi:</dt><dd><?= e($returnDestination) ?></dd></div>
        </dl>
    </section>

    <section class="documentSection">
        <h2>Cihaz Bilgileri</h2>
        <dl class="documentFields">
            <div><dt>Marka / Model:</dt><dd><?= e((string) $device['marka_model']) ?></dd></div>
            <div><dt>Cihaz Seri No:</dt><dd><?= e((string) $device['seri_no']) ?></dd></div>
        </dl>
    </section>

    <section class="documentSection">
        <h2>Arıza Bilgileri</h2>
        <dl class="documentFields">
            <div><dt>Arızanın Tespit Tarihi:</dt><dd><?= e(format_date_tr((string) $device['ariza_tespit_tarihi'])) ?></dd></div>
            <div><dt>Arızanın Tanımı:</dt><dd><?= e((string) $device['ariza_tanimi']) ?></dd></div>
        </dl>
    </section>

    <section class="documentSection descriptionSection">
        <h2>Açıklama</h2>
        <div class="descriptionBox"><?= nl2br(e($description !== '' ? $description : '—')) ?></div>
    </section>

    <section class="signatureGrid">
        <div class="signatureBlock">
            <h3>Personel</h3>
            <p>Ad Soyad : <span></span></p>
            <p>İmza&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <span></span></p>
        </div>
        <div class="signatureBlock">
            <h3>IT Personeli</h3>
            <p>Ad Soyad : <span></span></p>
            <p>İmza&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <span></span></p>
        </div>
    </section>

    <footer class="documentFooter">
        <span>Talebi oluşturan: <?= e((string) $return['olusturan_adi']) ?></span>
        <span>Oluşturulma: <?= e(format_date_tr((string) $return['created_at'], 'd.m.Y H:i')) ?></span>
        <?php if ($institutionPhone !== '' || $institutionEmail !== ''): ?><span><?= e(trim($institutionPhone . ($institutionPhone !== '' && $institutionEmail !== '' ? ' · ' : '') . $institutionEmail)) ?></span><?php endif; ?>
    </footer>
</section>
<?php endforeach; ?>
</main>
<script>
(() => {
  const notice = document.querySelector('[data-document-notice]');
  if (!notice) return;
  const close = () => {
    notice.classList.add('isHiding');
    window.setTimeout(() => notice.remove(), 220);
  };
  notice.querySelector('[data-document-notice-close]')?.addEventListener('click', close);
  window.setTimeout(close, 6000);
})();
</script>
</body>
</html>
