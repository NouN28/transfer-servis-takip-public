<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/data.php';

$activePage = 'talepler';
$pageTitle = 'Transfer Talepleri';
$pageCss = 'talepler.css';
$initialTab = ($_GET['tab'] ?? 'transfer') === 'return' ? 'return' : 'transfer';
$allowedStatuses = ['aksiyon_bekliyor', 'kargoya_bekliyor', 'beklemede', 'onaylandi', 'yolda', 'teslim', 'reddedildi'];
$requestedStatus = trim((string) ($_GET['status'] ?? ''));
$initialStatus = in_array($requestedStatus, $allowedStatuses, true) ? $requestedStatus : '';
$initialSearch = mb_substr(trim((string) ($_GET['search'] ?? '')), 0, 120, 'UTF-8');
$initialCity = mb_substr(trim((string) ($_GET['city'] ?? '')), 0, 120, 'UTF-8');
$requestedPage = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;
$requestedDetailType = $initialTab;
$requestedDetailId = trim((string) ($_GET['detail'] ?? ''));
if (!preg_match('/^[0-9a-fA-F-]{36}$/', $requestedDetailId)) {
    $requestedDetailId = '';
}
$initialDetailUrl = $requestedDetailId !== ''
    ? 'assets/fetch/talep-detay.php?type=' . rawurlencode($requestedDetailType) . '&id=' . rawurlencode($requestedDetailId)
    : '';
$flash = flash_pull();

try {
    $dashboardStats = dashboard_stats($currentUser);
    $transferPage = transfer_requests_page(
        $currentUser,
        $initialSearch,
        $initialCity,
        $initialStatus,
        $initialTab === 'transfer' ? $requestedPage : 1,
        $perPage
    );
    $returnPage = return_requests_page(
        $currentUser,
        $initialSearch,
        $initialCity,
        $initialStatus,
        $initialTab === 'return' ? $requestedPage : 1,
        $perPage
    );
    $requests = $transferPage['items'];
    $returns = $returnPage['items'];
    $formCities = available_cities_for_user($currentUser);
    $filterCities = request_filter_cities($currentUser);
    $pageError = null;
} catch (Throwable $exception) {
    $dashboardStats = [
        'open_requests' => 0,
        'approved_requests' => 0,
        'on_road_requests' => 0,
        'completed_requests' => 0,
        'total_requests' => 0,
        'pending_total' => 0,
        'photo_review_requests' => 0,
        'photo_revision_requests' => 0,
        'shipping_waiting' => 0,
    ];
    $emptyPage = ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'per_page' => $perPage];
    $transferPage = $returnPage = $emptyPage;
    $requests = $returns = $formCities = $filterCities = [];
    $pageError = app_user_error_message($exception);
}

$cities = array_values(array_filter(array_map(
    static fn(array $row): string => (string) ($row['ad'] ?? ''),
    $filterCities
)));
$today = (new DateTimeImmutable('today'))->format('Y-m-d');
$isAdmin = user_is_admin($currentUser);
$currentPageResult = $initialTab === 'return' ? $returnPage : $transferPage;

function request_list_url(
    string $tab,
    int $page,
    string $search,
    string $city,
    string $status
): string {
    $query = ['tab' => $tab, 'page' => max(1, $page)];
    if ($search !== '') {
        $query['search'] = $search;
    }
    if ($city !== '') {
        $query['city'] = $city;
    }
    if ($status !== '') {
        $query['status'] = $status;
    }
    return 'talepler.php?' . http_build_query($query);
}
?>
<!doctype html>
<html lang="tr">
<head><?php require __DIR__ . '/layout/components/head/head.php'; ?></head>
<body data-server-paging="1" data-initial-tab="<?= e($initialTab) ?>" data-initial-status="<?= e($initialStatus) ?>" data-initial-search="<?= e($initialSearch) ?>" data-initial-city="<?= e($initialCity) ?>" data-initial-detail-url="<?= e($initialDetailUrl) ?>">
<?php if ($flash !== null): ?>
  <div class="toastNotification <?= ($flash['type'] ?? '') === 'success' ? 'toastSuccess' : 'toastError' ?>" data-flash-message role="alert" aria-live="assertive">
    <span class="toastIcon"><?= ($flash['type'] ?? '') === 'success' ? icon('check', 19) : icon('close', 19) ?></span>
    <div class="toastBody">
      <b><?= ($flash['type'] ?? '') === 'success' ? 'İşlem başarılı' : 'İşlem tamamlanamadı' ?></b>
      <span><?= e((string) ($flash['message'] ?? '')) ?></span>
    </div>
    <button class="toastClose" type="button" data-flash-close aria-label="Bildirimi kapat"><?= icon('close', 17) ?></button>
  </div>
