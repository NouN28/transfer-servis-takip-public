<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/data.php';

if (!user_is_admin($currentUser)) {
    http_response_code(403);
    exit('Bu sayfayı görüntülemek için yönetici yetkisi gerekir.');
}

$activePage = 'kullanicilar';
$pageTitle = 'Kullanıcılar';
$pageCss = 'kullanicilar.css';
$flash = flash_pull();

try {
    $dashboardStats = dashboard_stats($currentUser);
    $management = users_management_data($currentUser);
    $users = $management['users'];
    $cities = $management['cities'];
    $pageError = null;
} catch (Throwable $exception) {
    $dashboardStats = ['open_requests' => 0];
    $users = $cities = [];
    $pageError = app_user_error_message($exception);
}

$activeCount = count(array_filter($users, static fn(array $user): bool => (bool) ($user['aktif'] ?? false)));
$assignedCount = count(array_filter($users, static fn(array $user): bool => ($user['rol'] ?? '') !== 'admin' && ($user['city_ids'] ?? []) !== []));
?>
<!doctype html>
<html lang="tr">
<head><?php require __DIR__ . '/layout/components/head/head.php'; ?></head>
<body>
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
                <div class="crumb">Yönetim · Kullanıcı Yetkileri</div>
                <h1 class="pageTitle">Kullanıcılar</h1>
                <p class="pageDesc">Yeni kullanıcı ekleyin, rollerini ve erişebilecekleri illeri yönetin.</p>
            </div>
            <button class="btn btnPrimary" type="button" data-modal-open="user-create"><?= icon('plus', 16) ?> Kullanıcı Ekle</button>
        </div>

        <div class="content usersContent">
            <?php if ($pageError !== null): ?>
                <div class="alert alertError"><?= e($pageError) ?></div>
            <?php endif; ?>

            <div class="usersSummary">
                <div class="summaryItem"><span><?= icon('users', 18) ?></span><div><b><?= count($users) ?></b><small>Toplam kullanıcı</small></div></div>
                <div class="summaryItem"><span><?= icon('user-check', 18) ?></span><div><b><?= $activeCount ?></b><small>Aktif kullanıcı</small></div></div>
                <div class="summaryItem"><span><?= icon('map-pin', 18) ?></span><div><b><?= $assignedCount ?></b><small>İl ataması yapılan</small></div></div>
            </div>

            <section class="usersCard">
                <div class="usersCardHead">
                    <div>
                        <h2>Kullanıcı ve İl Atamaları</h2>
                        <p>İl sorumluları yalnızca kendilerine atanmış illerin transfer ve arıza kayıtlarını görür.</p>
                    </div>
                    <label class="userSearch">
                        <?= icon('search', 16) ?>
                        <input type="search" placeholder="Kullanıcı ara…" data-user-search>
                    </label>
                </div>

                <div class="userTableWrap">
                    <table class="userTable">
                        <thead>
                            <tr><th>Kullanıcı</th><th>Rol</th><th>Durum</th><th>Atanan İller</th><th>İşlem</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($users as $user): ?>
                            <?php
                                $isUserAdmin = ($user['rol'] ?? '') === 'admin';
                                $userCities = is_array($user['cities'] ?? null) ? $user['cities'] : [];
                                $cityIdsJson = json_encode($user['city_ids'] ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]';
                            ?>
                            <tr data-user-row>
                                <td data-label="Kullanıcı">
                                    <div class="userIdentity">
                                        <span class="userAvatar"><?= e(initials((string) $user['ad_soyad'])) ?></span>
                                        <div><b><?= e((string) $user['ad_soyad']) ?></b><span><?= e('K' . str_pad((string) ($user['kullanici_no'] ?? $user['id'] ?? 0), 4, '0', STR_PAD_LEFT)) ?> · <?= e((string) $user['eposta']) ?></span></div>
                                    </div>
                                </td>
                                <td data-label="Rol"><span class="roleBadge <?= $isUserAdmin ? 'roleAdmin' : 'roleCity' ?>"><?= e(role_label((string) $user['rol'])) ?></span></td>
                                <td data-label="Durum"><span class="activeBadge <?= ($user['aktif'] ?? false) ? 'isActive' : 'isPassive' ?>"><?= ($user['aktif'] ?? false) ? 'Aktif' : 'Pasif' ?></span></td>
                                <td data-label="Atanan İller">
                                    <?php if ($isUserAdmin): ?>
                                        <span class="allCitiesBadge"><?= icon('map-pin', 14) ?> Tüm iller</span>
                                    <?php elseif ($userCities === []): ?>
                                        <span class="noCity">Henüz il atanmadı</span>
                                    <?php else: ?>
                                        <div class="cityChips">
                                            <?php foreach (array_slice($userCities, 0, 4) as $city): ?>
                                                <span><?= e((string) $city['ad']) ?></span>
                                            <?php endforeach; ?>
                                            <?php if (count($userCities) > 4): ?><span class="moreCity">+<?= count($userCities) - 4 ?></span><?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="İşlem">
                                    <div class="userActions">
                                        <?php if (!$isUserAdmin): ?>
                                            <button
                                                class="btn btnDefault assignButton"
                                                type="button"
                                                data-modal-open="city-assignment"
                                                data-assign-user-id="<?= e((string) $user['id']) ?>"
                                                data-assign-user-name="<?= e((string) $user['ad_soyad']) ?>"
                                                data-assign-city-ids='<?= e($cityIdsJson) ?>'
                                            ><?= icon('map-pin', 15) ?> İl Ata</button>
                                        <?php endif; ?>
                                        <button
                                            class="btn btnDefault accessButton"
                                            type="button"
                                            data-modal-open="user-access"
                                            data-access-user-id="<?= e((string) $user['id']) ?>"
                                            data-access-user-name="<?= e((string) $user['ad_soyad']) ?>"
                                            data-access-user-role="<?= e((string) $user['rol']) ?>"
                                            data-access-user-active="<?= ($user['aktif'] ?? false) ? '1' : '0' ?>"
                                        ><?= icon('lock', 15) ?> Yetki</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($users === []): ?><tr><td colspan="5" class="reportEmpty">Kullanıcı bulunamadı.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="modal" id="user-create" role="dialog" aria-modal="true" aria-labelledby="user-create-title">
            <div class="modalCard usersModalCard compactUserModal">
                <form method="post" action="assets/ajax/kullanici-ekle.php" data-user-create-form>
                    <div class="modalHead">
                        <div>
                            <h3 id="user-create-title">Yeni Kullanıcı Ekle</h3>
                            <span class="modalSub">Kullanıcı giriş bilgilerini ve rolünü belirleyin.</span>
                        </div>
                        <button class="modalClose" type="button" data-modal-close aria-label="Kapat"><?= icon('close', 20) ?></button>
                    </div>
                    <div class="modalBody userFormBody">
                        <?= csrf_field() ?>
                        <div class="userFormGrid">
                            <label class="field">
                                <span class="fieldLabel">Ad Soyad *</span>
                                <input class="input" type="text" name="ad_soyad" maxlength="50" required autocomplete="name">
                            </label>
                            <label class="field">
                                <span class="fieldLabel">E-posta *</span>
                                <input class="input" type="email" name="eposta" maxlength="100" required autocomplete="email">
                            </label>
                            <label class="field">
                                <span class="fieldLabel">İlk Şifre *</span>
                                <input class="input" type="password" name="sifre" minlength="12" maxlength="128" required autocomplete="new-password"><small>En az 12 karakter; büyük/küçük harf, rakam ve özel karakter içermelidir. İlk girişte değiştirilecektir.</small>
                            </label>
                            <label class="field">
                                <span class="fieldLabel">Rol *</span>
                                <select class="select" name="rol" data-create-role required>
                                    <option value="il_sorumlusu">İl Sorumlusu</option>
                                    <option value="admin">Sistem Yöneticisi</option>
                                </select>
                            </label>
                        </div>
                        <label class="toggleRow">
                            <input type="checkbox" name="aktif" value="1" checked>
                            <span><b>Hesap aktif olsun</b><small>Kullanıcı oluşturulduktan sonra giriş yapabilir.</small></span>
                        </label>
                        <div class="createCitySection" data-create-city-section>
                            <div class="createCityHead">
                                <div><b>Başlangıç il atamaları</b><small>İsteğe bağlıdır; daha sonra da düzenlenebilir.</small></div>
                                <label class="citySearch"><?= icon('search', 15) ?><input type="search" placeholder="İl ara…" data-create-city-search></label>
                            </div>
                            <div class="citySelector createCitySelector" data-create-city-selector>
                                <?php foreach ($cities as $city): ?>
                                    <label class="cityOption" data-create-city-option data-city-name="<?= e(mb_strtolower((string) $city['ad'], 'UTF-8')) ?>">
                                        <input type="checkbox" name="il_ids[]" value="<?= (int) $city['id'] ?>">
                                        <span><?= e((string) $city['ad']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <div class="modalActions assignmentActions">
                        <button class="btn btnDefault" type="button" data-modal-close>Vazgeç</button>
                        <button class="btn btnPrimary" type="submit"><?= icon('plus', 16) ?> Kullanıcı Oluştur</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal" id="user-access" role="dialog" aria-modal="true" aria-labelledby="user-access-title">
            <div class="modalCard accessModalCard">
                <form method="post" action="assets/ajax/kullanici-yetki-guncelle.php" data-user-access-form>
                    <div class="modalHead">
                        <div>
                            <h3 id="user-access-title">Kullanıcı Yetkisi</h3>
                            <span class="modalSub" data-access-user-name>Kullanıcı seçilmedi</span>
                        </div>
                        <button class="modalClose" type="button" data-modal-close aria-label="Kapat"><?= icon('close', 20) ?></button>
                    </div>
                    <div class="modalBody userFormBody">
                        <?= csrf_field() ?>
                        <input type="hidden" name="kullanici_id" data-access-user-id>
                        <label class="field">
                            <span class="fieldLabel">Rol *</span>
                            <select class="select" name="rol" data-access-role required>
                                <option value="il_sorumlusu">İl Sorumlusu</option>
                                <option value="admin">Sistem Yöneticisi</option>
                            </select>
                        </label>
                        <label class="toggleRow">
                            <input type="checkbox" name="aktif" value="1" data-access-active>
                            <span><b>Hesap aktif</b><small>Pasif hesaplar sisteme giriş yapamaz.</small></span>
                        </label>
                        <div class="accessInfo">
                            <?= icon('lock', 16) ?>
                            <span>Admin rolüne geçirilen kullanıcı tüm illere erişir ve mevcut il atamaları otomatik temizlenir.</span>
                        </div>
                    </div>
                    <div class="modalActions assignmentActions">
                        <button class="btn btnDefault" type="button" data-modal-close>Vazgeç</button>
                        <button class="btn btnPrimary" type="submit"><?= icon('save', 16) ?> Yetkiyi Kaydet</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal" id="city-assignment" role="dialog" aria-modal="true" aria-labelledby="city-assignment-title">
            <div class="modalCard usersModalCard">
                <form method="post" action="assets/ajax/kullanici-il-guncelle.php" data-city-assignment-form>
                    <div class="modalHead">
                        <div>
                            <h3 id="city-assignment-title">Üyeye İl Ata</h3>
                            <span class="modalSub" data-assignment-user-name>Kullanıcı seçilmedi</span>
                        </div>
                        <button class="modalClose" type="button" data-modal-close aria-label="Kapat"><?= icon('close', 20) ?></button>
                    </div>
                    <div class="modalBody assignmentBody">
                        <?= csrf_field() ?>
                        <input type="hidden" name="kullanici_id" data-assignment-user-id>
                        <div class="assignmentTools">
                            <label class="citySearch"><?= icon('search', 15) ?><input type="search" placeholder="İl ara…" data-city-search></label>
                            <div class="assignmentButtons">
                                <button type="button" data-city-select-all>Tümünü Seç</button>
                                <button type="button" data-city-clear>Temizle</button>
                            </div>
                        </div>
                        <div class="selectedCityCount"><b data-selected-city-count>0</b> il seçildi</div>
                        <div class="citySelector" data-city-selector>
                            <?php foreach ($cities as $city): ?>
                                <label class="cityOption" data-city-option data-city-name="<?= e(mb_strtolower((string) $city['ad'], 'UTF-8')) ?>">
                                    <input type="checkbox" name="il_ids[]" value="<?= (int) $city['id'] ?>">
                                    <span><?= e((string) $city['ad']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="modalActions assignmentActions">
                        <button class="btn btnDefault" type="button" data-modal-close>Vazgeç</button>
                        <button class="btn btnPrimary" type="submit"><?= icon('check', 16) ?> Atamaları Kaydet</button>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>
<div class="overlay" data-overlay></div>
<script src="assets/js/kullanicilar.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
