<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../SourceCode/config/db.php';
$email=$argv[1] ?? 'yonetim@example.test';
if (!in_array($email,['yonetim@example.test','il6@example.test'],true)) exit("Demo hesabı seçin.\n");
$pass=bin2hex(random_bytes(10)).'T!7a';
$row=db_one("UPDATE profiles SET sifre_hash=$1 WHERE eposta=$2 AND sifre_hash IS NULL RETURNING eposta",
 [password_hash($pass,PASSWORD_DEFAULT),$email]);
echo $row ? "Yerel giriş: $email\nParola: $pass\n" : "Hesap bulunamadı veya parolası zaten var.\n";

