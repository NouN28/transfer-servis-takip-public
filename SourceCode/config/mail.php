<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/env.php';

/** @return array<string, string|int> */
function mail_configuration(): array
{
    global $smtpPassword;
    $settings = system_settings();
    return [
        'host' => $settings['smtp_host'],
        'port' => (int) ($settings['smtp_port'] !== '' ? $settings['smtp_port'] : 587),
        'username' => $settings['smtp_kullanici'],
        'password' => $smtpPassword,
        'encryption' => $settings['smtp_sifreleme'],
        'from_email' => $settings['smtp_gonderen_eposta'],
        'from_name' => $settings['smtp_gonderen_adi'],
    ];
}
