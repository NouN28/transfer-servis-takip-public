<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../config/mail.php';

/**
 * Composer ile kurulan PHPMailer autoload dosyasını yükler.
 */
function mailer_load_library(): void
{
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException(
            'PHPMailer bulunamadı. Proje ana klasöründe "composer require phpmailer/phpmailer" komutunu çalıştırın.'
        );
    }

    require_once $autoload;

    if (!class_exists(PHPMailer::class)) {
        throw new RuntimeException('PHPMailer sınıfı yüklenemedi. vendor klasörünü ve Composer kurulumunu kontrol edin.');
    }
}

/** @param array<string, string|int> $config */
function mailer_validate_configuration(array $config): void
{
    $required = [
        'host' => 'SMTP sunucusu',
        'username' => 'SMTP kullanıcı adı',
        'password' => 'SMTP şifresi',
        'from_email' => 'Gönderen e-posta',
        'from_name' => 'Gönderen adı',
    ];

    foreach ($required as $key => $label) {
        if (trim((string) ($config[$key] ?? '')) === '') {
            throw new RuntimeException($label . ' boş bırakılamaz. Önce e-posta ayarlarını kaydedin.');
        }
    }

    if (!filter_var((string) $config['from_email'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Gönderen e-posta adresi geçerli değil.');
    }

    $port = (int) ($config['port'] ?? 0);
    if ($port < 1 || $port > 65535) {
        throw new RuntimeException('SMTP portu geçerli değil.');
    }
}

function mailer_write_error_log(string $message): void
{
    $line = sprintf("[%s] %s%s", date('Y-m-d H:i:s'), $message, PHP_EOL);
    @file_put_contents(__DIR__ . '/../storage/logs/error.log', $line, FILE_APPEND | LOCK_EX);
}

/**
 * @throws RuntimeException E-posta gönderilemezse kullanıcıya gösterilecek güvenli hata.
 */
function send_system_mail(
    string $recipientEmail,
    string $recipientName,
    string $subject,
    string $htmlBody,
    ?string $plainBody = null
): void {
    $recipientEmail = trim($recipientEmail);
    $recipientName = trim($recipientName);

    if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Alıcı e-posta adresi geçerli değil.');
    }

    mailer_load_library();
    $config = mail_configuration();
    mailer_validate_configuration($config);

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = (string) $config['host'];
        $mail->Port = (int) $config['port'];
        $mail->SMTPAuth = true;
        $mail->Username = (string) $config['username'];
        $mail->Password = (string) $config['password'];
        $mail->Timeout = 20;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;

        $encryption = strtolower(trim((string) ($config['encryption'] ?? 'tls')));
        if ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }

        $mail->setFrom((string) $config['from_email'], (string) $config['from_name']);
        $mail->addAddress($recipientEmail, $recipientName !== '' ? $recipientName : $recipientEmail);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $plainBody ?? trim(preg_replace('/\s+/', ' ', strip_tags($htmlBody)) ?? '');
        $mail->send();
    } catch (PHPMailerException $exception) {
        $technical = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $exception->getMessage();
        mailer_write_error_log('PHPMailer: ' . $technical);
        throw new RuntimeException('Test e-postası gönderilemedi. SMTP bilgilerini ve uygulama parolasını kontrol edin.');
    } catch (Throwable $exception) {
        mailer_write_error_log('Mail: ' . $exception->getMessage());
        throw $exception;
    }
}