<?php endif; ?>
<div class="appShell">
<?php require __DIR__ . '/layout/sidebar/sidebar.php'; ?>
<main class="main">
<?php require __DIR__ . '/layout/navbar/navbar.php'; ?>
<div class="pageHead">
  <div>
    <div class="crumb">Operasyon · Transfer Talepleri</div>
    <h1 class="pageTitle">Transfer Talepleri</h1>
    <p class="pageDesc">İller arası malzeme transfer ve arıza taleplerini görüntüleyin, oluşturun ve takip edin.</p>
  </div>
  <div class="pageActions">
    <?php if ($isAdmin): ?>
      <a class="btn btnDefault" href="assets/fetch/disari-aktar.php"><?= icon('download',16) ?> Dışa Aktar</a>
    <?php endif; ?>
    <button class="btn btnPrimary" type="button" data-modal-open="new-transfer"><?= icon('plus',16) ?> Yeni Transfer Talebi</button>
    <button class="btn btnLight" type="button" data-modal-open="new-return"><?= icon('file',16) ?> Yeni Arıza Talebi</button>
  </div>
</div>
<div class="content">
  <?php if ($pageError !== null): ?>
    <div class="alert alertError"><?= e($pageError) ?></div>
  <?php endif; ?>
  <div class="kpiGrid">
    <div class="kpi"><div class="kpiLabel"><span class="kpiIco"><?= icon('clipboard',15) ?></span>Açık Transferler</div><div class="kpiVal"><?= $dashboardStats['open_requests'] ?></div><div class="kpiTrend">Toplam <?= $dashboardStats['total_requests'] ?> transfer talebi</div></div>
    <div class="kpi warn"><div class="kpiLabel"><span class="kpiIco"><?= icon('clock',15) ?></span>Bekleyen İşlemler</div><div class="kpiVal"><?= $dashboardStats['pending_total'] ?></div><div class="kpiTrend">Transfer, arıza ve fotoğraf incelemeleri</div></div>
    <div class="kpi info"><div class="kpiLabel"><span class="kpiIco"><?= icon('truck',15) ?></span>Yolda</div><div class="kpiVal"><?= $dashboardStats['on_road_requests'] ?></div><div class="kpiTrend">Teslim süreci devam ediyor</div></div>
    <div class="kpi"><div class="kpiLabel"><span class="kpiIco"><?= icon('check',15) ?></span>Tamamlanan</div><div class="kpiVal"><?= $dashboardStats['completed_requests'] ?></div><div class="kpiTrend">Teslim alınan talepler</div></div>
  </div>

  <div class="card">
    <form class="toolbar requestFilterToolbar" method="get" data-request-filter-form>
      <input type="hidden" name="tab" value="<?= e($initialTab) ?>">
      <div class="field"><span class="fieldLabel">Tür</span><div class="typeSwitch"><a class="typeBtn <?= $initialTab === 'transfer' ? 'on' : '' ?>" href="<?= e(request_list_url('transfer', 1, $initialSearch, $initialCity, $initialStatus)) ?>">Transfer Talepleri</a><a class="typeBtn <?= $initialTab === 'return' ? 'on' : '' ?>" href="<?= e(request_list_url('return', 1, $initialSearch, $initialCity, $initialStatus)) ?>">Arıza Talepleri</a></div></div>
      <label class="field"><span class="fieldLabel">Arama</span><input class="input" type="search" name="search" value="<?= e($initialSearch) ?>" placeholder="Talep no, ürün, cihaz veya il ara…"></label>
      <label class="field"><span class="fieldLabel">İl</span><select class="select" name="city"><option value="">Tüm İller</option><?php foreach($cities as $city): ?><option value="<?= e((string) $city) ?>" <?= $initialCity === (string) $city ? 'selected' : '' ?>><?= e((string) $city) ?></option><?php endforeach; ?></select></label>
      <label class="field"><span class="fieldLabel">Durum</span><select class="select" name="status"><option value="">Tüm Durumlar</option><option value="aksiyon_bekliyor" <?= $initialStatus === 'aksiyon_bekliyor' ? 'selected' : '' ?>>Onay / Düzeltme Bekleyenler</option><option value="kargoya_bekliyor" <?= $initialStatus === 'kargoya_bekliyor' ? 'selected' : '' ?>>Kargoya Verilecekler</option><option value="beklemede" <?= $initialStatus === 'beklemede' ? 'selected' : '' ?>>Onay Bekliyor</option><option value="onaylandi" <?= $initialStatus === 'onaylandi' ? 'selected' : '' ?>>Onaylandı</option><option value="yolda" <?= $initialStatus === 'yolda' ? 'selected' : '' ?>>Yolda</option><option value="teslim" <?= $initialStatus === 'teslim' ? 'selected' : '' ?>>Teslim Edildi</option><option value="reddedildi" <?= $initialStatus === 'reddedildi' ? 'selected' : '' ?>>Reddedildi</option></select></label>
      <div class="requestFilterActions"><a class="btn btnDefault btnCompact" href="talepler.php?tab=<?= e($initialTab) ?>">Temizle</a></div>
      <div class="grow"></div><span class="chip">Toplam: <b data-result-count><?= (int) $currentPageResult['total'] ?></b></span>
    </form>

    <div data-transfer-table <?= $initialTab !== 'transfer' ? 'hidden' : '' ?>>
      <div class="tableWrap"><table class="table"><thead><tr><th>Transfer No</th><th>Talep Eden</th><th>Malzeme</th><th>Adet</th><th>Sahip Konum</th><th>Durum</th><th>İlerleme</th><th>Tarih</th><th>İşlem</th></tr></thead><tbody>
      <?php foreach($requests as $request): ?>
        <?php $isPendingAction = (string) $request['status'] === 'beklemede' || ((string) $request['status'] === 'onaylandi' && in_array((string) ($request['sevk_foto_durumu'] ?? ''), ['onay_bekliyor', 'duzeltme_gerekli'], true)); ?>
        <tr data-request-row data-table-type="transfer" data-status="<?= e((string) $request['status']) ?>" data-pending="<?= $isPendingAction ? '1' : '0' ?>" data-city="<?= e((string) $request['from']) ?>" data-owner="<?= e((string) $request['owner']) ?>">
          <td class="tno" data-label="Transfer No"><button class="tableNumberLink" type="button" data-modal-open="detail" data-detail-url="assets/fetch/talep-detay.php?type=transfer&amp;id=<?= e((string) $request['id']) ?>"><?= e((string) $request['no']) ?></button></td>
          <td class="whoCell" data-label="Talep Eden"><b><?= e((string) $request['from']) ?></b><span>Talep eden: <?= e((string) $request['person']) ?></span></td>
          <td data-label="Malzeme"><?= e((string) $request['material']) ?></td><td class="qty" data-label="Adet"><?= (int) $request['qty'] ?></td>
          <td data-label="Sahip Konum"><?= e((string) $request['owner']) ?></td><td data-label="Durum"><div class="statusStack"><?= status_badge((string) $request['status']) ?><?php if ((string) $request['status'] === 'onaylandi'): ?><?= shipment_photo_status_badge((string) ($request['sevk_foto_durumu'] ?? 'bekleniyor')) ?><?php endif; ?></div></td>
          <td data-label="İlerleme"><?= progress_flow((string) $request['status']) ?></td><td class="mono" data-label="Tarih"><?= e((string) $request['date']) ?></td>
          <td data-label="İşlem"><div class="tableActions"><button class="iconBtn" type="button" data-modal-open="detail" data-detail-url="assets/fetch/talep-detay.php?type=transfer&amp;id=<?= e((string) $request['id']) ?>" title="Detayı görüntüle"><?= icon('eye',15) ?></button><?php if (($isAdmin && (string) $request['status'] !== 'beklemede') || (!$isAdmin && (string) $request['status'] === 'beklemede')): ?><button class="iconBtn editIconBtn" type="button" data-edit-url="assets/fetch/talep-duzenle.php?type=transfer&amp;id=<?= e((string) $request['id']) ?>" title="Talebi düzenle"><?= icon('edit',15) ?></button><?php endif; ?></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($requests === []): ?><tr><td colspan="9" class="emptyCell">Görüntülenecek transfer talebi bulunmuyor.</td></tr><?php endif; ?>
      </tbody></table></div>
      <div class="tableFoot requestTableFoot"><span class="legend"><b>İlerleme:</b><span class="flow"><i class="flowSeg flow-ok"></i></span>Tamamlandı <span class="flow"><i class="flowSeg flow-active"></i></span>Aktif <span class="flow"><i class="flowSeg"></i></span>Bekliyor <span class="flow"><i class="flowSeg flow-red"></i></span>Reddedildi</span><span>Toplam <b><?= (int) $transferPage['total'] ?></b> kayıttan <?= count($requests) ?> tanesi gösteriliyor</span></div>
      <?php if ((int) $transferPage['pages'] > 1): ?><nav class="requestPagination" aria-label="Transfer sayfaları"><a class="pageButton <?= (int) $transferPage['page'] <= 1 ? 'disabled' : '' ?>" href="<?= (int) $transferPage['page'] <= 1 ? '#' : e(request_list_url('transfer', (int) $transferPage['page'] - 1, $initialSearch, $initialCity, $initialStatus)) ?>">Önceki</a><span>Sayfa <?= (int) $transferPage['page'] ?> / <?= (int) $transferPage['pages'] ?></span><a class="pageButton <?= (int) $transferPage['page'] >= (int) $transferPage['pages'] ? 'disabled' : '' ?>" href="<?= (int) $transferPage['page'] >= (int) $transferPage['pages'] ? '#' : e(request_list_url('transfer', (int) $transferPage['page'] + 1, $initialSearch, $initialCity, $initialStatus)) ?>">Sonraki</a></nav><?php endif; ?>
    </div>

    <div data-return-table <?= $initialTab !== 'return' ? 'hidden' : '' ?>>
      <div class="tableWrap"><table class="table" style="min-width:760px"><thead><tr><th>Arıza No</th><th>İl</th><th>Cihaz</th><th>Oluşturan</th><th>Durum</th><th>Tarih</th><th>İşlem</th></tr></thead><tbody>
      <?php foreach($returns as $return): ?>
        <?php $isReturnPendingAction = (string) $return['status'] === 'beklemede' || ((string) $return['status'] === 'onaylandi' && in_array((string) ($return['sevk_foto_durumu'] ?? ''), ['onay_bekliyor', 'duzeltme_gerekli'], true)); ?>
        <tr data-request-row data-table-type="return" data-status="<?= e((string) $return['status']) ?>" data-pending="<?= $isReturnPendingAction ? '1' : '0' ?>" data-city="<?= e((string) $return['city']) ?>" data-owner="İstanbul">
          <td class="tno" data-label="Arıza No"><button class="tableNumberLink" type="button" data-modal-open="detail" data-detail-url="assets/fetch/talep-detay.php?type=return&amp;id=<?= e((string) $return['id']) ?>"><?= e((string) $return['no']) ?></button></td><td data-label="İl"><?= e((string) $return['city']) ?></td>
          <td class="qty" data-label="Cihaz"><?= (int) $return['devices'] ?> cihaz</td><td data-label="Oluşturan"><?= e((string) $return['creator']) ?></td>
          <td data-label="Durum"><div class="statusStack"><?php if ((string) $return['status'] === 'teslim' && (string) ($return['servis_asamasi'] ?? 'bekliyor') !== 'bekliyor'): ?><?= status_badge((string) $return['status']) ?><span class="st stInfo"><?= e(service_status_label((string) $return['servis_asamasi'])) ?></span><?php else: ?><?= status_badge((string) $return['status']) ?><?php endif; ?><?php if ((string) $return['status'] === 'onaylandi'): ?><?= shipment_photo_status_badge((string) ($return['sevk_foto_durumu'] ?? 'bekleniyor')) ?><?php endif; ?></div></td><td class="mono" data-label="Tarih"><?= e((string) $return['date']) ?></td>
          <td data-label="İşlem"><div class="tableActions"><button class="iconBtn" type="button" data-modal-open="detail" data-detail-url="assets/fetch/talep-detay.php?type=return&amp;id=<?= e((string) $return['id']) ?>" title="Detayı görüntüle"><?= icon('eye',15) ?></button><?php if (($isAdmin && (string) $return['status'] === 'onaylandi') || (!$isAdmin && (string) $return['status'] === 'beklemede')): ?><button class="iconBtn editIconBtn" type="button" data-edit-url="assets/fetch/talep-duzenle.php?type=return&amp;id=<?= e((string) $return['id']) ?>" title="Arıza talebini düzenle"><?= icon('edit',15) ?></button><?php endif; ?><a class="iconBtn" href="ariza-tutanagi.php?iade_id=<?= e((string) $return['id']) ?>" title="Arıza tutanaklarını aç"><?= icon('printer',15) ?></a></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($returns === []): ?><tr><td colspan="7" class="emptyCell">Görüntülenecek arıza talebi bulunmuyor.</td></tr><?php endif; ?>
      </tbody></table></div>
      <div class="tableFoot requestTableFoot">Toplam <b><?= (int) $returnPage['total'] ?></b> kayıttan <?= count($returns) ?> tanesi gösteriliyor</div>
      <?php if ((int) $returnPage['pages'] > 1): ?><nav class="requestPagination" aria-label="Arıza sayfaları"><a class="pageButton <?= (int) $returnPage['page'] <= 1 ? 'disabled' : '' ?>" href="<?= (int) $returnPage['page'] <= 1 ? '#' : e(request_list_url('return', (int) $returnPage['page'] - 1, $initialSearch, $initialCity, $initialStatus)) ?>">Önceki</a><span>Sayfa <?= (int) $returnPage['page'] ?> / <?= (int) $returnPage['pages'] ?></span><a class="pageButton <?= (int) $returnPage['page'] >= (int) $returnPage['pages'] ? 'disabled' : '' ?>" href="<?= (int) $returnPage['page'] >= (int) $returnPage['pages'] ? '#' : e(request_list_url('return', (int) $returnPage['page'] + 1, $initialSearch, $initialCity, $initialStatus)) ?>">Sonraki</a></nav><?php endif; ?>
    </div>
  </div>
