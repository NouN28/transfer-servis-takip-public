<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/data.php';

$activePage = 'raporlar';
$pageTitle = 'Raporlar';
$pageCss = 'raporlar.css';
$isAdmin = user_is_admin($currentUser);

function report_pie_style(array $segments): string
{
    $total = array_sum(array_map('intval', array_column($segments, 'value')));
    if ($total <= 0) {
        return 'background:#e7edf4';
    }

    $parts = [];
    $cursor = 0.0;
    foreach ($segments as $segment) {
        $value = max(0, (int) ($segment['value'] ?? 0));
        if ($value === 0) {
            continue;
        }
        $start = $cursor;
        $cursor += ($value / $total) * 100;
        $parts[] = sprintf('%s %.3f%% %.3f%%', (string) $segment['color'], $start, $cursor);
    }

    return 'background:conic-gradient(' . implode(',', $parts) . ')';
}

function report_percent(int $value, int $total): int
{
    return $total > 0 ? (int) round(($value / $total) * 100) : 0;
}

try {
    $dashboardStats = dashboard_stats($currentUser);
    $report = reports_data($currentUser);
    $pageError = null;
} catch (Throwable $exception) {
    $dashboardStats = ['open_requests' => 0];
    $report = [
        'type_distribution' => ['transfer' => 0, 'return' => 0],
        'monthly' => [],
        'products' => [],
        'transfer_cities' => [],
        'return_cities' => [],
    ];
    $pageError = app_user_error_message($exception);
}

$transferBlue = '#1e88e5';
$returnRed = '#d6453d';
$typeSegments = [
    ['label' => 'Transfer', 'value' => (int) ($report['type_distribution']['transfer'] ?? 0), 'color' => $transferBlue],
    ['label' => 'Arıza', 'value' => (int) ($report['type_distribution']['return'] ?? 0), 'color' => $returnRed],
];
$typeTotal = array_sum(array_column($typeSegments, 'value'));

