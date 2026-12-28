<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/data.php';
require_once __DIR__ . '/config/logger.php';

if (!user_is_admin($currentUser)) {
    http_response_code(403);
    exit('Bu sayfayı görüntülemek için yönetici yetkisi gerekir.');
}

$activePage = 'sistem-loglari';
$pageTitle = 'Sistem Logları';
$pageCss = 'sistem-loglari.css';

$q = trim((string) ($_GET['q'] ?? ''));
$userFilter = trim((string) ($_GET['kullanici'] ?? ''));
$actionFilter = trim((string) ($_GET['islem'] ?? ''));
$recordFilter = trim((string) ($_GET['kayit'] ?? ''));
$resultFilter = trim((string) ($_GET['sonuc'] ?? ''));
$startDate = trim((string) ($_GET['baslangic'] ?? ''));
$endDate = trim((string) ($_GET['bitis'] ?? ''));
$page = max(1, (int) ($_GET['sayfa'] ?? 1));
$allowedPerPages = [10, 25, 50, 100];
$perPage = (int) ($_GET['limit'] ?? 25);
if (!in_array($perPage, $allowedPerPages, true)) {
    $perPage = 25;
}
$offset = 0;

$where = ['1=1'];
$params = [];
$addParam = static function (mixed $value) use (&$params): string {
    $params[] = $value;
    return '$' . count($params);
};

if ($q !== '') {
    $p = $addParam('%' . $q . '%');
    $where[] = "(sl.aciklama ILIKE {$p} OR sl.kayit_no ILIKE {$p} OR sl.islem_turu ILIKE {$p} OR COALESCE(p.ad_soyad, '') ILIKE {$p} OR COALESCE(p.eposta, '') ILIKE {$p})";
}
$userFilterId = filter_var($userFilter, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99999]]);
if ($userFilterId !== false) {
    $p = $addParam((string) $userFilterId);
    $where[] = "sl.kullanici_id = {$p}";
}
if ($actionFilter !== '') {
    $p = $addParam($actionFilter);
    $where[] = "sl.islem_turu = {$p}";
}
if ($recordFilter !== '') {
    $p = $addParam($recordFilter);
    $where[] = "sl.kayit_turu = {$p}";
}
if ($resultFilter === 'basarili' || $resultFilter === 'basarisiz') {
    $p = $addParam($resultFilter === 'basarili' ? 'true' : 'false');
    $where[] = "sl.basarili = {$p}::boolean";
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
    $p = $addParam($startDate);
    $where[] = "sl.created_at >= {$p}::date";
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
    $p = $addParam($endDate);
    $where[] = "sl.created_at < ({$p}::date + INTERVAL '1 day')";
}

$whereSql = implode(' AND ', $where);
$pageError = null;
$logs = [];
$total = 0;
$users = [];
$actions = [];
$todayCount = $failedCount = 0;

