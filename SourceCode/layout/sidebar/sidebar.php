<?php
$activePage = $activePage ?? '';

if (!isset($dashboardStats) || !is_array($dashboardStats)) {
    try {
        $dashboardStats = function_exists('dashboard_stats') ? dashboard_stats($currentUser) : ['open_requests' => 0];
    } catch (Throwable) {
        $dashboardStats = ['open_requests' => 0];
    }
}

$openCount = (int) ($dashboardStats['open_requests'] ?? 0);

$managementItems = [
    ['key' => 'raporlar', 'href' => 'raporlar.php', 'label' => 'Raporlar', 'icon' => 'chart'],
];

$isSidebarAdmin = function_exists('user_is_admin')
    ? user_is_admin($currentUser)
    : (($currentUser['role'] ?? '') === 'admin');

if ($isSidebarAdmin) {
    $managementItems[] = ['key'=>'grafikler','href'=>'grafikler.php','label'=>'Transfer analizi','icon'=>'activity'];
    $managementItems[] = ['key'=>'sorgular','href'=>'sorgular.php','label'=>'SQL sorguları','icon'=>'list'];
    $managementItems[] = ['key'=>'plan','href'=>'plan.php','label'=>'Stok ve tedarik','icon'=>'box'];
    $managementItems[] = ['key' => 'kullanicilar', 'href' => 'kullanicilar.php', 'label' => 'Kullanıcılar', 'icon' => 'users'];
    $managementItems[] = ['key' => 'sistem-loglari', 'href' => 'sistem-loglari.php', 'label' => 'Sistem Logları', 'icon' => 'activity'];
}
$managementItems[] = ['key' => 'ayarlar', 'href' => 'ayarlar.php', 'label' => 'Ayarlar', 'icon' => 'settings'];

$navigation = [
    'Operasyon' => [
        ['key' => 'dashboard', 'href' => 'dashboard.php', 'label' => 'Genel Bakış', 'icon' => 'dashboard'],
        ['key' => 'talepler', 'href' => 'talepler.php', 'label' => 'Talepler', 'icon' => 'clipboard', 'badge' => $openCount > 0 ? (string) $openCount : ''],
    ],
    'Yönetim' => $managementItems,
];
?>
<aside class="navbar" id="app-navbar">
    <a class="brand" href="dashboard.php">
        <span class="logo"><?= icon('exchange', 22) ?></span>
        <span>
            <span class="brandName"><?= e(PROJECT_LABEL) ?></span>
            <span class="brandSub"><?= e(PROJECT_TAGLINE) ?></span>
        </span>
    </a>

    <nav class="nav" aria-label="Ana menü">
        <?php foreach ($navigation as $group => $items): ?>
            <div class="navGroup"><?= e($group) ?></div>
            <?php foreach ($items as $item): ?>
                <a class="navLink <?= $activePage === $item['key'] ? 'active' : '' ?>" href="<?= e($item['href']) ?>">
                    <?= icon($item['icon'], 18) ?>
                    <span><?= e($item['label']) ?></span>
                    <?php if (!empty($item['badge'])): ?>
                        <span class="navBadge"><?= e($item['badge']) ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="userWrap">
        <button class="sideUser" type="button" data-user-menu>
            <span class="avatar"><?= e(initials((string) $currentUser['name'])) ?></span>
            <span class="who">
                <b><?= e((string) $currentUser['name']) ?></b>
                <span><?= e((string) ($currentUser['role_label'] ?? role_label((string) $currentUser['role']))) ?></span>
            </span>
            <span class="dots">⋮</span>
        </button>
        <div class="userMenu" data-user-dropdown>
            <span><?= e((string) $currentUser['email']) ?></span>
            <form method="post" action="logout.php" class="logoutForm">
                <?= csrf_field() ?>
                <button type="submit" class="logoutButton"><?= icon('logout', 16) ?> Çıkış Yap</button>
            </form>
        </div>
    </div>
</aside>
