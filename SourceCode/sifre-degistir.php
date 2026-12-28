<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/logger.php';

$error = null;
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = (string) ($_POST['mevcut_sifre'] ?? '');
    $newPassword = (string) ($_POST['yeni_sifre'] ?? '');
    $newPasswordRepeat = (string) ($_POST['yeni_sifre_tekrar'] ?? '');

    try {
        if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
        }
        if ($newPassword !== $newPasswordRepeat) {
            throw new InvalidArgumentException('Yeni şifreler eşleşmiyor.');
        }
        $policyError = password_policy_error($newPassword);
        if ($policyError !== null) {
            throw new InvalidArgumentException($policyError);
        }
        $profile = db_one('SELECT sifre_hash FROM public.profiles WHERE id = $1', [(string) $currentUser['id']]);
        if ($profile === null || empty($profile['sifre_hash']) || !password_verify($currentPassword, (string) $profile['sifre_hash'])) {
            throw new RuntimeException('Mevcut şifreniz doğru değil.');
        }
        if (password_verify($newPassword, (string) $profile['sifre_hash'])) {
            throw new InvalidArgumentException('Yeni şifre mevcut şifrenizden farklı olmalıdır.');
        }

        db_query(
            'UPDATE public.profiles
             SET sifre_hash = $1, sifre_degistirme_zorunlu = false, updated_at = NOW()
             WHERE id = $2',
            [password_hash($newPassword, PASSWORD_DEFAULT), (string) $currentUser['id']]
        );
        $_SESSION['user']['must_change_password'] = false;
        system_log_add(
            (string) $currentUser['id'],
            'sifre_degistirildi',
            'Kullanıcı zorunlu şifre değişikliğini tamamladı.',
            'kullanici',
            (string) $currentUser['id'],
            'zorunlu_sifre_degistirme',
            null,
            ['sifre_degistirildi' => true]
        );
        flash_set('success', 'Şifreniz güncellendi. Sistemi kullanmaya devam edebilirsiniz.');
        redirect_to('dashboard.php');
    } catch (Throwable $exception) {
        app_log_error($exception, 'forced-password-change');
        $error = app_user_error_message($exception);
    }
}

$pageTitle = 'Şifre Değiştir';
$pageCss = 'login.css';
?>
<!doctype html>
<html lang="tr">
<head><?php require __DIR__ . '/layout/components/head/head.php'; ?></head>
<body>
<div class="loginPage">
    <form class="loginCard" method="post" novalidate>
        <div class="loginBrand">
            <span class="loginLogo"><?= icon('lock', 22) ?></span>
            <span>
                <span class="brandName" style="color:var(--ink)">Şifre Değiştir</span>
                <span class="brandSub" style="color:var(--muted)">Güvenlik Kontrolü</span>
            </span>
        </div>
        <div class="loginHint">Bu hesap için güvenlik nedeniyle yeni şifre belirlenmesi gerekiyor.</div>
        <?php if ($error !== null): ?>
            <div class="loginHint" style="border-color:#efb4ad;background:#fbeae8;color:#9f2f22"><?= e($error) ?></div>
        <?php endif; ?>
        <?= csrf_field() ?>
        <label class="field"><span class="fieldLabel">Mevcut Şifre *</span><input class="input" type="password" name="mevcut_sifre" autocomplete="current-password" required></label>
        <label class="field"><span class="fieldLabel">Yeni Şifre *</span><input class="input" type="password" name="yeni_sifre" autocomplete="new-password" required><small>En az 12 karakter; büyük harf, küçük harf, rakam ve özel karakter içermelidir.</small></label>
        <label class="field"><span class="fieldLabel">Yeni Şifre Tekrar *</span><input class="input" type="password" name="yeni_sifre_tekrar" autocomplete="new-password" required></label>
        <button class="btn btnPrimary" type="submit">Şifreyi Güncelle</button>
    </form>
</div>
</body>
</html>