</div>

<div class="modal" id="new-transfer" role="dialog" aria-modal="true" aria-labelledby="new-transfer-title">
  <div class="modalCard modalCardForm">
    <div class="modalHead"><div><h3 id="new-transfer-title">Yeni Transfer Talebi</h3><p><?= $isAdmin ? 'Talep eden ve gönderecek ili seçin; kayıt doğrudan onaylanır.' : 'Malzeme ihtiyacınızı ilgili il adına oluşturun.' ?></p></div><button class="modalClose" type="button" data-modal-close aria-label="Kapat"><?= icon('close',20) ?></button></div>
    <form method="post" action="assets/ajax/talep-olustur.php">
      <div class="modalBody formGrid">
        <?= csrf_field() ?>
        <label class="field formFull"><span class="fieldLabel">Talep Eden İl *</span><select class="select" name="talep_eden_il_id" required><option value="">İl seçiniz</option><?php foreach ($formCities as $city): ?><option value="<?= (int) $city['id'] ?>"><?= e((string) $city['ad']) ?></option><?php endforeach; ?></select></label>
        <?php if ($isAdmin): ?>
          <label class="field formFull">
            <span class="fieldLabel">Transferi Gönderecek İl *</span>
            <select class="select" name="sahip_il_id" required>
              <option value="">Gönderecek ili seçiniz</option>
              <?php foreach ($formCities as $city): ?>
                <option value="<?= (int) $city['id'] ?>"><?= e((string) $city['ad']) ?></option>
              <?php endforeach; ?>
            </select>
            <small>Admin tarafından oluşturulan talep doğrudan onaylanır ve seçilen ilin sevk ekranına düşer.</small>
          </label>
        <?php endif; ?>
        <label class="field"><span class="fieldLabel">Malzeme *</span><input class="input" name="malzeme" maxlength="50" placeholder="Örn. OTDR Cihazı" required></label>
        <label class="field"><span class="fieldLabel">Adet *</span><input class="input" type="number" name="adet" min="1" max="100000" value="1" required></label>
        <label class="field formFull"><span class="fieldLabel">Talep Sebebi *</span><textarea class="textarea" name="sebep" maxlength="200" rows="4" placeholder="Eksik malzemenin gerekçesini ve aciliyet durumunu açıklayın…" required></textarea><small>Talebin değerlendirilebilmesi için sebep zorunludur.</small></label>
      </div>
      <div class="modalActions"><button class="btn btnDefault" type="button" data-modal-close>Vazgeç</button><button class="btn btnPrimary" type="submit"><?= icon('plus',16) ?> <?= $isAdmin ? 'Onaylı Transfer Oluştur' : 'Transfer Talebini Gönder' ?></button></div>
    </form>
  </div>