try {
    $dashboardStats = dashboard_stats($currentUser);
    $total = (int) db_value(
        'SELECT COUNT(*) FROM public.sistem_loglari sl LEFT JOIN public.profiles p ON p.id = sl.kullanici_id WHERE ' . $whereSql,
        $params
    );

    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $listParams = $params;
    $listParams[] = $perPage;
    $limitParam = '$' . count($listParams);
    $listParams[] = $offset;
    $offsetParam = '$' . count($listParams);

    $logs = db_all(
        'SELECT
            sl.id, sl.kullanici_id, sl.islem_turu, sl.kayit_turu, sl.kayit_id,
            sl.kayit_no, sl.aciklama, sl.eski_veri, sl.yeni_veri,
            host(sl.ip_adresi) AS ip_adresi, sl.user_agent, sl.basarili,
            sl.hata_mesaji, sl.created_at,
            COALESCE(p.ad_soyad, CASE WHEN sl.kullanici_id IS NULL THEN \'Sistem / Tanımsız\' ELSE \'Silinmiş kullanıcı\' END) AS kullanici_adi,
            p.eposta AS kullanici_eposta
         FROM public.sistem_loglari sl
         LEFT JOIN public.profiles p ON p.id = sl.kullanici_id
         WHERE ' . $whereSql . '
         ORDER BY sl.created_at DESC, sl.id DESC
         LIMIT ' . $limitParam . ' OFFSET ' . $offsetParam,
        $listParams
    );

    $users = db_all('SELECT id, ad_soyad, eposta FROM public.profiles ORDER BY ad_soyad');
    $actions = db_all('SELECT DISTINCT islem_turu FROM public.sistem_loglari ORDER BY islem_turu');
    $todayCount = (int) db_value('SELECT COUNT(*) FROM public.sistem_loglari WHERE created_at >= CURRENT_DATE');
    $failedCount = (int) db_value('SELECT COUNT(*) FROM public.sistem_loglari WHERE basarili = false AND created_at >= CURRENT_DATE - INTERVAL \'7 days\'');
} catch (Throwable $exception) {
    $dashboardStats = ['open_requests' => 0];
    $pageError = app_user_error_message($exception);
}

$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}

function log_page_url(int $targetPage): string
{
    $query = $_GET;
    $query['sayfa'] = $targetPage;
    return 'sistem-loglari.php?' . http_build_query($query);
}

function log_page_numbers(int $currentPage, int $totalPages): array
{
    $window = 2;
    $start = max(1, $currentPage - $window);
    $end = min($totalPages, $currentPage + $window);

    if ($currentPage <= 3) {
        $end = min($totalPages, 5);
    }
    if ($currentPage >= $totalPages - 2) {
        $start = max(1, $totalPages - 4);
    }

    return range($start, $end);
}

