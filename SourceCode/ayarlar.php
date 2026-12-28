<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/data.php';
require_once __DIR__ . '/config/settings.php';

$activePage = 'ayarlar';
$pageTitle = 'Ayarlar';
$pageCss = 'ayarlar.css';
$flash = flash_pull();
$isAdmin = user_is_admin($currentUser);

try {
    ensure_settings_schema();
    $dashboardStats = dashboard_stats($currentUser);
    $profile = db_one(
        'SELECT id, ad_soyad, eposta, rol::text AS rol, aktif, updated_at FROM public.profiles WHERE id = $1',
        [(string) $currentUser['id']]
    ) ?? [];
    $notifications = user_notification_settings((string) $currentUser['id']);
    $systemSettings = system_settings();
    $pageError = null;
} catch (Throwable $exception) {
    $dashboardStats = ['open_requests' => 0];
    $profile = [
        'ad_soyad' => (string) $currentUser['name'],
        'eposta' => (string) $currentUser['email'],
        'rol' => (string) $currentUser['role'],
        'aktif' => 't',
    ];
    $notifications = [
        'talep_onaylandi' => true,
        'talep_reddedildi' => true,
        'kargo_yola_cikti' => true,
        'teslim_alindi' => true,
    ];
    $systemSettings = system_setting_defaults();
    $pageError = app_user_error_message($exception);
}