</div>

<div class="modal" id="new-return" role="dialog" aria-modal="true" aria-labelledby="new-return-title">
  <div class="modalCard modalCardWide">
    <div class="modalHead"><div><h3 id="new-return-title">Yeni Arıza Talebi</h3><p>Her cihaz için bilgiler dijital doldurulur; kayıt sonunda cihaz başına bir A4 tutanak hazırlanır.</p></div><button class="modalClose" type="button" data-modal-close aria-label="Kapat"><?= icon('close',20) ?></button></div>
    <form method="post" action="assets/ajax/iade-olustur.php" data-return-form>
      <div class="modalBody returnModalBody">
        <?= csrf_field() ?>
        <div class="formGrid returnSummaryGrid">
          <label class="field"><span class="fieldLabel">İl *</span><select class="select" name="il_id" required><option value="">İl seçiniz</option><?php foreach ($formCities as $city): ?><option value="<?= (int) $city['id'] ?>"><?= e((string) $city['ad']) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span class="fieldLabel">Genel Açıklama</span><input class="input" name="aciklama" maxlength="300" placeholder="Tüm cihazlar için ortak not (en fazla 300 karakter)"></label>
        </div>

        <div class="deviceNavigator" aria-label="Cihazlar arası gezinme">
          <div class="deviceCounter">Cihaz <b data-device-current>1</b> / <b data-device-total>1</b></div>
          <div class="deviceNavigatorActions">
            <button class="btn btnDefault btnCompact" type="button" data-device-prev disabled>Önceki</button>
            <button class="btn btnDefault btnCompact" type="button" data-device-next disabled>Sonraki</button>
            <button class="btn btnLight btnCompact" type="button" data-device-add><?= icon('plus',15) ?> Cihaz Ekle</button>
            <button class="btn btnDangerSoft btnCompact" type="button" data-device-remove-current disabled><?= icon('close',15) ?> Bu Cihazı Sil</button>
          </div>
        </div>

        <div class="deviceList" data-device-list>
          <section class="deviceCard is-active" data-device-card>
            <div class="deviceHead"><div><b>Cihaz <span data-device-number>1</span></b><span>Personel, cihaz ve arıza bilgileri</span></div></div>
            <div class="deviceFields deviceGrid">
              <div class="formSectionTitle formFull">Personel Bilgileri</div>
              <label class="field"><span class="fieldLabel">Ad Soyad *</span><input class="input" name="cihazlar[0][ad_soyad]" maxlength="50" required></label>
              <label class="field"><span class="fieldLabel">Sicil No *</span><input class="input" name="cihazlar[0][sicil_no]" maxlength="20" required></label>
              <label class="field"><span class="fieldLabel">Departman *</span><input class="input" name="cihazlar[0][departman]" maxlength="30" required></label>
              <label class="field"><span class="fieldLabel">Tarih *</span><input class="input" type="date" name="cihazlar[0][tarih]" value="<?= e($today) ?>" readonly required></label>
              <div class="formSectionTitle formFull">Cihaz ve Arıza Bilgileri</div>
              <label class="field"><span class="fieldLabel">Marka / Model *</span><input class="input" name="cihazlar[0][marka_model]" maxlength="50" required></label>
              <label class="field"><span class="fieldLabel">Cihaz Seri No *</span><input class="input" name="cihazlar[0][seri_no]" maxlength="20" required></label>
              <label class="field"><span class="fieldLabel">Arıza Tespit Tarihi *</span><input class="input" type="date" name="cihazlar[0][ariza_tespit_tarihi]" max="<?= e($today) ?>" required></label>
              <label class="field"><span class="fieldLabel">Arıza Tanımı *</span><input class="input" name="cihazlar[0][ariza_tanimi]" maxlength="50" required></label>
              <label class="field formFull"><span class="fieldLabel">Açıklama</span><textarea class="textarea" name="cihazlar[0][aciklama]" rows="2" maxlength="300" placeholder="En fazla 300 karakter"></textarea></label>
            </div>
          </section>
        </div>
      </div>
      <div class="modalActions"><button class="btn btnDefault" type="button" data-modal-close>Vazgeç</button><button class="btn btnPrimary" type="submit"><?= icon('printer',16) ?> Kaydet ve Tutanakları Aç</button></div>
    </form>
  </div>
</div>

<div class="modal" id="detail" role="dialog" aria-modal="true" aria-labelledby="detail-title"><div class="modalCard modalCardWide"><div class="modalHead"><h3 id="detail-title">Talep Detayı</h3><button class="modalClose" type="button" data-modal-close aria-label="Kapat"><?= icon('close',20) ?></button></div><div class="modalBody" data-detail-body><div class="detailLoading">Talep bilgileri yükleniyor…</div></div></div></div>
<div class="modal" id="edit-request" role="dialog" aria-modal="true" aria-labelledby="edit-request-title"><div class="modalCard modalCardWide editModalCard"><div class="modalHead"><div><h3 id="edit-request-title">Talebi Düzenle</h3><p>Değişiklikler eski ve yeni değerleriyle sistem loglarına kaydedilir.</p></div><button class="modalClose" type="button" data-modal-close aria-label="Kapat"><?= icon('close',20) ?></button></div><div class="modalBody editModalBody" data-edit-body><div class="detailLoading">Düzenleme formu yükleniyor…</div></div></div></div>
</main></div>
<div class="overlay" data-overlay></div>
<script src="assets/js/app.js"></script>
</body>
</html>
