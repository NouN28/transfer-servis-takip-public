<?php
declare(strict_types=1);

require_once __DIR__ . '/config/env.php';
require_once __DIR__ . '/config/functions.php';

send_security_headers();
send_no_store_headers();
secure_session_start();

header('Location: ' . (!empty($_SESSION['user']) ? 'dashboard.php' : 'login.php'));
exit;