$monthlyMax = 1;
foreach ($report['monthly'] as $month) {
    $monthlyMax = max($monthlyMax, (int) $month['transfer_total'], (int) $month['return_total']);
}
$productMax = max(1, ...array_map(
    static fn(array $row): int => max((int) $row['transfer_total'], (int) $row['return_total']),
    $report['products'] ?: [['transfer_total' => 0, 'return_total' => 0]]
));
$transferCityMax = max(1, ...array_map(static fn(array $row): int => (int) $row['total'], $report['transfer_cities'] ?: [['total' => 0]]));
$returnCityMax = max(1, ...array_map(static fn(array $row): int => (int) $row['total'], $report['return_cities'] ?: [['total' => 0]]));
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
                <div class="crumb">Yönetim · Analiz</div>
                <h1 class="pageTitle">Raporlar</h1>
                <p class="pageDesc">Transfer ve arıza hareketlerini ürün, il ve zaman bazında karşılaştırın.</p>
                <?php if (!$isAdmin): ?>
                    <div class="reportScopeNote"><?= icon('map-pin', 14) ?> Bu rapor yalnızca size atanmış illerin verilerini gösterir.</div>
                <?php endif; ?>
            </div>
            <?php if ($isAdmin): ?>
                <div class="pageActions">
                    <a class="btn btnDefault" href="assets/fetch/disari-aktar.php"><?= icon('download', 16) ?> Excel'e Aktar</a>
                </div>
            <?php endif; ?>
        </div>

        <div class="content reportContent">
            <?php if ($pageError !== null): ?>
                <div class="alert alertError"><?= e($pageError) ?></div>
            <?php endif; ?>

            <section class="reportCard monthlyCard">
                <div class="reportCardHead">
                    <span class="reportHeadIcon blue"><?= icon('chart', 18) ?></span>
                    <div>
                        <h2>Aylık Transfer ve Arıza Talepleri</h2>
                        <p>Son 12 ayda açılan taleplerin karşılaştırmalı dağılımı</p>
                    </div>
                    <div class="chartKey">
                        <span><i class="keyTransfer"></i>Transfer</span>
                        <span><i class="keyReturn"></i>Arıza</span>
                    </div>
                </div>
                <?php if ($report['monthly'] === []): ?>
                    <div class="reportEmpty">Grafik oluşturmak için yeterli veri bulunmuyor.</div>
                <?php else: ?>
                    <div class="columnChart" aria-label="Son 12 aylık talep grafiği">
                        <?php foreach ($report['monthly'] as $month): ?>
                            <?php
                                $transferHeight = (int) round(((int) $month['transfer_total'] / $monthlyMax) * 100);
                                $returnHeight = (int) round(((int) $month['return_total'] / $monthlyMax) * 100);
                            ?>
                            <div class="columnGroup">
                                <div class="columnBars">
                                    <div class="chartColumn transferColumn <?= (int) $month['transfer_total'] === 0 ? 'zero' : '' ?>" style="height:<?= max(3, $transferHeight) ?>%" title="<?= e((string) $month['label']) ?>: <?= (int) $month['transfer_total'] ?> transfer"><span><?= (int) $month['transfer_total'] ?></span></div>
                                    <div class="chartColumn returnColumn <?= (int) $month['return_total'] === 0 ? 'zero' : '' ?>" style="height:<?= max(3, $returnHeight) ?>%" title="<?= e((string) $month['label']) ?>: <?= (int) $month['return_total'] ?> arıza"><span><?= (int) $month['return_total'] ?></span></div>
                                </div>
                                <div class="columnLabel"><?= e((string) $month['label']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <div class="reportGrid reportGridMiddle">
                <section class="reportCard productCard">
                    <div class="reportCardHead">
                        <span class="reportHeadIcon blue"><?= icon('box', 18) ?></span>
                        <div>
                            <h2>En Çok Talep Gören Ürünler</h2>
                            <p>Transfer adedi ve arızalı cihaz sayısı ayrı sütunlarda gösterilir</p>
                        </div>
                        <div class="chartKey">
                            <span><i class="keyTransfer"></i>Transfer</span>
                            <span><i class="keyReturn"></i>Arıza</span>
                        </div>
                    </div>
                    <div class="dualBarList">
                        <?php if ($report['products'] === []): ?>
                            <div class="reportEmpty">Ürün hareketi bulunmuyor.</div>
                        <?php endif; ?>
                        <?php foreach ($report['products'] as $index => $product): ?>
                            <?php
                                $transferWidth = (int) round(((int) $product['transfer_total'] / $productMax) * 100);
                                $returnWidth = (int) round(((int) $product['return_total'] / $productMax) * 100);
                            ?>
                            <div class="dualBarRow">
                                <div class="dualBarTitle">
                                    <span class="rankNo"><?= $index + 1 ?></span>
                                    <b title="<?= e((string) $product['label']) ?>"><?= e((string) $product['label']) ?></b>
                                    <span class="dualBarTotal"><?= (int) $product['total'] ?> toplam</span>
                                </div>
                                <div class="dualBarTracks">
                                    <div class="metricTrack">
                                        <span class="metricName">Transfer</span>
                                        <div class="metricRail"><i class="metricTransfer" style="width:<?= max((int) $product['transfer_total'] > 0 ? 4 : 0, $transferWidth) ?>%"></i></div>
                                        <strong><?= (int) $product['transfer_total'] ?></strong>
                                    </div>
                                    <div class="metricTrack">
                                        <span class="metricName">Arıza</span>
                                        <div class="metricRail"><i class="metricReturn" style="width:<?= max((int) $product['return_total'] > 0 ? 4 : 0, $returnWidth) ?>%"></i></div>
                                        <strong><?= (int) $product['return_total'] ?></strong>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="reportCard typeCard">
                    <div class="reportCardHead">
                        <span class="reportHeadIcon purple"><?= icon('list', 18) ?></span>
                        <div>
                            <h2>Talep Türü Dağılımı</h2>
                            <p>Toplam iş yükünün transfer ve arıza payı</p>
                        </div>
                    </div>
                    <div class="piePanel">
                        <div class="reportPie" style="<?= e(report_pie_style($typeSegments)) ?>">
                            <div class="pieCenter"><b><?= $typeTotal ?></b><span>toplam talep</span></div>
                        </div>
                        <div class="pieLegend">
                            <a class="legendItem" href="talepler.php?tab=transfer">
                                <span class="legendColor" style="background:<?= e($transferBlue) ?>"></span>
                                <span class="legendName">Transfer</span>
                                <b><?= (int) $typeSegments[0]['value'] ?></b>
                                <small>%<?= report_percent((int) $typeSegments[0]['value'], $typeTotal) ?></small>
                            </a>
                            <a class="legendItem" href="talepler.php?tab=return">
                                <span class="legendColor" style="background:<?= e($returnRed) ?>"></span>
                                <span class="legendName">Arıza</span>
                                <b><?= (int) $typeSegments[1]['value'] ?></b>
                                <small>%<?= report_percent((int) $typeSegments[1]['value'], $typeTotal) ?></small>
                            </a>
                        </div>
                    </div>
                </section>
            </div>

            <?php if ($isAdmin): ?>
            <div class="reportGrid reportGridTwo cityReports">
                <section class="reportCard">
                    <div class="reportCardHead">
                        <span class="reportHeadIcon blue"><?= icon('exchange', 18) ?></span>
                        <div>
                            <h2>En Çok Transfer Talebinde Bulunan İller</h2>
                            <p>Talep eden il bazında ilk sekiz şehir</p>
                        </div>
                    </div>
                    <div class="rankList">
                        <?php if ($report['transfer_cities'] === []): ?><div class="reportEmpty">Transfer talebi bulunmuyor.</div><?php endif; ?>
                        <?php foreach ($report['transfer_cities'] as $index => $city): ?>
                            <a class="rankRow rankLink" href="talepler.php?tab=transfer&amp;city=<?= rawurlencode((string) $city['label']) ?>">
                                <span class="rankNo"><?= $index + 1 ?></span>
                                <div class="rankBody">
                                    <div class="rankTop"><b><?= e((string) $city['label']) ?></b><span><?= (int) $city['total'] ?> talep</span></div>
                                    <div class="rankTrack"><i style="width:<?= max(4, (int) round(((int) $city['total'] / $transferCityMax) * 100)) ?>%"></i></div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="reportCard">
                    <div class="reportCardHead">
                        <span class="reportHeadIcon red"><?= icon('tools', 18) ?></span>
                        <div>
                            <h2>En Çok Arıza Talebinde Bulunan İller</h2>
                            <p>Arıza kaydının açıldığı il bazında ilk sekiz şehir</p>
                        </div>
                    </div>
                    <div class="rankList returnRanks">
                        <?php if ($report['return_cities'] === []): ?><div class="reportEmpty">Arıza talebi bulunmuyor.</div><?php endif; ?>
                        <?php foreach ($report['return_cities'] as $index => $city): ?>
                            <a class="rankRow rankLink" href="talepler.php?tab=return&amp;city=<?= rawurlencode((string) $city['label']) ?>">
                                <span class="rankNo"><?= $index + 1 ?></span>
                                <div class="rankBody">
                                    <div class="rankTop"><b><?= e((string) $city['label']) ?></b><span><?= (int) $city['total'] ?> talep</span></div>
                                    <div class="rankTrack"><i style="width:<?= max(4, (int) round(((int) $city['total'] / $returnCityMax) * 100)) ?>%"></i></div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<div class="overlay" data-overlay></div>
<script src="assets/js/app.js"></script>
</body>
</html>
