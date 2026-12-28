<?php
declare(strict_types=1);

require_once __DIR__ . '/config/env.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/logger.php';

send_security_headers();
send_no_store_headers();
secure_session_start();

if (!empty($_SESSION['user'])) {
    header('Location: ' . (!empty($_SESSION['user']['must_change_password']) ? 'sifre-degistir.php' : 'dashboard.php'));
    exit;
}

function login_throttle_key(string $email): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    return hash('sha256', mb_strtolower(trim($email), 'UTF-8') . '|' . $ip);
}

function login_throttle_check(string $email): ?string
{
    $row = db_one(
        'SELECT attempts, locked_until
         FROM public.login_guvenlik
         WHERE identifier = $1
         LIMIT 1',
        [login_throttle_key($email)]
    );
    if ($row === null || empty($row['locked_until'])) {
        return null;
    }
    try {
        $lockedUntil = new DateTimeImmutable((string) $row['locked_until']);
        if ($lockedUntil > new DateTimeImmutable('now')) {
            return 'Çok fazla hatalı giriş denemesi yapıldı. Lütfen birkaç dakika sonra tekrar deneyin.';
        }
    } catch (Throwable) {
        return null;
    }
    return null;
}

function login_throttle_fail(string $email): void
{
    db_query(
        'INSERT INTO public.login_guvenlik (identifier, attempts, locked_until, last_attempt_at)
         VALUES ($1, 1, NULL, NOW())
         ON CONFLICT (identifier) DO UPDATE SET
            attempts = CASE
                WHEN public.login_guvenlik.locked_until IS NOT NULL
                 AND public.login_guvenlik.locked_until < NOW()
                THEN 1
                ELSE public.login_guvenlik.attempts + 1
            END,
            locked_until = CASE
                WHEN (
                    CASE
                        WHEN public.login_guvenlik.locked_until IS NOT NULL
                         AND public.login_guvenlik.locked_until < NOW()
                        THEN 1
                        ELSE public.login_guvenlik.attempts + 1
                    END
                ) >= 5 THEN NOW() + INTERVAL \'10 minutes\'
                ELSE NULL
            END,
            last_attempt_at = NOW()',
        [login_throttle_key($email)]
    );
}

function login_throttle_success(string $email): void
{
    db_query('DELETE FROM public.login_guvenlik WHERE identifier = $1', [login_throttle_key($email)]);
}


function login_log_attempt(?array $profile, string $email, bool $successful, string $reason): void
{
    $email = mb_substr(trim($email), 0, 120, 'UTF-8');
    $profileId = is_array($profile) && !empty($profile['id']) ? (string) $profile['id'] : null;
    $role = is_array($profile) && isset($profile['rol']) ? (string) $profile['rol'] : null;
    $name = is_array($profile) && isset($profile['ad_soyad']) ? (string) $profile['ad_soyad'] : null;

    system_log_add(
        $profileId,
        $successful ? 'giris_basarili' : 'giris_basarisiz',
        $successful ? 'Kullanıcı sisteme giriş yaptı.' : 'Giriş denemesi başarısız oldu.',
        'oturum',
        null,
        $email !== '' ? $email : null,
        null,
        [
            'eposta' => $email !== '' ? $email : null,
            'ad_soyad' => $name,
            'rol' => $role,
            'sonuc' => $successful ? 'başarılı' : 'başarısız',
            'neden' => $successful ? null : $reason,
        ],
        $successful,
        $successful ? null : $reason
    );
}

$error = null;
$email = trim((string) ($_POST['email'] ?? 'yonetim@example.test'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
        login_log_attempt(null, $email, false, 'CSRF doğrulaması başarısız.');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'E-posta ve şifre alanlarını kontrol edin.';
        login_log_attempt(null, $email, false, 'E-posta veya şifre alanı geçersiz.');
    } else {
        try {
            $throttleError = login_throttle_check($email);
            if ($throttleError !== null) {
                $error = $throttleError;
                login_log_attempt(null, $email, false, 'Çok fazla hatalı giriş denemesi nedeniyle geçici kilit.');
            } else {
                $profile = db_one(
                    'SELECT id, ad_soyad, eposta, sifre_hash, rol::text AS rol, aktif, sifre_degistirme_zorunlu
                     FROM public.profiles
                     WHERE LOWER(eposta) = LOWER($1)
                     LIMIT 1',
                    [$email]
                );

                if ($profile === null || $profile['aktif'] !== 't') {
                    login_throttle_fail($email);
                    $reason = $profile === null ? 'Kullanıcı bulunamadı.' : 'Kullanıcı pasif durumda.';
                    login_log_attempt(is_array($profile) ? $profile : null, $email, false, $reason);
                    $error = 'E-posta veya şifre hatalı.';
                } elseif (empty($profile['sifre_hash'])) {
                    login_throttle_fail($email);
                    login_log_attempt($profile, $email, false, 'Kullanıcı için PHP şifresi tanımlı değil.');
                    $error = 'Bu kullanıcı için henüz PHP şifresi belirlenmemiş.';
                } elseif (!password_verify($password, (string) $profile['sifre_hash'])) {
                    login_throttle_fail($email);
                    login_log_attempt($profile, $email, false, 'Şifre hatalı.');
                    $error = 'E-posta veya şifre hatalı.';
                } else {
                    login_throttle_success($email);
                    session_regenerate_id(true);
                    $_SESSION['user'] = [
                        'id' => (string) $profile['id'],
                        'name' => (string) $profile['ad_soyad'],
                        'role' => (string) $profile['rol'],
                        'role_label' => role_label((string) $profile['rol']),
                        'email' => (string) $profile['eposta'],
                        'must_change_password' => $profile['sifre_degistirme_zorunlu'] === 't',
                    ];
                    login_log_attempt($profile, $email, true, 'Başarılı giriş.');
                    header('Location: ' . (!empty($_SESSION['user']['must_change_password']) ? 'sifre-degistir.php' : 'dashboard.php'));
                    exit;
                }
            }
        } catch (Throwable $exception) {
            app_log_error($exception, 'login');
            $error = 'Giriş işlemi şu anda tamamlanamıyor.';
        }
    }
}

$pageTitle = 'Giriş';
$pageCss = 'login.css';
?>
<!doctype html>
<html lang="tr">
<head><?php require __DIR__ . '/layout/components/head/head.php'; ?></head>
<body>
<div class="loginPage">
    <form class="loginCard" method="post" novalidate>
        <div class="loginBrand">
            <span class="loginLogo"><?= icon('exchange', 22) ?></span>
            <span>
                <span class="brandName" style="color:var(--ink)"><?= e(PROJECT_LABEL) ?></span>
                <span class="brandSub" style="color:var(--muted)"><?= e(PROJECT_TAGLINE) ?></span>
            </span>
        </div>

        <?php if ($error !== null): ?>
            <div class="loginHint" style="border-color:#efb4ad;background:#fbeae8;color:#9f2f22"><?= e($error) ?></div>
        <?php endif; ?>

        <?= csrf_field() ?>
        <label class="field">
            <span class="fieldLabel">E-posta *</span>
            <input class="input" type="email" name="email" placeholder="ad@example.test" value="<?= e($email) ?>" autocomplete="username" required>
        </label>
        <label class="field">
            <span class="fieldLabel">Şifre *</span>
            <input class="input" type="password" name="password" placeholder="••••••••" autocomplete="current-password" required>
        </label>
        <button class="btn btnPrimary" type="submit">Giriş Yap</button>
    </form>
</div>
</body>
</html>
