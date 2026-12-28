<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/data.php';

$activePage = 'dashboard';
$pageTitle = 'Genel Bakış';
$pageCss = 'dashboard.css';

try {
    $dashboardStats = dashboard_stats($currentUser);
    $pendingItems = pending_approval_items($currentUser, 5);
    $onRoadRequests = on_road_items($currentUser, 5);
    $movements = recent_movements($currentUser, 4);
    $oldestItems = user_is_admin($currentUser) ? pending_items($currentUser, 4) : [];
    $shippingWaitingItems = user_is_admin($currentUser) ? [] : shipping_waiting_items($currentUser, 5);
    $pageError = null;
} catch (Throwable $exception) {
    $dashboardStats = [
        'open_requests' => 0,
        'pending_requests' => 0,
        'approved_requests' => 0,
        'on_road_requests' => 0,
        'completed_requests' => 0,
        'total_requests' => 0,
        'pending_returns' => 0,
        'total_returns' => 0,
        'photo_review_requests' => 0,
        'photo_revision_requests' => 0,
        'pending_total' => 0,
        'shipping_waiting' => 0,
        'transfer_shipping_waiting' => 0,
        'return_shipping_waiting' => 0,
    ];
    $pendingItems = $onRoadRequests = $movements = $oldestItems = $shippingWaitingItems = [];
    $pageError = app_user_error_message($exception);
}

$pendingTargetTab = (($dashboardStats['transfer_pending_total'] ?? 0) === 0 && ($dashboardStats['return_pending_total'] ?? 0) > 0) ? 'return' : 'transfer';
$pendingTargetUrl = 'talepler.php?tab=' . $pendingTargetTab . '&status=aksiyon_bekliyor';
$onRoadTargetTab = (($dashboardStats['transfer_on_road_requests'] ?? 0) === 0 && ($dashboardStats['return_on_road_requests'] ?? 0) > 0) ? 'return' : 'transfer';
$onRoadTargetUrl = 'talepler.php?tab=' . $onRoadTargetTab . '&status=yolda';
$transferPhotoReviewCount = max(0, (int) ($dashboardStats['photo_review_requests'] ?? 0) - (int) ($dashboardStats['return_photo_review_requests'] ?? 0));
$photoTargetTab = ($transferPhotoReviewCount === 0 && (int) ($dashboardStats['return_photo_review_requests'] ?? 0) > 0) ? 'return' : 'transfer';
$photoTargetUrl = 'talepler.php?tab=' . $photoTargetTab . '&status=aksiyon_bekliyor';
$shippingTargetTab = ((int) ($dashboardStats['transfer_shipping_waiting'] ?? 0) === 0 && (int) ($dashboardStats['return_shipping_waiting'] ?? 0) > 0) ? 'return' : 'transfer';
$shippingTargetUrl = 'talepler.php?tab=' . $shippingTargetTab . '&status=kargoya_bekliyor';

