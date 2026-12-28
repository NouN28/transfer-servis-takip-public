<?php
declare(strict_types=1);

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rawurldecode($uri);
$blocked = '#^/(?:config|database|vendor|PHPMailer|storage|docs)(?:/|$)|/(?:composer\.(?:json|lock)|README\.md|\.git|\.env|\.ht)#i';
if (preg_match($blocked, $path)) {
    http_response_code(403);
    echo 'Erişim engellendi.';
    return true;
}

$file = __DIR__ . $path;
if ($path !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';