function log_json_for_attr(mixed $value): string
{
    if ($value === null || $value === '') {
        return '';
    }
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '';
}
?>
<!doctype html>
<html lang="tr">
<head><?php require __DIR__ . '/layout/components/head/head.php'; ?></head>
<body>
<div class="appShell">
    <?php require __DIR__ . '/layout/sidebar/sidebar.php'; ?>
    <main class="main">
        <?php require __DIR__ . '/layout/navbar/navbar.php'; ?>

        <div class="pageHead">
            <div>
                <div class="crumb">Yönetim · Denetim Kayıtları</div>
                <h1 class="pageTitle">Sistem Logları</h1>
                <p class="pageDesc">Giriş, çıkış, talep hareketleri, kullanıcı yetkileri ve sistem ayarları gibi tüm denetim kayıtlarını sayfalı şekilde izleyin.</p>
            </div>
        </div>

        <div class="content logContent">
            <?php if ($pageError !== null): ?>
                <div class="alert alertError"><?= e($pageError) ?></div>
            <?php endif; ?>

            <div class="logSummary">
                <div class="logSummaryItem"><span><?= icon('activity', 19) ?></span><div><b><?= $todayCount ?></b><small>Bugünkü işlem</small></div></div>
                <div class="logSummaryItem"><span><?= icon('list', 19) ?></span><div><b><?= $total ?></b><small>Filtrelenen kayıt</small></div></div>
                <div class="logSummaryItem isDanger"><span><?= icon('close', 19) ?></span><div><b><?= $failedCount ?></b><small>Son 7 gün başarısız</small></div></div>
            </div>

            <section class="logCard">
                <form class="logFilters" method="get">
                    <label class="logSearch"><?= icon('search', 16) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Talep no, açıklama veya kullanıcı ara…"></label>
                    <select class="select" name="kullanici">
                        <option value="">Tüm kullanıcılar</option>
                        <?php foreach ($users as $user): ?><option value="<?= e((string) $user['id']) ?>" <?= $userFilter === (string) $user['id'] ? 'selected' : '' ?>><?= e((string) $user['ad_soyad']) ?></option><?php endforeach; ?>
                    </select>
                    <select class="select" name="islem">
                        <option value="">Tüm işlemler</option>
                        <?php foreach ($actions as $action): $value = (string) ($action['islem_turu'] ?? ''); ?><option value="<?= e($value) ?>" <?= $actionFilter === $value ? 'selected' : '' ?>><?= e(system_log_action_label($value)) ?></option><?php endforeach; ?>
                    </select>
                    <select class="select" name="kayit">
                        <option value="">Tüm kayıt türleri</option>
                        <?php foreach (['transfer' => 'Transfer', 'ariza' => 'Arıza', 'kullanici' => 'Kullanıcı', 'ayar' => 'Ayar', 'oturum' => 'Oturum', 'kargo' => 'Kargo', 'tamir' => 'Tamir'] as $value => $label): ?><option value="<?= $value ?>" <?= $recordFilter === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                    </select>
                    <select class="select" name="sonuc"><option value="">Tüm sonuçlar</option><option value="basarili" <?= $resultFilter === 'basarili' ? 'selected' : '' ?>>Başarılı</option><option value="basarisiz" <?= $resultFilter === 'basarisiz' ? 'selected' : '' ?>>Başarısız</option></select>
                    <select class="select" name="limit" title="Sayfa başına kayıt">
                        <?php foreach ($allowedPerPages as $limitOption): ?>
                            <option value="<?= $limitOption ?>" <?= $perPage === $limitOption ? 'selected' : '' ?>><?= $limitOption ?> kayıt</option>
                        <?php endforeach; ?>
                    </select>
                    <label class="dateFilter"><span>Başlangıç</span><input class="input" type="date" name="baslangic" value="<?= e($startDate) ?>"></label>
                    <label class="dateFilter"><span>Bitiş</span><input class="input" type="date" name="bitis" value="<?= e($endDate) ?>"></label>
                    <button class="btn btnPrimary" type="submit"><?= icon('search', 15) ?> Filtrele</button>
                    <a class="btn btnDefault" href="sistem-loglari.php">Temizle</a>
                </form>

                <div class="logTableWrap">
                    <table class="logTable">
                        <thead><tr><th>Tarih</th><th>Kullanıcı</th><th>İşlem</th><th>Kayıt</th><th>Açıklama</th><th>IP</th><th>Sonuç</th><th>Detay</th></tr></thead>
                        <tbody>
                        <?php foreach ($logs as $log): ?>
                            <?php
                                $successful = ($log['basarili'] ?? 'f') === 't';
                                $oldJson = log_json_for_attr($log['eski_veri'] ?? null);
                                $newJson = log_json_for_attr($log['yeni_veri'] ?? null);
                            ?>
                            <tr>
                                <td data-label="Tarih"><div class="logDate"><b><?= e(format_date_tr((string) $log['created_at'], 'd.m.Y')) ?></b><span><?= e(format_date_tr((string) $log['created_at'], 'H:i:s')) ?></span></div></td>
                                <td data-label="Kullanıcı"><div class="logUser"><span class="logAvatar"><?= e(initials((string) $log['kullanici_adi'])) ?></span><div><b><?= e((string) $log['kullanici_adi']) ?></b><span><?= e((string) ($log['kullanici_eposta'] ?? '—')) ?></span></div></div></td>
                                <td data-label="İşlem"><span class="actionBadge"><?= e(system_log_action_label((string) $log['islem_turu'])) ?></span></td>
                                <td data-label="Kayıt"><div class="recordCell"><b><?= e(system_log_record_label($log['kayit_turu'] ?? null)) ?></b><span><?= e((string) ($log['kayit_no'] ?: '—')) ?></span></div></td>
                                <td data-label="Açıklama"><div class="descriptionCell"><?= e((string) $log['aciklama']) ?><?php if (!$successful && !empty($log['hata_mesaji'])): ?><small><?= e((string) $log['hata_mesaji']) ?></small><?php endif; ?></div></td>
                                <td data-label="IP"><span class="ipText"><?= e((string) ($log['ip_adresi'] ?: '—')) ?></span></td>
                                <td data-label="Sonuç"><span class="resultBadge <?= $successful ? 'isSuccess' : 'isFailed' ?>"><?= $successful ? 'Başarılı' : 'Başarısız' ?></span></td>
                                <td data-label="Detay">
                                    <button
                                        class="detailButton"
                                        type="button"
                                        data-log-detail
                                        data-log-title="<?= e(system_log_action_label((string) $log['islem_turu'])) ?>"
                                        data-log-description="<?= e((string) $log['aciklama']) ?>"
                                        data-log-old='<?= e($oldJson) ?>'
                                        data-log-new='<?= e($newJson) ?>'
                                        data-log-agent="<?= e((string) ($log['user_agent'] ?? '')) ?>"
                                        data-log-error="<?= e((string) ($log['hata_mesaji'] ?? '')) ?>"
                                    ><?= icon('eye', 16) ?> Gör</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($logs === []): ?><tr><td class="logEmpty" colspan="8">Seçilen filtrelere uygun log kaydı bulunamadı.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($totalPages > 1): ?>
                <nav class="pagination" aria-label="Log sayfaları">
                    <span class="paginationInfo"><?= $total ?> kayıt · Sayfa <?= $page ?> / <?= $totalPages ?></span>
                    <div class="paginationPages">
                        <a class="pageButton <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= $page <= 1 ? '#' : e(log_page_url(1)) ?>">İlk</a>
                        <a class="pageButton <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= $page <= 1 ? '#' : e(log_page_url($page - 1)) ?>">Önceki</a>
                        <?php foreach (log_page_numbers($page, $totalPages) as $pageNumber): ?>
                            <a class="pageButton <?= $pageNumber === $page ? 'isCurrent' : '' ?>" href="<?= e(log_page_url($pageNumber)) ?>"><?= $pageNumber ?></a>
                        <?php endforeach; ?>
                        <a class="pageButton <?= $page >= $totalPages ? 'disabled' : '' ?>" href="<?= $page >= $totalPages ? '#' : e(log_page_url($page + 1)) ?>">Sonraki</a>
                        <a class="pageButton <?= $page >= $totalPages ? 'disabled' : '' ?>" href="<?= $page >= $totalPages ? '#' : e(log_page_url($totalPages)) ?>">Son</a>
                    </div>
                </nav>
                <?php else: ?>
                <div class="pagination"><span class="paginationInfo"><?= $total ?> kayıt</span></div>
                <?php endif; ?>
            </section>
        </div>

        <div class="modal" id="log-detail" role="dialog" aria-modal="true" aria-labelledby="log-detail-title">
            <div class="modalCard logModalCard">
                <div class="modalHead"><div><h3 id="log-detail-title" data-log-modal-title>Log Detayı</h3><span class="modalSub" data-log-modal-description></span></div><button class="modalClose" type="button" data-modal-close aria-label="Kapat"><?= icon('close', 20) ?></button></div>
                <div class="modalBody logModalBody">
                    <section class="logChangesSection">
                        <h4>Değiştirilen Alanlar</h4>
                        <div class="logChanges" data-log-modal-changes>
                            <div class="logNoChanges">Değişiklik bilgisi bulunmuyor.</div>
                        </div>
                    </section>
                    <section class="logMetaSection"><h4>Teknik Bilgi</h4><div><b>Tarayıcı / İstemci</b><span data-log-modal-agent>—</span></div><div data-log-error-row hidden><b>Hata</b><span data-log-modal-error>—</span></div></section>
                </div>
            </div>
        </div>
    </main>
</div>
<div class="overlay" data-overlay></div>
<script src="assets/js/sistem-loglari.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
