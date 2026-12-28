<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/functions.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/data.php';
require_once __DIR__ . '/../../config/settings.php';
require_once __DIR__ . '/../../config/logger.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Yalnızca POST isteği kabul edilir.');
}

$section = trim((string) ($_POST['section'] ?? 'profile'));
$redirect = '../../ayarlar.php#' . rawurlencode($section);
$logType = 'ayar_guncellendi';
$logDescription = 'Ayarlar güncellendi.';
$oldData = null;
$newData = null;

if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
    system_log_add((string) $currentUser['id'], $logType, 'Ayar güncelleme isteği CSRF doğrulamasında reddedildi.', 'ayar', null, $section, null, null, false, 'Oturum doğrulaması başarısız.');
    flash_set('error', 'Oturum doğrulaması başarısız. Lütfen tekrar deneyin.');
    redirect_to($redirect);
}

try {
    switch ($section) {
        case 'profile':
            $logType = 'profil_guncellendi';
            $logDescription = 'Kullanıcı profil bilgilerini güncelledi.';
            $name = trim((string) ($_POST['ad_soyad'] ?? ''));
            $email = mb_strtolower(trim((string) ($_POST['eposta'] ?? '')), 'UTF-8');

            if (mb_strlen($name, 'UTF-8') < 3 || mb_strlen($name, 'UTF-8') > 50) {
                throw new InvalidArgumentException('Ad soyad 3 ile 50 karakter arasında olmalıdır.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 100) {
                throw new InvalidArgumentException('Geçerli bir e-posta adresi girin.');
            }

            $oldData = db_one('SELECT ad_soyad, eposta FROM public.profiles WHERE id = $1', [(string) $currentUser['id']]);
            $duplicate = db_value(
                'SELECT COUNT(*) FROM public.profiles WHERE LOWER(eposta) = LOWER($1) AND id <> $2',
                [$email, (string) $currentUser['id']]
            );
            if ((int) $duplicate > 0) {
                throw new RuntimeException('Bu e-posta adresi başka bir kullanıcı tarafından kullanılıyor.');
            }

            db_query(
                'UPDATE public.profiles SET ad_soyad = $1, eposta = $2, updated_at = now() WHERE id = $3',
                [$name, $email, (string) $currentUser['id']]
            );
            $newData = ['ad_soyad' => $name, 'eposta' => $email];
            $_SESSION['user']['name'] = $name;
            $_SESSION['user']['email'] = $email;
            flash_set('success', 'Profil bilgileriniz güncellendi.');
            break;

        case 'security':
            $logType = 'sifre_degistirildi';
            $logDescription = 'Kullanıcı hesap şifresini değiştirdi.';
            $currentPassword = (string) ($_POST['mevcut_sifre'] ?? '');
            $newPassword = (string) ($_POST['yeni_sifre'] ?? '');
            $newPasswordRepeat = (string) ($_POST['yeni_sifre_tekrar'] ?? '');

            $profile = db_one('SELECT sifre_hash FROM public.profiles WHERE id = $1', [(string) $currentUser['id']]);
            if ($profile === null || empty($profile['sifre_hash']) || !password_verify($currentPassword, (string) $profile['sifre_hash'])) {
                throw new RuntimeException('Mevcut şifreniz doğru değil.');
            }
            $policyError = password_policy_error($newPassword);
            if ($policyError !== null) {
                throw new InvalidArgumentException($policyError);
            }
            if ($newPassword !== $newPasswordRepeat) {
                throw new InvalidArgumentException('Yeni şifreler eşleşmiyor.');
            }
            if (password_verify($newPassword, (string) $profile['sifre_hash'])) {
                throw new InvalidArgumentException('Yeni şifre mevcut şifrenizden farklı olmalıdır.');
            }

            db_query(
                'UPDATE public.profiles SET sifre_hash = $1, sifre_degistirme_zorunlu = false, updated_at = now() WHERE id = $2',
                [password_hash($newPassword, PASSWORD_DEFAULT), (string) $currentUser['id']]
            );
            $newData = ['sifre_degistirildi' => true];
            flash_set('success', 'Şifreniz başarıyla değiştirildi.');
            break;

        case 'notifications':
            $logType = 'bildirim_ayarlari_guncellendi';
            $logDescription = 'Kullanıcı bildirim tercihlerini güncelledi.';
            $oldData = user_notification_settings((string) $currentUser['id']);
            $newData = [
                'talep_onaylandi' => isset($_POST['talep_onaylandi']),
                'talep_reddedildi' => isset($_POST['talep_reddedildi']),
                'kargo_yola_cikti' => isset($_POST['kargo_yola_cikti']),
                'teslim_alindi' => isset($_POST['teslim_alindi']),
            ];
            save_user_notification_settings((string) $currentUser['id'], $newData);
            flash_set('success', 'Bildirim tercihleriniz kaydedildi.');
            break;

        case 'system':
            $logType = 'sistem_ayarlari_guncellendi';
            $logDescription = 'Yönetici sistem ve tutanak ayarlarını güncelledi.';
            if (!user_is_admin($currentUser)) {
                throw new RuntimeException('Sistem ayarlarını yalnızca admin değiştirebilir.');
            }

            $oldSettings = system_settings();
            $newData = [
                'kurum_adi' => mb_substr(trim((string) ($_POST['kurum_adi'] ?? '')), 0, 120, 'UTF-8'),
                'kurum_adresi' => mb_substr(trim((string) ($_POST['kurum_adresi'] ?? '')), 0, 500, 'UTF-8'),
                'kurum_telefon' => mb_substr(trim((string) ($_POST['kurum_telefon'] ?? '')), 0, 40, 'UTF-8'),
                'kurum_eposta' => mb_substr(trim((string) ($_POST['kurum_eposta'] ?? '')), 0, 180, 'UTF-8'),
                'kurum_logo_yolu' => mb_substr(trim((string) ($_POST['kurum_logo_yolu'] ?? '')), 0, 250, 'UTF-8'),
                'ariza_kargo_hedefi' => mb_substr(trim((string) ($_POST['ariza_kargo_hedefi'] ?? '')), 0, 160, 'UTF-8'),
            ];
            $oldData = array_intersect_key($oldSettings, $newData);

            if ($newData['kurum_adi'] === '') {
                throw new InvalidArgumentException('Kurum adı boş bırakılamaz.');
            }
            if ($newData['kurum_eposta'] !== '' && !filter_var($newData['kurum_eposta'], FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Kurum e-posta adresi geçerli değil.');
            }
            if ($newData['ariza_kargo_hedefi'] === '') {
                throw new InvalidArgumentException('Arıza kargo hedefi boş bırakılamaz.');
            }

            save_system_settings($newData);
            flash_set('success', 'Sistem ve tutanak ayarları güncellendi.');
            break;

        case 'mail':
            $logType = 'smtp_ayarlari_guncellendi';
            $logDescription = 'Yönetici SMTP ayarlarını güncelledi.';
            if (!user_is_admin($currentUser)) {
                throw new RuntimeException('E-posta ayarlarını yalnızca admin değiştirebilir.');
            }

            $port = (int) ($_POST['smtp_port'] ?? 587);
            $encryption = (string) ($_POST['smtp_sifreleme'] ?? 'tls');
            if ($port < 1 || $port > 65535) {
                throw new InvalidArgumentException('SMTP portu 1 ile 65535 arasında olmalıdır.');
            }
            if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
                throw new InvalidArgumentException('Geçersiz SMTP şifreleme seçeneği.');
            }

            $senderEmail = trim((string) ($_POST['smtp_gonderen_eposta'] ?? ''));
            if ($senderEmail !== '' && !filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Gönderen e-posta adresi geçerli değil.');
            }
            $senderName = trim((string) ($_POST['smtp_gonderen_adi'] ?? ''));
            if (!in_array($senderName, SMTP_SENDER_NAMES, true)) {
                throw new InvalidArgumentException('Geçerli bir gönderen adı seçin.');
            }

            $currentSettings = system_settings();

            $oldData = [
                'smtp_host' => $currentSettings['smtp_host'],
                'smtp_port' => $currentSettings['smtp_port'],
                'smtp_kullanici' => $currentSettings['smtp_kullanici'],
                'smtp_sifreleme' => $currentSettings['smtp_sifreleme'],
                'smtp_gonderen_eposta' => $currentSettings['smtp_gonderen_eposta'],
                'smtp_gonderen_adi' => $currentSettings['smtp_gonderen_adi'],
            ];
            $newData = [
                'smtp_host' => mb_substr(trim((string) ($_POST['smtp_host'] ?? '')), 0, 180, 'UTF-8'),
                'smtp_port' => (string) $port,
                'smtp_kullanici' => mb_substr(trim((string) ($_POST['smtp_kullanici'] ?? '')), 0, 180, 'UTF-8'),
                'smtp_sifreleme' => $encryption,
                'smtp_gonderen_eposta' => mb_substr($senderEmail, 0, 180, 'UTF-8'),
                'smtp_gonderen_adi' => $senderName,
            ];

            save_system_settings($newData + ['smtp_sifre' => '']);
            flash_set('success', 'PHPMailer/SMTP ayarları kaydedildi. SMTP şifresi güvenlik nedeniyle config/env.local.php veya SMTP_PASSWORD ortam değişkeninden okunur.');
            break;

        default:
            throw new InvalidArgumentException('Geçersiz ayar bölümü.');
    }

    system_log_add(
        (string) $currentUser['id'],
        $logType,
        $logDescription,
        $section === 'profile' || $section === 'security' || $section === 'notifications' ? 'kullanici' : 'ayar',
        $section === 'profile' || $section === 'security' || $section === 'notifications' ? (string) $currentUser['id'] : null,
        $section,
        $oldData,
        $newData
    );
} catch (Throwable $exception) {
    system_log_add(
        (string) $currentUser['id'],
        $logType,
        'Ayar güncelleme işlemi başarısız oldu.',
        $section === 'profile' || $section === 'security' || $section === 'notifications' ? 'kullanici' : 'ayar',
        $section === 'profile' || $section === 'security' || $section === 'notifications' ? (string) $currentUser['id'] : null,
        $section,
        $oldData,
        $newData,
        false,
        $exception->getMessage()
    );
    flash_set('error', app_user_error_message($exception));
}

redirect_to($redirect);
