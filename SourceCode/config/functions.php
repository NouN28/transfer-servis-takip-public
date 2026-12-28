<?php
declare(strict_types=1);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


function secure_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'lifetime' => 60 * 60 * 8,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function send_no_store_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function password_policy_error(string $password): ?string
{
    if (mb_strlen($password, 'UTF-8') < 12 || mb_strlen($password, 'UTF-8') > 128) {
        return 'Şifre 12 ile 128 karakter arasında olmalıdır.';
    }
    if (!preg_match('/[A-ZÇĞİÖŞÜ]/u', $password)) {
        return 'Şifre en az bir büyük harf içermelidir.';
    }
    if (!preg_match('/[a-zçğıöşü]/u', $password)) {
        return 'Şifre en az bir küçük harf içermelidir.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Şifre en az bir rakam içermelidir.';
    }
    if (!preg_match('/[^A-Za-z0-9ÇĞİÖŞÜçğıöşü]/u', $password)) {
        return 'Şifre en az bir özel karakter içermelidir.';
    }
    $weak = ['password', '123456', 'qwerty', 'admin', 'transferservis'];
    $lower = mb_strtolower($password, 'UTF-8');
    foreach ($weak as $piece) {
        if (str_contains($lower, $piece)) {
            return 'Şifre tahmin edilmesi kolay ifadeler içermemelidir.';
        }
    }
    return null;
}

function icon(string $name, int $size = 18, string $class = ''): string
{
    $paths = [
        'exchange' => '<path d="M7 7h11l-3-3m3 3-3 3"/><path d="M17 17H6l3 3m-3-3 3-3"/>',
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2"/><path d="M9 10h6M9 14h6"/>',
        'box' => '<path d="m3 7 9-4 9 4-9 4-9-4Z"/><path d="m3 7 9 4 9-4v10l-9 4-9-4V7Z"/><path d="M12 11v10"/>',
        'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
        'activity' => '<path d="M3 12h4l2-7 4 14 2-7h6"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.12 2.12-.06-.06a1.7 1.7 0 0 0-1.88-.34 1.7 1.7 0 0 0-1 1.55V20h-3v-.09a1.7 1.7 0 0 0-1-1.55 1.7 1.7 0 0 0-1.88.34l-.06.06-2.12-2.12.06-.06A1.7 1.7 0 0 0 7 14.7a1.7 1.7 0 0 0-1.55-1H5v-3h.09A1.7 1.7 0 0 0 6.64 9a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.12-2.12.06.06A1.7 1.7 0 0 0 10.3 5a1.7 1.7 0 0 0 1-1.55V3h3v.09A1.7 1.7 0 0 0 15.3 5a1.7 1.7 0 0 0 1.88-.34l.06-.06 2.12 2.12-.06.06A1.7 1.7 0 0 0 19 8.7a1.7 1.7 0 0 0 1.55 1H21v3h-.09A1.7 1.7 0 0 0 19.4 15Z"/>',
        'logout' => '<path d="M10 17l5-5-5-5M15 12H3"/><path d="M21 19V5a2 2 0 0 0-2-2h-6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'download' => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M5 21h14"/>',
        'file' => '<path d="M6 2h9l5 5v15H6z"/><path d="M14 2v6h6M9 13h6M9 17h6"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'eye' => '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'truck' => '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'list' => '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>',
        'chevron' => '<path d="m9 18 6-6-6-6"/>',
        'hourglass' => '<path d="M6 2h12M6 22h12M7 2c0 5 3 5 5 7 2-2 5-2 5-7M7 22c0-5 3-5 5-7 2 2 5 2 5 7"/>',
        'tools' => '<path d="m14.7 6.3 3-3a4 4 0 0 1-5 5l-7.5 7.5a2 2 0 1 0 2.8 2.8l7.5-7.5a4 4 0 0 1 5-5l-3 3"/><path d="m4 4 6 6"/>',
        'close' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'printer' => '<path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v7H6z"/><path d="M18 12h.01"/>',
        'arrow-left' => '<path d="m15 18-6-6 6-6"/><path d="M9 12h12"/>',
        'map-pin' => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'user-check' => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><path d="m16 11 2 2 4-5"/>',
        'lock' => '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'bell' => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
        'building' => '<path d="M3 21h18M5 21V5l7-3v19M19 21V9l-7-2"/><path d="M8 8h1M8 12h1M8 16h1M15 12h1M15 16h1"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'save' => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/>',
        'camera' => '<path d="M14.5 4 16 7h3a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h3l1.5-3Z"/><circle cx="12" cy="13" r="3"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'wrench' => '<path d="M14.7 6.3a4 4 0 0 0 4.9 4.9L12 18.8a2.1 2.1 0 1 1-3-3l7.6-7.6a4 4 0 0 0-4.9-4.9l2.2 2.2-2.8 2.8-2.2-2.2"/>',
    ];
    $body = $paths[$name] ?? $paths['tools'];
    return sprintf(
        '<svg class="%s" width="%d" height="%d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%s</svg>',
        e($class),
        $size,
        $size,
        $body
    );
}