function dashboard_direction(array $item): string
{
    $type = (string) ($item['type'] ?? 'transfer');
    $city = (string) ($item['city'] ?? '');
    $owner = (string) ($item['owner'] ?? '');

    if ($type === 'transfer') {
        return trim($owner !== '' ? $owner : 'Atanmadı') . ' → ' . trim($city !== '' ? $city : 'Atanmadı');
    }

    return trim($city !== '' ? $city : 'Atanmadı') . ' → ' . trim($owner !== '' ? $owner : 'İstanbul');
}
?>
<!doctype html>
<html lang="tr">
<head><?php require __DIR__ . '/layout/components/head/head.php'; ?></head>
<body class="dashboardPage">
<div class="appShell">
    <?php require __DIR__ . '/layout/sidebar/sidebar.php'; ?>
    <main class="main">
        <?php require __DIR__ . '/layout/navbar/navbar.php'; ?>

        <div class="pageHead">
            <div>
                <div class="crumb">Operasyon · Genel Bakış</div>
                <h1 class="pageTitle">Genel Bakış</h1>
                <p class="pageDesc">Hoş geldiniz, <?= e((string) $currentUser['name']) ?>. Yapmanız gereken işler ve genel durum aşağıda.</p>
            </div>
            <?php if(user_is_admin($currentUser)): ?>
            <div class="pageActions"><a class="btn btnDefault" href="grafikler.php">Transfer analizi</a><a class="btn btnPrimary" href="sorgular.php">SQL sorguları</a></div>
            <?php endif; ?>
        </div>

        <div class="content">
            <?php if ($pageError !== null): ?>
                <div class="loginHint dashboardError"><?= e($pageError) ?></div>
            <?php endif; ?>

            <div class="kpiGrid dashboardKpiGrid">
                <a class="kpi kpiLink" href="talepler.php?tab=transfer">
                    <div class="kpiTopline"><div class="kpiLabel"><span class="kpiIco"><?= icon('box',18) ?></span>Toplam transfer</div></div>
                    <div class="kpiVal"><?= $dashboardStats['total_requests'] ?></div>
                    <div class="kpiTrend">Tüm transfer talepleri</div>
                </a>
                <a class="kpi kpiLink warn" href="<?= e($pendingTargetUrl) ?>" aria-label="Onay ve düzeltme bekleyen kayıtları görüntüle">
                    <div class="kpiTopline">
                        <div class="kpiLabel"><span class="kpiIco"><?= icon('clock', 18) ?></span>Onay Bekleyenler</div>
                        <span class="kpiArrow"><?= icon('chevron', 18) ?></span>
                    </div>
                    <div class="kpiVal"><?= $dashboardStats['pending_total'] ?></div>
                    <div class="kpiTrend">Transfer, arıza ve fotoğraf düzeltmeleri</div>
                </a>

                <?php if (user_is_admin($currentUser)): ?>
                    <a class="kpi kpiLink danger" href="<?= e($photoTargetUrl) ?>" aria-label="Fotoğraf onayı bekleyen transfer ve arıza taleplerini görüntüle">
                        <div class="kpiTopline">
                            <div class="kpiLabel"><span class="kpiIco"><?= icon('camera', 18) ?></span>Fotoğraf Onayı</div>
                            <span class="kpiArrow"><?= icon('chevron', 18) ?></span>
                        </div>
                        <div class="kpiVal"><?= $dashboardStats['photo_review_requests'] ?></div>
                        <div class="kpiTrend">Admin incelemesi bekleyen transfer ve arıza fotoğrafı</div>
                    </a>
                <?php else: ?>
                    <a class="kpi kpiLink danger" href="<?= e($shippingTargetUrl) ?>" aria-label="Kargoya verilmeyi bekleyen kayıtları görüntüle">
                        <div class="kpiTopline">
                            <div class="kpiLabel"><span class="kpiIco"><?= icon('truck', 18) ?></span>Kargoya Verilecekler</div>
                            <span class="kpiArrow"><?= icon('chevron', 18) ?></span>
                        </div>
                        <div class="kpiVal"><?= $dashboardStats['shipping_waiting'] ?></div>
                        <div class="kpiTrend">Fotoğraf veya kargo işlemi bekleyen kayıt</div>
                    </a>
                <?php endif; ?>

                <a class="kpi kpiLink info" href="<?= e($onRoadTargetUrl) ?>" aria-label="Yoldaki transferleri görüntüle">
                    <div class="kpiTopline">
                        <div class="kpiLabel"><span class="kpiIco"><?= icon('truck', 18) ?></span>Yoldaki Kayıtlar</div>
                        <span class="kpiArrow"><?= icon('chevron', 18) ?></span>
                    </div>
                    <div class="kpiVal"><?= $dashboardStats['on_road_requests'] ?></div>
                    <div class="kpiTrend">Yoldaki transfer ve İstanbul'a giden arıza kaydı</div>
                </a>

                <a class="kpi kpiLink" href="talepler.php?tab=transfer&amp;status=teslim" aria-label="Tamamlanan transferleri görüntüle">
                    <div class="kpiTopline">
                        <div class="kpiLabel"><span class="kpiIco"><?= icon('check', 18) ?></span>Teslim Edilenler</div>
                        <span class="kpiArrow"><?= icon('chevron', 18) ?></span>
                    </div>
                    <div class="kpiVal"><?= $dashboardStats['completed_requests'] ?></div>
                    <div class="kpiTrend"><b><?= $dashboardStats['completed_requests'] ?> kayıt</b> başarıyla teslim edildi</div>
                </a>
            </div>

            <div class="grid2 dashboardGridRow">
                <section class="queue dashboardPanel">
                    <div class="queueHead dashboardQueueHead">
                        <span class="queueHeadIcon warning"><?= icon('clock', 18) ?></span>
                        <div class="queueTitleGroup">
                            <h3>Onay ve Düzeltme Bekleyenler</h3>
                            <span>Transfer, arıza ve sevk fotoğrafı işlemleri</span>
                        </div>
                        <span class="queueCount"><?= $dashboardStats['pending_total'] ?></span>
                        <a class="queueLink" href="<?= e($pendingTargetUrl) ?>">Tümü <?= icon('chevron', 14) ?></a>
                    </div>
                    <?php if ($pendingItems === []): ?><div class="emptyState">Onay veya düzeltme bekleyen kayıt bulunmuyor.</div><?php endif; ?>
                    <?php foreach ($pendingItems as $item): ?>
                        <?php $itemTab = (string) $item['type'] === 'return' ? 'return' : 'transfer'; ?>
                        <a class="queueRow" href="talepler.php?tab=<?= e($itemTab) ?>&amp;detail=<?= urlencode((string) $item['id']) ?>">
                            <span class="tno"><?= e((string) $item['no']) ?></span>
                            <span class="material"><?= e((string) $item['task_label']) ?></span>
                            <span class="direction"><?= e(dashboard_direction($item)) ?></span>
                            <?php if ((string) $item['status'] === 'onaylandi' && (string) ($item['sevk_foto_durumu'] ?? '') !== ''): ?>
                                <?= shipment_photo_status_badge((string) $item['sevk_foto_durumu']) ?>
                            <?php else: ?>
                                <?= status_badge((string) $item['status']) ?>
                            <?php endif; ?>
                            <span class="rowDate"><?= e((string) $item['date']) ?></span>
                            <?= icon('chevron', 16) ?>
                        </a>
                    <?php endforeach; ?>
                </section>

                <section class="queue dashboardPanel">
                    <div class="queueHead dashboardQueueHead">
                        <span class="queueHeadIcon info"><?= icon('truck', 18) ?></span>
                        <div class="queueTitleGroup">
                            <h3>Yoldaki Kayıtlar</h3>
                            <span>Yoldaki transferler ve İstanbul'a gönderilen arızalar</span>
                        </div>
                        <span class="queueCount"><?= $dashboardStats['on_road_requests'] ?></span>
                        <a class="queueLink" href="<?= e($onRoadTargetUrl) ?>">Tümü <?= icon('chevron', 14) ?></a>
                    </div>
                    <?php if ($onRoadRequests === []): ?><div class="emptyState">Yolda kayıt bulunmuyor.</div><?php endif; ?>
                    <?php foreach ($onRoadRequests as $request): ?>
                        <a class="queueRow" href="talepler.php?tab=<?= e((string) $request['type']) ?>&amp;detail=<?= urlencode((string) $request['id']) ?>">
                            <span class="tno"><?= e((string) $request['no']) ?></span>
                            <span class="material"><?= e((string) $request['material']) ?> <b>×<?= (int) $request['qty'] ?></b></span>
                            <span class="direction"><?= e((string) $request['from']) ?> → <?= e((string) $request['to']) ?></span>
                            <?= status_badge((string) $request['status']) ?>
                            <span class="rowDate"><?= e((string) $request['date']) ?></span>
                            <?= icon('chevron', 16) ?>
                        </a>
                    <?php endforeach; ?>
                </section>
            </div>

            <div class="grid2 dashboardGridRow">
                <?php if (user_is_admin($currentUser)): ?>
                    <section class="queue dashboardPanel">
                        <div class="queueHead dashboardQueueHead">
                            <span class="queueHeadIcon warning"><?= icon('hourglass', 18) ?></span>
                            <div class="queueTitleGroup">
                                <h3>En Uzun Süredir İşlemde Duranlar</h3>
                                <span>Öncelik verilmesi gereken en eski açık kayıtlar</span>
                            </div>
                            <span class="queueCount"><?= count($oldestItems) ?></span>
                        </div>
                        <?php if ($oldestItems === []): ?><div class="emptyState">İşlemde bekleyen kayıt bulunmuyor.</div><?php endif; ?>
                        <?php foreach ($oldestItems as $item): ?>
                            <?php
                                $itemTab = $item['type'] === 'return' ? 'return' : 'transfer';
                                $itemHref = 'talepler.php?tab=' . $itemTab . '&detail=' . urlencode((string) $item['id']);
                            ?>
                            <a class="agingRow" href="<?= e($itemHref) ?>">
                                <span class="age <?= e((string) $item['tone']) ?>"><?= e((string) $item['age']) ?></span>
                                <span class="agingMid">
                                    <b><?= e((string) $item['no']) ?></b>
                                    <span><?= $item['type'] === 'return' ? 'Arıza · ' : 'Transfer · ' ?><?= e(status_label((string) $item['status'])) ?> · <?= e(dashboard_direction($item)) ?></span>
                                </span>
                                <?= icon('chevron', 16) ?>
                            </a>
                        <?php endforeach; ?>
                    </section>
                <?php else: ?>
                    <section class="queue dashboardPanel">
                        <div class="queueHead dashboardQueueHead">
                            <span class="queueHeadIcon warning"><?= icon('truck', 18) ?></span>
                            <div class="queueTitleGroup">
                                <h3>Kargoya Verilmeyi Bekleyenler</h3>
                                <span>İlinizin fotoğraf veya kargo işlemi bekleyen kayıtları</span>
                            </div>
                            <span class="queueCount"><?= $dashboardStats['shipping_waiting'] ?></span>
                            <a class="queueLink" href="<?= e($shippingTargetUrl) ?>">Tümü <?= icon('chevron', 14) ?></a>
                        </div>
                        <?php if ($shippingWaitingItems === []): ?><div class="emptyState">Kargoya verilmek üzere işlem bekleyen kayıt bulunmuyor.</div><?php endif; ?>
                        <?php foreach ($shippingWaitingItems as $item): ?>
                            <?php $itemTab = (string) $item['type'] === 'return' ? 'return' : 'transfer'; ?>
                            <a class="agingRow" href="talepler.php?tab=<?= e($itemTab) ?>&amp;detail=<?= urlencode((string) $item['id']) ?>">
                                <span class="age normal"><?= icon('truck', 15) ?></span>
                                <span class="agingMid">
                                    <b><?= e((string) $item['no']) ?></b>
                                    <span><?= e((string) $item['task_label']) ?> · <?= e(dashboard_direction($item)) ?></span>
                                </span>
                                <?= icon('chevron', 16) ?>
                            </a>
                        <?php endforeach; ?>
                    </section>
                <?php endif; ?>

                <section class="queue dashboardPanel">
                    <div class="queueHead dashboardQueueHead">
                        <span class="queueHeadIcon neutral"><?= icon('history', 18) ?></span>
                        <div class="queueTitleGroup">
                            <h3>Son Hareketler</h3>
                            <span>Sistemde gerçekleşen en güncel işlemler</span>
                        </div>
                    </div>
                    <?php if ($movements === []): ?><div class="emptyState">Henüz hareket kaydı bulunmuyor.</div><?php endif; ?>
                    <div class="timeline">
                        <?php foreach ($movements as $movement): ?>
                            <a class="timelineRow" href="talepler.php?tab=transfer&amp;detail=<?= urlencode((string) $movement['id']) ?>">
                                <span class="timelineDot <?= e((string) $movement['tone']) ?>"></span>
                                <span class="timelineBody">
                                    <span class="timelineAction"><?= e(action_label((string) $movement['action'])) ?></span>
                                    <span class="timelineSubline">
                                        <span class="tno"><?= e((string) $movement['no']) ?></span>
                                        <span class="timelinePerson"><?= e((string) $movement['person']) ?></span>
                                    </span>
                                </span>
                                <span class="timelineTime"><?= e((string) $movement['time']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
        </div>
    </main>
</div>
<div class="overlay" data-overlay></div>
<script src="assets/js/app.js"></script>
</body>
</html>
