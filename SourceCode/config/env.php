<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Istanbul');

/**
 * Ortam ayarları
 *
 * Üretim ortamında mümkünse gerçek bilgileri işletim sistemi ortam değişkenleriyle
 * veya config/env.local.php dosyasıyla verin. env.local.php dosyası .gitignore'a
 * eklidir; proje tesliminde/versiyon kontrolünde paylaşılmamalıdır.
 */
$environment = getenv('APP_ENV') ?: 'production'; // development | production
const PROJECT_NAME = 'İller Arası Transfer ve Servis Takip Sistemi';
const PROJECT_LABEL = 'Transfer ve Servis Takibi';
const PROJECT_TAGLINE = 'İller Arası Talep ve Stok';

$localEnv = [];
$localEnvFile = __DIR__ . '/env.local.php';
if (is_file($localEnvFile)) {
    $loadedLocalEnv = require $localEnvFile;
    if (is_array($loadedLocalEnv)) {
        $localEnv = $loadedLocalEnv;
    }
}

$envValue = static function (string $key, string $localKey, string $default = '') use ($localEnv): string {
    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return (string) $value;
    }
    if (array_key_exists($localKey, $localEnv) && (string) $localEnv[$localKey] !== '') {
        return (string) $localEnv[$localKey];
    }
    return $default;
};

$pgHost = $envValue('PGHOST', 'pg_host', '127.0.0.1');
$pgPort = $envValue('PGPORT', 'pg_port', '5432');
$pgDatabase = $envValue('PGDATABASE', 'pg_database', 'site_donem');
$pgUser = $envValue('PGUSER', 'pg_user', 'postgres');
$pgPassword = $envValue('PGPASSWORD', 'pg_password', '');
$smtpPassword = $envValue('SMTP_PASSWORD', 'smtp_password', '');

$isProduction = $environment === 'production';
ini_set('display_errors', $isProduction ? '0' : '1');
ini_set('display_startup_errors', $isProduction ? '0' : '1');
ini_set('log_errors', '1');
$logDirectory = dirname(__DIR__) . '/storage/logs';
if (!is_dir($logDirectory)) {
    @mkdir($logDirectory, 0775, true);
}
ini_set('error_log', $logDirectory . '/error.log');
