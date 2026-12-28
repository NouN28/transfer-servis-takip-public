<?php
declare(strict_types=1);

require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/data.php';

$id = trim((string) ($_GET['id'] ?? ''));
if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{12}$/i', $id)) {
    http_response_code(404);
    exit('Dosya bulunamadı.');
}

$photo = db_one(
    'SELECT id, kayit_turu, kayit_id, dosya_yolu, orijinal_dosya_adi, mime_type, dosya_boyutu
     FROM public.sevk_fotograflari
     WHERE id = $1
     LIMIT 1',
    [$id]
);
if ($photo === null) {
    http_response_code(404);
    exit('Dosya bulunamadı.');
}

$authorized = user_is_admin($currentUser);
if (!$authorized) {
    $recordType = (string) $photo['kayit_turu'];
    if ($recordType === 'transfer') {
        $authorized = db_value(
            'SELECT EXISTS (
                SELECT 1
                FROM public.talepler t
                JOIN public.kullanici_iller ki ON ki.kullanici_id = $2
                 AND (ki.il_id = t.talep_eden_il_id OR ki.il_id = t.sahip_il_id)
                WHERE t.id = $1
            )',
            [(string) $photo['kayit_id'], (string) $currentUser['id']]
        ) === 't';
    } elseif (in_array($recordType, ['ariza', 'ariza_donus'], true)) {
        $authorized = db_value(
            'SELECT EXISTS (
                SELECT 1
                FROM public.iadeler i
                JOIN public.kullanici_iller ki ON ki.kullanici_id = $2 AND ki.il_id = i.il_id
                WHERE i.id = $1
            )',
            [(string) $photo['kayit_id'], (string) $currentUser['id']]
        ) === 't';
    }
}
if (!$authorized) {
    http_response_code(403);
    exit('Bu dosyayı görüntüleme yetkiniz yok.');
}

$relativePath = str_replace(['..', "\0"], '', (string) $photo['dosya_yolu']);
$absolute = realpath(__DIR__ . '/' . $relativePath);
$allowedPrefixes = array_filter([
    realpath(__DIR__ . '/storage/uploads'),
    realpath(__DIR__ . '/assets/uploads'), // eski kayıtlarla uyumluluk
]);
$insideAllowedDirectory = false;
foreach ($allowedPrefixes as $prefix) {
    if ($absolute !== false && str_starts_with($absolute, $prefix . DIRECTORY_SEPARATOR)) {
        $insideAllowedDirectory = true;
        break;
    }
}
if (!$insideAllowedDirectory || $absolute === false || !is_file($absolute)) {
    http_response_code(404);
    exit('Dosya bulunamadı.');
}

$mime = (string) ($photo['mime_type'] ?: 'application/octet-stream');
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    $mime = 'application/octet-stream';
}
$filename = basename((string) ($photo['orijinal_dosya_adi'] ?: 'fotoğraf'));
$filename = preg_replace('/[^A-Za-z0-9_. -]+/u', '_', $filename) ?: 'fotoğraf';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($absolute));
header('Content-Disposition: inline; filename="' . str_replace('"', '', $filename) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($absolute);