$currentSenderName = in_array((string) ($systemSettings['smtp_gonderen_adi'] ?? ''), SMTP_SENDER_NAMES, true)
    ? (string) $systemSettings['smtp_gonderen_adi']
    : SMTP_SENDER_NAMES[0];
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
                <div class="crumb">Yönetim · Hesap ve Sistem</div>
                <h1 class="pageTitle">Ayarlar</h1>
                <p class="pageDesc">Profilinizi, güvenliğinizi ve sistem tercihlerini tek yerden yönetin.</p>
            </div>
        </div>

        <div class="content settingsContent">
            <?php if ($pageError !== null): ?>
                <div class="alert alertError"><?= e($pageError) ?></div>
            <?php endif; ?>

            <div class="settingsLayout">
                <aside class="settingsNav" aria-label="Ayar bölümleri">
                    <div class="settingsUserCard">
                        <span class="settingsAvatar"><?= e(initials((string) ($profile['ad_soyad'] ?? $currentUser['name']))) ?></span>
                        <div>
                            <b><?= e((string) ($profile['ad_soyad'] ?? $currentUser['name'])) ?></b>
                            <span><?= e(role_label((string) ($profile['rol'] ?? $currentUser['role']))) ?></span>
                        </div>
                    </div>
                    <button class="settingsTab is-active" type="button" data-settings-tab="profile"><?= icon('users', 17) ?><span>Profilim</span></button>
                    <button class="settingsTab" type="button" data-settings-tab="security"><?= icon('lock', 17) ?><span>Güvenlik</span></button>
                    <button class="settingsTab" type="button" data-settings-tab="notifications"><?= icon('bell', 17) ?><span>Bildirimler</span></button>
                    <?php if ($isAdmin): ?>
                        <div class="settingsNavLabel">Admin Ayarları</div>
                        <button class="settingsTab" type="button" data-settings-tab="system"><?= icon('building', 17) ?><span>Sistem ve Tutanak</span></button>
                        <button class="settingsTab" type="button" data-settings-tab="mail"><?= icon('mail', 17) ?><span>E-posta / PHPMailer</span></button>
                    <?php endif; ?>
                </aside>

                <div class="settingsPanels">
                    <section class="settingsPanel is-active" data-settings-panel="profile" id="profile">
                        <div class="settingsPanelHead">
                            <span class="settingsPanelIcon"><?= icon('users', 20) ?></span>
                            <div><h2>Profil Bilgileri</h2><p>Sistemde görünen adınızı ve giriş e-postanızı güncelleyin.</p></div>
                        </div>
                        <form method="post" action="assets/ajax/ayarlar-guncelle.php" class="settingsForm">
                            <?= csrf_field() ?><input type="hidden" name="section" value="profile">
                            <div class="settingsFormGrid">
                                <label class="field"><span class="fieldLabel">Ad Soyad</span><input class="input" name="ad_soyad" maxlength="50" value="<?= e((string) ($profile['ad_soyad'] ?? '')) ?>" required></label>
                                <label class="field"><span class="fieldLabel">E-posta</span><input class="input" type="email" name="eposta" maxlength="100" value="<?= e((string) ($profile['eposta'] ?? '')) ?>" required></label>
                                <label class="field"><span class="fieldLabel">Rol</span><input class="input inputReadonly" value="<?= e(role_label((string) ($profile['rol'] ?? ''))) ?>" readonly></label>
                                <label class="field"><span class="fieldLabel">Hesap Durumu</span><input class="input inputReadonly" value="<?= ($profile['aktif'] ?? 'f') === 't' ? 'Aktif' : 'Pasif' ?>" readonly></label>
                            </div>
                            <div class="settingsActions"><button class="btn btnPrimary" type="submit"><?= icon('save', 16) ?> Profili Kaydet</button></div>
                        </form>
                    </section>

                    <section class="settingsPanel" data-settings-panel="security" id="security">
                        <div class="settingsPanelHead">
                            <span class="settingsPanelIcon"><?= icon('lock', 20) ?></span>
                            <div><h2>Şifre Değiştir</h2><p>Hesabınızı korumak için güçlü ve benzersiz bir şifre kullanın.</p></div>
                        </div>
                        <form method="post" action="assets/ajax/ayarlar-guncelle.php" class="settingsForm" autocomplete="off">
                            <?= csrf_field() ?><input type="hidden" name="section" value="security">
                            <div class="settingsFormGrid oneColumn">
                                <label class="field"><span class="fieldLabel">Mevcut Şifre</span><input class="input" type="password" name="mevcut_sifre" autocomplete="current-password" required></label>
                                <label class="field"><span class="fieldLabel">Yeni Şifre</span><input class="input" type="password" name="yeni_sifre" minlength="12" autocomplete="new-password" required><small>En az 12 karakter; büyük harf, küçük harf, rakam ve özel karakter içermelidir.</small></label>
                                <label class="field"><span class="fieldLabel">Yeni Şifre Tekrar</span><input class="input" type="password" name="yeni_sifre_tekrar" minlength="12" autocomplete="new-password" required></label>
                            </div>
                            <div class="settingsActions"><button class="btn btnPrimary" type="submit"><?= icon('lock', 16) ?> Şifreyi Güncelle</button></div>
                        </form>
                    </section>

                    <section class="settingsPanel" data-settings-panel="notifications" id="notifications">
                        <div class="settingsPanelHead">
                            <span class="settingsPanelIcon"><?= icon('bell', 20) ?></span>
                            <div><h2>Bildirim Tercihleri</h2><p>Hangi işlem değişikliklerinde bildirim almak istediğinizi seçin.</p></div>
                        </div>
                        <form method="post" action="assets/ajax/ayarlar-guncelle.php" class="settingsForm">
                            <?= csrf_field() ?><input type="hidden" name="section" value="notifications">
                            <div class="notificationList">
                                <label class="notificationItem"><span class="notificationIcon ok"><?= icon('check', 18) ?></span><span><b>Talep onaylandığında</b><small>Oluşturduğunuz transfer veya arıza talebi onaylandığında.</small></span><input type="checkbox" name="talep_onaylandi" <?= $notifications['talep_onaylandi'] ? 'checked' : '' ?>><i></i></label>
                                <label class="notificationItem"><span class="notificationIcon danger"><?= icon('close', 18) ?></span><span><b>Talep reddedildiğinde</b><small>Talebiniz reddedildiğinde ve ret sebebi girildiğinde.</small></span><input type="checkbox" name="talep_reddedildi" <?= $notifications['talep_reddedildi'] ? 'checked' : '' ?>><i></i></label>
                                <label class="notificationItem"><span class="notificationIcon info"><?= icon('truck', 18) ?></span><span><b>Kargo yola çıktığında</b><small>Transfer veya arıza kargosu sevk edildiğinde.</small></span><input type="checkbox" name="kargo_yola_cikti" <?= $notifications['kargo_yola_cikti'] ? 'checked' : '' ?>><i></i></label>
                                <label class="notificationItem"><span class="notificationIcon ok"><?= icon('box', 18) ?></span><span><b>Teslim alındığında</b><small>Ürün veya arıza cihazı hedef birim tarafından teslim alındığında.</small></span><input type="checkbox" name="teslim_alindi" <?= $notifications['teslim_alindi'] ? 'checked' : '' ?>><i></i></label>
                            </div>
                            <div class="settingsActions"><button class="btn btnPrimary" type="submit"><?= icon('save', 16) ?> Tercihleri Kaydet</button></div>
                        </form>
                    </section>

                    <?php if ($isAdmin): ?>
                    <section class="settingsPanel" data-settings-panel="system" id="system">
                        <div class="settingsPanelHead">
                            <span class="settingsPanelIcon"><?= icon('building', 20) ?></span>
                            <div><h2>Sistem ve Tutanak Bilgileri</h2><p>Arıza tutanaklarında ve sistem çıktılarında kullanılacak kurum bilgileri.</p></div>
                        </div>
                        <form method="post" action="assets/ajax/ayarlar-guncelle.php" class="settingsForm">
                            <?= csrf_field() ?><input type="hidden" name="section" value="system">
                            <div class="settingsFormGrid">
                                <label class="field"><span class="fieldLabel">Kurum Adı</span><input class="input" name="kurum_adi" maxlength="120" value="<?= e($systemSettings['kurum_adi']) ?>" required></label>
                                <label class="field"><span class="fieldLabel">Arıza Kargo Hedefi</span><input class="input" name="ariza_kargo_hedefi" maxlength="160" value="<?= e($systemSettings['ariza_kargo_hedefi']) ?>" required></label>
                                <label class="field"><span class="fieldLabel">Kurum Telefonu</span><input class="input" name="kurum_telefon" maxlength="40" value="<?= e($systemSettings['kurum_telefon']) ?>"></label>
                                <label class="field"><span class="fieldLabel">Kurum E-postası</span><input class="input" type="email" name="kurum_eposta" maxlength="180" value="<?= e($systemSettings['kurum_eposta']) ?>"></label>
                                <label class="field formFull"><span class="fieldLabel">Kurum Adresi</span><textarea class="textarea" name="kurum_adresi" maxlength="500" rows="3"><?= e($systemSettings['kurum_adresi']) ?></textarea></label>
                                <label class="field formFull"><span class="fieldLabel">Logo Dosya Yolu</span><input class="input" name="kurum_logo_yolu" maxlength="250" value="<?= e($systemSettings['kurum_logo_yolu']) ?>"><small>Örnek: assets/img/favicon.svg</small></label>
                            </div>
                            <div class="settingsPreview">
                                <span><?= icon('printer', 20) ?></span>
                                <div><b>Tutanak önizleme bilgisi</b><small>Kurum adı, adres ve iletişim bilgileri arıza tutanağının üst ve alt bölümlerinde kullanılacaktır.</small></div>
                            </div>
                            <div class="settingsActions"><button class="btn btnPrimary" type="submit"><?= icon('save', 16) ?> Sistem Ayarlarını Kaydet</button></div>
                        </form>
                    </section>

                    <section class="settingsPanel" data-settings-panel="mail" id="mail">
                        <div class="settingsPanelHead">
                            <span class="settingsPanelIcon"><?= icon('mail', 20) ?></span>
                            <div><h2>E-posta / PHPMailer</h2><p>Bildirim e-postaları için SMTP bağlantı bilgilerini tanımlayın.</p></div>
                        </div>
                        <form method="post" action="assets/ajax/ayarlar-guncelle.php" class="settingsForm" autocomplete="off">
                            <?= csrf_field() ?><input type="hidden" name="section" value="mail">
                            <div class="settingsFormGrid">
                                <label class="field"><span class="fieldLabel">SMTP Sunucusu</span><input class="input" name="smtp_host" maxlength="180" placeholder="smtp.example.com" value="<?= e($systemSettings['smtp_host']) ?>"></label>
                                <label class="field"><span class="fieldLabel">SMTP Portu</span><input class="input" type="number" min="1" max="65535" name="smtp_port" value="<?= e($systemSettings['smtp_port']) ?>"></label>
                                <label class="field"><span class="fieldLabel">SMTP Kullanıcı Adı</span><input class="input" name="smtp_kullanici" maxlength="180" value="<?= e($systemSettings['smtp_kullanici']) ?>"></label>
                                <div class="field"><span class="fieldLabel">SMTP Şifresi</span><div class="input" style="display:flex;align-items:center;color:var(--muted)">config/env.local.php içindeki smtp_password alanından okunur.</div><small>Güvenlik nedeniyle SMTP şifresi veritabanına kaydedilmez.</small></div>
                                <label class="field"><span class="fieldLabel">Şifreleme</span><select class="select" name="smtp_sifreleme"><option value="tls" <?= $systemSettings['smtp_sifreleme'] === 'tls' ? 'selected' : '' ?>>TLS</option><option value="ssl" <?= $systemSettings['smtp_sifreleme'] === 'ssl' ? 'selected' : '' ?>>SSL</option><option value="none" <?= $systemSettings['smtp_sifreleme'] === 'none' ? 'selected' : '' ?>>Yok</option></select></label>
                                <label class="field"><span class="fieldLabel">Gönderen Adı</span><select class="select" name="smtp_gonderen_adi" required>
                                    <?php foreach (SMTP_SENDER_NAMES as $senderName): ?>
                                        <option value="<?= e($senderName) ?>" <?= $currentSenderName === $senderName ? 'selected' : '' ?>><?= e($senderName) ?></option>
                                    <?php endforeach; ?>
                                </select></label>
                                <label class="field formFull"><span class="fieldLabel">Gönderen E-posta</span><input class="input" type="email" name="smtp_gonderen_eposta" maxlength="180" value="<?= e($systemSettings['smtp_gonderen_eposta']) ?>"></label>
                            </div>
                            <div class="settingsNotice"><?= icon('mail', 18) ?><span>Önce SMTP bilgilerini kaydedin. Gmail veya Outlook kullanıyorsanız hesap şifresi yerine uygulama parolası gerekebilir.</span></div>
                            <div class="settingsActions"><button class="btn btnPrimary" type="submit"><?= icon('save', 16) ?> E-posta Ayarlarını Kaydet</button></div>
                        </form>
                        <form method="post" action="assets/ajax/test-mail.php" class="mailTestForm">
                            <?= csrf_field() ?>
                            <div class="mailTestCopy">
                                <span class="mailTestIcon"><?= icon('mail', 20) ?></span>
                                <div><b>SMTP bağlantısını test et</b><p>Kaydettiğiniz ayarlarla belirttiğiniz adrese deneme e-postası gönderilir.</p></div>
                            </div>
                            <label class="field mailTestField">
                                <span class="fieldLabel">Test E-posta Adresi</span>
                                <input class="input" type="email" name="test_eposta" maxlength="180" value="<?= e((string) ($profile['eposta'] ?? $currentUser['email'])) ?>" required>
                            </label>
                            <button class="btn btnDefault mailTestButton" type="submit"><?= icon('mail', 16) ?> Test Maili Gönder</button>
                        </form>
                    </section>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>
<div class="overlay" data-overlay></div>
<script src="assets/js/ayarlar.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