function status_label(string $status): string
{
    return [
        'beklemede' => 'Onay Bekliyor',
        'onaylandi' => 'Onaylandı',
        'yolda' => 'Yolda',
        'teslim' => 'Teslim Edildi',
        'reddedildi' => 'Reddedildi',
    ][$status] ?? ucfirst($status);
}

function service_status_label(string $status): string
{
    return [
        'bekliyor' => 'İstanbul Sevki Bekleniyor',
        'teslim_alindi' => 'İstanbul Teslim Aldı',
        'tamirde' => 'İnceleme / Tamir Sürecinde',
        'islemler_tamamlandi' => 'Tamir İşlemleri Tamamlandı',
        'geri_yolda' => 'İle Geri Yolda',
        'tamamlandi' => 'Süreç Tamamlandı',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function repair_status_label(string $status): string
{
    return [
        'inceleme_bekliyor' => 'İnceleme Bekliyor',
        'inceleniyor' => 'İnceleniyor',
        'parca_bekliyor' => 'Parça Bekliyor',
        'tamir_edildi' => 'Tamir Edildi',
        'tamir_edilemedi' => 'Tamir Edilemedi',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function service_after_action_label(?string $action): string
{
    return [
        'ile_geri_gonder' => 'İle Geri Gönderilecek',
        'istanbul_stok' => 'İstanbul Stoğa Alındı',
    ][(string) $action] ?? '—';
}

function status_class(string $status): string
{
    return match ($status) {
        'beklemede' => 'stWarn',
        'yolda' => 'stInfo',
        'reddedildi' => 'stDanger',
        default => 'stOk',
    };
}

function status_badge(string $status): string
{
    return '<span class="st ' . status_class($status) . '">' . e(status_label($status)) . '</span>';
}

function shipment_photo_status_label(string $status): string
{
    return [
        'bekleniyor' => 'Sevk Fotoğrafı Bekleniyor',
        'onay_bekliyor' => 'Fotoğraf Onayı Bekliyor',
        'duzeltme_gerekli' => 'Fotoğraf Yenilenmeli',
        'onaylandi' => 'Fotoğraf Onaylandı',
        'iptal' => 'Sevk İptal Edildi',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function shipment_photo_status_class(string $status): string
{
    return match ($status) {
        'onaylandi' => 'stOk',
        'duzeltme_gerekli', 'iptal' => 'stDanger',
        'onay_bekliyor' => 'stInfo',
        default => 'stWarn',
    };
}

function shipment_photo_status_badge(string $status): string
{
    return '<span class="st ' . shipment_photo_status_class($status) . '">'
        . e(shipment_photo_status_label($status)) . '</span>';
}

function shipment_photo_rejection_label(?string $reason): string
{
    return match ((string) $reason) {
        'fotograf_duzgun_degil' => 'Fotoğraf düzgün çekilmemiş',
        'transfer_iptali' => 'Transfer iptali',
        'ariza_iptali' => 'Arıza iptali',
        default => '—',
    };
}

function progress_segments(string $status): array
{
    return match ($status) {
        'beklemede' => ['ok', 'active', '', ''],
        'onaylandi' => ['ok', 'ok', '', ''],
        'yolda' => ['ok', 'ok', 'active', ''],
        'teslim' => ['ok', 'ok', 'ok', 'ok'],
        'reddedildi' => ['ok', 'red', '', ''],
        default => ['', '', '', ''],
    };
}

function progress_flow(string $status): string
{
    $html = '<span class="flow" title="' . e(status_label($status)) . '">';
    foreach (progress_segments($status) as $segment) {
        $html .= '<i class="flowSeg ' . ($segment !== '' ? 'flow-' . $segment : '') . '"></i>';
    }
    return $html . '</span>';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $letters = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $letters .= mb_substr($part, 0, 1, 'UTF-8');
    }
    return mb_strtoupper($letters ?: '?', 'UTF-8');
}

function role_label(string $role): string
{
    return $role === 'admin' ? 'Sistem Yöneticisi' : 'İl Sorumlusu';
}

function format_date_tr(?string $date, string $format = 'd.m.Y'): string
{
    if ($date === null || $date === '') {
        return '—';
    }

    try {
        return (new DateTimeImmutable($date))->setTimezone(new DateTimeZone('Europe/Istanbul'))->format($format);
    } catch (Throwable) {
        return $date;
    }
}

function time_ago_tr(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }

    try {
        $then = new DateTimeImmutable($date);
        $now = new DateTimeImmutable('now');
        $seconds = max(0, $now->getTimestamp() - $then->getTimestamp());

        if ($seconds < 60) {
            return 'az önce';
        }
        if ($seconds < 3600) {
            return floor($seconds / 60) . ' dk önce';
        }
        if ($seconds < 86400) {
            return floor($seconds / 3600) . ' sa önce';
        }
        if ($seconds < 604800) {
            return floor($seconds / 86400) . ' gün önce';
        }

        return format_date_tr($date);
    } catch (Throwable) {
        return $date;
    }
}

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        secure_session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_is_valid(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals((string) $_SESSION['csrf_token'], $token);
}


function app_environment(): string
{
    global $environment;
    return isset($environment) && is_string($environment) && $environment !== ''
        ? $environment
        : 'production';
}

function app_is_production(): bool
{
    return app_environment() === 'production';
}

function app_log_error(Throwable $exception, string $context = ''): void
{
    $prefix = $context !== '' ? '[' . $context . '] ' : '';
    error_log($prefix . $exception->getMessage() . ' in ' . $exception->getFile() . ':' . $exception->getLine());
}

function app_user_error_message(Throwable $exception, string $fallback = 'İşlem şu anda tamamlanamıyor. Lütfen tekrar deneyin.'): string
{
    // Kullanıcı/form doğrulama hatalarını production ortamında da açık göster.
    // DB/teknik hatalar ise güvenlik için genel mesajla saklanır ve loga düşer.
    if ($exception instanceof InvalidArgumentException) {
        return $exception->getMessage();
    }

    if (app_is_production()) {
        app_log_error($exception, 'user-facing-error');
        return $fallback;
    }

    return $exception->getMessage();
}

function send_security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'; connect-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'");

    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function require_admin_access(array $user): void
{
    if (($user['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Bu sayfayı görüntülemek için yönetici yetkisi gerekir.');
    }
}

function flash_set(string $type, string $message): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        secure_session_start();
    }

    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message,
    ];
}

function flash_pull(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        secure_session_start();
    }

    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function redirect_to(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function action_label(string $action): string
{
    return match ($action) {
        'olusturuldu' => 'Talep oluşturuldu',
        'onaylandi' => 'Talep onaylandı',
        'reddedildi' => 'Talep reddedildi',
        'yola_cikti' => 'Talep yola çıktı',
        'teslim_alindi' => 'Talep teslim alındı',
        'duzenlendi' => 'Talep düzenlendi',
        'sevk_fotografi_gonderildi' => 'Sevk fotoğrafı onaya gönderildi',
        'sevk_fotografi_onaylandi' => 'Sevk fotoğrafı onaylandı',
        'sevk_fotografi_reddedildi' => 'Sevk fotoğrafı yenilenmek üzere reddedildi',
        'transfer_iptal_edildi' => 'Transfer iptal edildi',
        'ariza_iptal_edildi' => 'Arıza talebi iptal edildi',
        'istanbul_teslim_aldi' => 'İstanbul teslim aldı',
        'tamir_kaydi_guncellendi' => 'Cihaz tamir kaydı güncellendi',
        'tamir_sureci_baslatildi' => 'Tamir süreci başlatıldı',
        'geri_kargolandi' => 'İle geri kargolandı',
        'surec_tamamlandi' => 'Arıza süreci tamamlandı',
        default => ucfirst(str_replace('_', ' ', $action)),
    };
}
