<?php
$pageTitle = $pageTitle ?? '';
$pageCss = $pageCss ?? null;
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#0b2545">
<title><?= e($pageTitle !== '' ? $pageTitle . ' · ' . PROJECT_LABEL : PROJECT_NAME) ?></title>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/app.css">
<link rel="stylesheet" href="layout/sidebar/sidebar.css">
<link rel="stylesheet" href="layout/navbar/navbar.css">
<?php if (is_string($pageCss) && $pageCss !== ''): ?>
<link rel="stylesheet" href="assets/css/<?= e($pageCss) ?>">
<?php endif; ?>
