<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/functions.php';
require_once __DIR__ . '/../../config/data.php';
require_once __DIR__ . '/../../helpers/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Yalnızca POST isteği kabul edilir.');
}

if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
    flash_set('error', 'Oturum doğrulaması başarısız. Lütfen tekrar deneyin.');
    redirect_to('../../ayarlar.php#mail');
}

if (!user_is_admin($currentUser)) {
    flash_set('error', 'Test e-postasını yalnızca admin gönderebilir.');
    redirect_to('../../ayarlar.php#mail');
}

$recipientEmail = mb_strtolower(trim((string) ($_POST['test_eposta'] ?? '')), 'UTF-8');
if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
    flash_set('error', 'Geçerli bir test e-posta adresi girin.');
    redirect_to('../../ayarlar.php#mail');
}

try {
    $safeName = htmlspecialchars((string) ($currentUser['name'] ?? 'Yönetici'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeDate = htmlspecialchars(date('d.m.Y H:i'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mailSettings = system_settings();
    $senderName = in_array((string) ($mailSettings['smtp_gonderen_adi'] ?? ''), SMTP_SENDER_NAMES, true)
        ? (string) $mailSettings['smtp_gonderen_adi']
        : SMTP_SENDER_NAMES[0];
    $safeSenderName = htmlspecialchars($senderName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $body = '<!doctype html><html lang="tr"><body style="margin:0;background:#f3f6fa;font-family:Arial,sans-serif;color:#172033">'
        . '<div style="max-width:620px;margin:32px auto;background:#fff;border:1px solid #dfe7ef;border-radius:14px;overflow:hidden">'
        . '<div style="padding:22px 26px;background:#0b5fa5;color:#fff"><h1 style="margin:0;font-size:21px">' . $safeSenderName . '</h1><p style="margin:6px 0 0;font-size:13px;opacity:.86">PHPMailer bağlantı testi</p></div>'
        . '<div style="padding:26px"><h2 style="margin:0 0 12px;font-size:18px">Test e-postası başarıyla gönderildi</h2>'
        . '<p style="line-height:1.65;margin:0 0 14px">Merhaba ' . $safeName . ', SMTP ve PHPMailer yapılandırmanız çalışıyor.</p>'
        . '<div style="padding:13px 15px;background:#f4f8fc;border-radius:9px;font-size:13px"><b>Test zamanı:</b> ' . $safeDate . '</div>'
        . '<p style="margin:20px 0 0;color:#6f7b90;font-size:12px">Bu ileti Ayarlar &gt; E-posta / PHPMailer bölümündeki test düğmesiyle gönderildi.</p></div></div></body></html>';

    send_system_mail(
        $recipientEmail,
        (string) ($currentUser['name'] ?? 'Yönetici'),
        $senderName . ' PHPMailer Testi',
        $body,
        $senderName . ' PHPMailer testi başarılı. Test zamanı: ' . date('d.m.Y H:i')
    );

    flash_set('success', 'Test e-postası ' . $recipientEmail . ' adresine gönderildi.');
} catch (Throwable $exception) {
    flash_set('error', app_user_error_message($exception));
}

redirect_to('../../ayarlar.php#mail');
