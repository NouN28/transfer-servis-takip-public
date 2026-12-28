<!doctype html>
<html lang="tr"><head><?php require __DIR__.'/components/head/head.php'; ?></head>
<body><div class="appShell">
<?php require __DIR__.'/sidebar/sidebar.php'; ?>
<main class="main">
<?php require __DIR__.'/navbar/navbar.php'; ?>
<div class="pageHead"><div><div class="crumb">Yönetim · <?=e($pageTitle)?></div>
<h1 class="pageTitle"><?=e($pageTitle)?></h1>
<p class="pageDesc"><?=e($desc)?></p></div>
<div class="pageActions"><a class="btn btnDefault" href="grafikler.php">Grafikler</a>
<a class="btn btnPrimary" href="sorgular.php">SQL sorguları</a></div></div>
<div class="content lab">
