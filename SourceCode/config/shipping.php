<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** @return array{kargo_firmasi:?string,takip_no:?string,takip_url:?string,tahmini_teslim_tarihi:?string,notlar:?string} */
function shipment_validate_cargo(array $input): array
{
    $company = trim((string) ($input['kargo_firmasi'] ?? ''));
    $trackingNo = trim((string) ($input['takip_no'] ?? ''));
    $trackingUrl = trim((string) ($input['takip_url'] ?? ''));
    $estimatedDate = trim((string) ($input['tahmini_teslim_tarihi'] ?? ''));
    $notes = trim((string) ($input['kargo_notu'] ?? ''));

    if (mb_strlen($company, 'UTF-8') > 20) {
        throw new InvalidArgumentException('Kargo firması 20 karakteri geçemez.');
    }
    if (mb_strlen($trackingNo, 'UTF-8') > 20) {
        throw new InvalidArgumentException('Takip numarası 20 karakteri geçemez.');
    }
    if (mb_strlen($trackingUrl, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Kargo takip bağlantısı 100 karakteri geçemez.');
    }
    if ($trackingUrl !== '') {
        if (filter_var($trackingUrl, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('Geçerli bir kargo takip bağlantısı girin veya alanı boş bırakın.');
        }
        $scheme = strtolower((string) parse_url($trackingUrl, PHP_URL_SCHEME));
        if ($scheme !== 'https') {
            throw new InvalidArgumentException('Kargo takip bağlantısı girilecekse HTTPS ile başlamalıdır.');
        }
    }
    if ($estimatedDate !== '') {
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $estimatedDate);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new InvalidArgumentException('Tahmini teslim tarihi geçersiz.');
        }
    }
    if (mb_strlen($notes, 'UTF-8') > 200) {
        throw new InvalidArgumentException('Kargo notu 200 karakteri geçemez.');
    }

    return [
        'kargo_firmasi' => $company !== '' ? $company : null,
        'takip_no' => $trackingNo !== '' ? $trackingNo : null,
        'takip_url' => $trackingUrl !== '' ? $trackingUrl : null,
        'tahmini_teslim_tarihi' => $estimatedDate !== '' ? $estimatedDate : null,
        'notlar' => $notes !== '' ? $notes : null,
    ];
}


function shipment_cargo_history_label(array $cargo): string
{
    $parts = array_values(array_filter([
        $cargo['kargo_firmasi'] ?? null,
        $cargo['takip_no'] ?? null,
    ], static fn($value): bool => trim((string) $value) !== ''));

    return $parts !== [] ? implode(' · ', array_map('strval', $parts)) : 'Kargo bilgisi girilmeden sevk edildi.';
}

/**
 * Fotoğrafı diske kaydeder. DB işlemi başarısız olursa returned absolute_path silinmelidir.
 * @return array{relative_path:string,absolute_path:string,original_name:string,mime_type:string,size:int}
 */
function shipment_store_photo(array $file, string $category): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('En az bir sevk fotoğrafı yüklemelisiniz.');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('Sevk fotoğrafı en fazla 5 MB olabilir.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_file($tmp) || !is_uploaded_file($tmp)) {
        throw new InvalidArgumentException('Yüklenen fotoğraf okunamadı.');
    }

    $originalName = (string) ($file['name'] ?? 'fotoğraf');
    $originalExtension = mb_strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION), 'UTF-8');
    if (!in_array($originalExtension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new InvalidArgumentException('Fotoğraf uzantısı JPG, PNG veya WEBP olmalıdır.');
    }

    $imageInfo = @getimagesize($tmp);
    if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
        throw new InvalidArgumentException('Yüklenen dosya geçerli bir fotoğraf değil.');
    }
    if ((int) $imageInfo[0] < 20 || (int) $imageInfo[1] < 20 || (int) $imageInfo[0] > 12000 || (int) $imageInfo[1] > 12000) {
        throw new InvalidArgumentException('Fotoğraf boyutları geçersiz görünüyor.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extensions[$mime])) {
        throw new InvalidArgumentException('Yalnızca JPG, PNG veya WEBP fotoğraf yükleyebilirsiniz.');
    }
    if ($mime === 'image/jpeg' && !in_array($originalExtension, ['jpg', 'jpeg'], true)) {
        throw new InvalidArgumentException('Fotoğraf uzantısı ile dosya türü uyuşmuyor.');
    }
    if ($mime === 'image/png' && $originalExtension !== 'png') {
        throw new InvalidArgumentException('Fotoğraf uzantısı ile dosya türü uyuşmuyor.');
    }
    if ($mime === 'image/webp' && $originalExtension !== 'webp') {
        throw new InvalidArgumentException('Fotoğraf uzantısı ile dosya türü uyuşmuyor.');
    }

    $safeCategory = in_array($category, ['transfer', 'ariza', 'ariza_donus'], true) ? $category : 'diger';
    $directory = dirname(__DIR__) . '/storage/uploads/sevk/' . $safeCategory;
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Fotoğraf klasörü oluşturulamadı.');
    }

    $filename = bin2hex(random_bytes(18)) . '.' . $extensions[$mime];
    $absolute = $directory . '/' . $filename;
    if (!move_uploaded_file($tmp, $absolute)) {
        throw new RuntimeException('Sevk fotoğrafı kaydedilemedi.');
    }
    @chmod($absolute, 0644);

    $safeOriginalName = preg_replace('/[^A-Za-z0-9_. -]+/u', '_', $originalName) ?: 'fotoğraf';

    return [
        'relative_path' => 'storage/uploads/sevk/' . $safeCategory . '/' . $filename,
        'absolute_path' => $absolute,
        'original_name' => mb_substr(basename($safeOriginalName), 0, 180, 'UTF-8'),
        'mime_type' => $mime,
        'size' => $size,
    ];
}

function shipment_remove_photo_file(?string $absolutePath): void
{
    if ($absolutePath !== null && $absolutePath !== '' && is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

function shipment_insert_photo($connection, string $recordType, string $recordId, string $userId, array $photo): void
{
    $result = pg_query_params(
        $connection,
        'INSERT INTO public.sevk_fotograflari
            (kayit_turu, kayit_id, dosya_yolu, orijinal_dosya_adi, mime_type, dosya_boyutu, yukleyen_id)
         VALUES ($1, $2, $3, $4, $5, $6, $7)',
        [
            $recordType,
            $recordId,
            $photo['relative_path'],
            $photo['original_name'],
            $photo['mime_type'],
            $photo['size'],
            $userId,
        ]
    );
    if ($result === false) {
        throw new RuntimeException(pg_last_error($connection) ?: 'Sevk fotoğrafı kaydedilemedi.');
    }
}

function shipment_upsert_cargo(
    $connection,
    string $recordType,
    string $recordId,
    string $direction,
    string $userId,
    array $cargo
): void {
    $result = pg_query_params(
        $connection,
        'INSERT INTO public.kargo_takip
            (kayit_turu, kayit_id, yon, kargo_firmasi, takip_no, takip_url, durum,
             kargoya_verilme_tarihi, tahmini_teslim_tarihi, notlar, olusturan_id)
         VALUES ($1, $2, $3, $4, $5, $6, \'kargoya_verildi\', NOW(), $7::date, $8, $9)
         ON CONFLICT (kayit_turu, kayit_id, yon) DO UPDATE SET
            kargo_firmasi = EXCLUDED.kargo_firmasi,
            takip_no = EXCLUDED.takip_no,
            takip_url = EXCLUDED.takip_url,
            durum = \'kargoya_verildi\',
            kargoya_verilme_tarihi = NOW(),
            tahmini_teslim_tarihi = EXCLUDED.tahmini_teslim_tarihi,
            notlar = EXCLUDED.notlar,
            olusturan_id = EXCLUDED.olusturan_id,
            updated_at = NOW()',
        [
            $recordType,
            $recordId,
            $direction,
            $cargo['kargo_firmasi'],
            $cargo['takip_no'],
            $cargo['takip_url'],
            $cargo['tahmini_teslim_tarihi'],
            $cargo['notlar'],
            $userId,
        ]
    );
    if ($result === false) {
        throw new RuntimeException(pg_last_error($connection) ?: 'Kargo takip bilgileri kaydedilemedi.');
    }
}

function shipment_mark_delivered($connection, string $recordType, string $recordId, string $direction): void
{
    $result = pg_query_params(
        $connection,
        'UPDATE public.kargo_takip
         SET durum = \'teslim_edildi\', teslim_tarihi = NOW(), updated_at = NOW()
         WHERE kayit_turu = $1 AND kayit_id = $2 AND yon = $3',
        [$recordType, $recordId, $direction]
    );
    if ($result === false) {
        throw new RuntimeException(pg_last_error($connection) ?: 'Kargo teslim bilgisi güncellenemedi.');
    }
}

function shipment_cargo_records(string $recordType, string $recordId): array
{
    return db_all(
        'SELECT id, kayit_turu, kayit_id, yon, kargo_firmasi, takip_no, takip_url,
                durum, kargoya_verilme_tarihi, tahmini_teslim_tarihi,
                teslim_tarihi, notlar, created_at, updated_at
         FROM public.kargo_takip
         WHERE kayit_turu = $1 AND kayit_id = $2
         ORDER BY CASE yon WHEN \'gidis\' THEN 1 ELSE 2 END',
        [$recordType, $recordId]
    );
}

function shipment_photo_records(string $recordType, string $recordId): array
{
    return db_all(
        'SELECT id, kayit_turu, kayit_id, dosya_yolu, orijinal_dosya_adi,
                mime_type, dosya_boyutu, created_at
         FROM public.sevk_fotograflari
         WHERE kayit_turu = $1 AND kayit_id = $2
         ORDER BY created_at DESC',
        [$recordType, $recordId]
    );
}

/** İl sorumlusu transfer sevk fotoğrafını admin onayına gönderir. */
function submit_transfer_photo_for_approval(array $user, string $requestId, array $photoFile): void
{
    if (user_is_admin($user)) {
        throw new RuntimeException('Sevk fotoğrafını yalnızca gönderen ilin sorumlusu yükleyebilir.');
    }

    $photo = shipment_store_photo($photoFile, 'transfer');
    $connection = db_connect();

    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }

        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT t.id, t.durum::text AS status, t.sahip_il_id, t.sevk_foto_durumu
             FROM public.talepler t
             WHERE t.id = $1 AND ' . transfer_scope_sql(2) . '
             FOR UPDATE',
            [$requestId, $isAdmin, $userId]
        );
        $request = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($request)) {
            throw new RuntimeException('Transfer talebi bulunamadı veya bu kayda erişim yetkiniz yok.');
        }
        if ((string) $request['status'] !== 'onaylandi') {
            throw new RuntimeException('Yalnızca onaylanmış transferler için sevk fotoğrafı gönderilebilir.');
        }
        $ownerCityId = (int) ($request['sahip_il_id'] ?? 0);
        if ($ownerCityId <= 0 || !user_can_use_city($user, $ownerCityId)) {
            throw new RuntimeException('Bu transferin sevk fotoğrafını yükleme yetkiniz yok.');
        }
        if (!in_array((string) $request['sevk_foto_durumu'], ['bekleniyor', 'duzeltme_gerekli'], true)) {
            throw new RuntimeException('Bu transfer için yeni fotoğraf yüklenmesi beklenmiyor.');
        }

        shipment_insert_photo($connection, 'transfer', $requestId, (string) $user['id'], $photo);
        $update = pg_query_params(
            $connection,
            'UPDATE public.talepler
             SET sevk_foto_durumu = \'onay_bekliyor\',
                 sevk_foto_red_nedeni = NULL,
                 sevk_foto_onaylayan_id = NULL,
                 sevk_foto_onay_tarihi = NULL
             WHERE id = $1',
            [$requestId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Sevk fotoğrafı onaya gönderilemedi.');
        }

        $history = pg_query_params(
            $connection,
            'INSERT INTO public.talep_gecmisi
                (talep_id, eski_durum, yeni_durum, aksiyon, aciklama, yapan_id)
             VALUES ($1, \'onaylandi\'::public.talep_durumu, \'onaylandi\'::public.talep_durumu,
                     \'sevk_fotografi_gonderildi\', \'Sevk fotoğrafı admin onayına gönderildi.\', $2)',
            [$requestId, (string) $user['id']]
        );
        if ($history === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Talep geçmişi kaydedilemedi.');
        }

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        shipment_remove_photo_file($photo['absolute_path'] ?? null);
        throw $exception;
    }
}

/** Admin transfer sevk fotoğrafını onaylar veya sabit nedenlerden biriyle reddeder. */
function review_transfer_photo(array $user, string $requestId, string $decision, string $reason = ''): void
{
    if (!user_is_admin($user)) {
        throw new RuntimeException('Sevk fotoğrafını yalnızca admin değerlendirebilir.');
    }
    if (!in_array($decision, ['approve_photo', 'reject_photo'], true)) {
        throw new InvalidArgumentException('Geçersiz fotoğraf değerlendirme işlemi.');
    }

    $connection = db_connect();
    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        $result = pg_query_params(
            $connection,
            'SELECT id, durum::text AS status, sevk_foto_durumu
             FROM public.talepler
             WHERE id = $1
             FOR UPDATE',
            [$requestId]
        );
        $request = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($request)) {
            throw new RuntimeException('Transfer talebi bulunamadı.');
        }
        if ((string) $request['status'] !== 'onaylandi' || (string) $request['sevk_foto_durumu'] !== 'onay_bekliyor') {
            throw new RuntimeException('Bu transferin sevk fotoğrafı değerlendirmeye açık değil.');
        }
        $photoExists = pg_query_params(
            $connection,
            'SELECT EXISTS (
                SELECT 1 FROM public.sevk_fotograflari
                WHERE kayit_turu = \'transfer\' AND kayit_id = $1
             ) AS mevcut',
            [$requestId]
        );
        $photoRow = $photoExists !== false ? pg_fetch_assoc($photoExists) : false;
        if (!is_array($photoRow) || ($photoRow['mevcut'] ?? 'f') !== 't') {
            throw new RuntimeException('Değerlendirilecek sevk fotoğrafı bulunamadı.');
        }

        if ($decision === 'approve_photo') {
            $update = pg_query_params(
                $connection,
                'UPDATE public.talepler
                 SET sevk_foto_durumu = \'onaylandi\',
                     sevk_foto_red_nedeni = NULL,
                     sevk_foto_onaylayan_id = $2,
                     sevk_foto_onay_tarihi = NOW()
                 WHERE id = $1',
                [$requestId, (string) $user['id']]
            );
            $historyAction = 'sevk_fotografi_onaylandi';
            $historyText = 'Sevk fotoğrafı admin tarafından onaylandı.';
            $newStatus = 'onaylandi';
        } else {
            if (!in_array($reason, ['fotograf_duzgun_degil', 'transfer_iptali'], true)) {
                throw new InvalidArgumentException('Geçerli bir ret nedeni seçmelisiniz.');
            }
            if ($reason === 'fotograf_duzgun_degil') {
                $update = pg_query_params(
                    $connection,
                    'UPDATE public.talepler
                     SET sevk_foto_durumu = \'duzeltme_gerekli\',
                         sevk_foto_red_nedeni = $2,
                         sevk_foto_onaylayan_id = $3,
                         sevk_foto_onay_tarihi = NOW()
                     WHERE id = $1',
                    [$requestId, $reason, (string) $user['id']]
                );
                $historyAction = 'sevk_fotografi_reddedildi';
                $historyText = 'Fotoğraf düzgün çekilmemiş. Yeni fotoğraf yüklenmesi gerekiyor.';
                $newStatus = 'onaylandi';
            } else {
                $update = pg_query_params(
                    $connection,
                    'UPDATE public.talepler
                     SET durum = \'reddedildi\'::public.talep_durumu,
                         red_sebebi = \'Transfer iptali\',
                         sevk_foto_durumu = \'iptal\',
                         sevk_foto_red_nedeni = $2,
                         sevk_foto_onaylayan_id = $3,
                         sevk_foto_onay_tarihi = NOW()
                     WHERE id = $1',
                    [$requestId, $reason, (string) $user['id']]
                );
                $historyAction = 'transfer_iptal_edildi';
                $historyText = 'Transfer, sevk fotoğrafı değerlendirmesi sırasında iptal edildi.';
                $newStatus = 'reddedildi';
            }
        }
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Fotoğraf değerlendirmesi kaydedilemedi.');
        }

        $history = pg_query_params(
            $connection,
            'INSERT INTO public.talep_gecmisi
                (talep_id, eski_durum, yeni_durum, aksiyon, aciklama, yapan_id)
             VALUES ($1, \'onaylandi\'::public.talep_durumu, $2::public.talep_durumu, $3, $4, $5)',
            [$requestId, $newStatus, $historyAction, $historyText, (string) $user['id']]
        );
        if ($history === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Talep geçmişi kaydedilemedi.');
        }

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/** Fotoğrafı admin tarafından onaylanan transferi kargo bilgileriyle yola çıkarır. */
function dispatch_transfer_with_shipment(array $user, string $requestId, array $cargoInput): void
{
    if (user_is_admin($user)) {
        throw new RuntimeException('Transferi kargoya verme işlemini yalnızca gönderen ilin sorumlusu yapabilir.');
    }

    $cargo = shipment_validate_cargo($cargoInput);
    $connection = db_connect();

    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }

        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT t.id, t.durum::text AS status, t.sahip_il_id, t.sevk_foto_durumu
             FROM public.talepler t
             WHERE t.id = $1 AND ' . transfer_scope_sql(2) . '
             FOR UPDATE',
            [$requestId, $isAdmin, $userId]
        );
        $request = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($request)) {
            throw new RuntimeException('Transfer talebi bulunamadı veya bu kayda erişim yetkiniz yok.');
        }
        if ((string) $request['status'] !== 'onaylandi') {
            throw new RuntimeException('Yalnızca onaylanmış talepler yola çıkarılabilir.');
        }
        if ((string) $request['sevk_foto_durumu'] !== 'onaylandi') {
            throw new RuntimeException('Transfer sevk fotoğrafı admin tarafından onaylanmadan kargoya verilemez.');
        }
        $ownerCityId = (int) ($request['sahip_il_id'] ?? 0);
        if ($ownerCityId <= 0 || !user_can_use_city($user, $ownerCityId)) {
            throw new RuntimeException('Bu talebi yola çıkarma yetkiniz yok.');
        }

        shipment_upsert_cargo($connection, 'transfer', $requestId, 'gidis', (string) $user['id'], $cargo);

        $update = pg_query_params(
            $connection,
            'UPDATE public.talepler SET durum = \'yolda\'::public.talep_durumu WHERE id = $1',
            [$requestId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Transfer yola çıkarılamadı.');
        }

        $history = pg_query_params(
            $connection,
            'INSERT INTO public.talep_gecmisi
                (talep_id, eski_durum, yeni_durum, aksiyon, aciklama, yapan_id)
             VALUES ($1, \'onaylandi\'::public.talep_durumu, \'yolda\'::public.talep_durumu,
                     \'yola_cikti\', $2, $3)',
            [$requestId, shipment_cargo_history_label($cargo), (string) $user['id']]
        );
        if ($history === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Talep geçmişi kaydedilemedi.');
        }

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/** İl sorumlusu arıza sevk fotoğrafını admin onayına gönderir. */
function submit_return_photo_for_approval(array $user, string $returnId, array $photoFile): void
{
    if (user_is_admin($user)) {
        throw new RuntimeException('Arıza sevk fotoğrafını yalnızca ilgili ilin sorumlusu yükleyebilir.');
    }

    $photo = shipment_store_photo($photoFile, 'ariza');
    $connection = db_connect();

    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }

        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT i.id, i.il_id, i.durum::text AS status, i.sevk_foto_durumu
             FROM public.iadeler i
             WHERE i.id = $1 AND ' . return_scope_sql(2) . '
             FOR UPDATE',
            [$returnId, $isAdmin, $userId]
        );
        $return = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($return)) {
            throw new RuntimeException('Arıza talebi bulunamadı veya bu kayda erişim yetkiniz yok.');
        }
        if ((string) $return['status'] !== 'onaylandi') {
            throw new RuntimeException('Yalnızca onaylanmış arıza talepleri için sevk fotoğrafı gönderilebilir.');
        }
        $cityId = (int) ($return['il_id'] ?? 0);
        if ($cityId <= 0 || !user_can_use_city($user, $cityId)) {
            throw new RuntimeException('Bu arıza talebinin sevk fotoğrafını yükleme yetkiniz yok.');
        }
        if (!in_array((string) $return['sevk_foto_durumu'], ['bekleniyor', 'duzeltme_gerekli'], true)) {
            throw new RuntimeException('Bu arıza talebi için yeni fotoğraf yüklenmesi beklenmiyor.');
        }

        shipment_insert_photo($connection, 'ariza', $returnId, (string) $user['id'], $photo);
        $update = pg_query_params(
            $connection,
            'UPDATE public.iadeler
             SET sevk_foto_durumu = \'onay_bekliyor\',
                 sevk_foto_red_nedeni = NULL,
                 sevk_foto_onaylayan_id = NULL,
                 sevk_foto_onay_tarihi = NULL
             WHERE id = $1',
            [$returnId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza sevk fotoğrafı onaya gönderilemedi.');
        }

        return_history_add(
            $connection,
            $returnId,
            'onaylandi',
            'onaylandi',
            'sevk_fotografi_gonderildi',
            'Arıza sevk fotoğrafı admin onayına gönderildi.',
            (string) $user['id']
        );

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        shipment_remove_photo_file($photo['absolute_path'] ?? null);
        throw $exception;
    }
}

/** Admin arıza sevk fotoğrafını onaylar veya sabit nedenlerden biriyle reddeder. */
function review_return_photo(array $user, string $returnId, string $decision, string $reason = ''): void
{
    if (!user_is_admin($user)) {
        throw new RuntimeException('Arıza sevk fotoğrafını yalnızca admin değerlendirebilir.');
    }
    if (!in_array($decision, ['approve_photo', 'reject_photo'], true)) {
        throw new InvalidArgumentException('Geçersiz fotoğraf değerlendirme işlemi.');
    }

    $connection = db_connect();
    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        $result = pg_query_params(
            $connection,
            'SELECT id, durum::text AS status, sevk_foto_durumu
             FROM public.iadeler
             WHERE id = $1
             FOR UPDATE',
            [$returnId]
        );
        $return = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($return)) {
            throw new RuntimeException('Arıza talebi bulunamadı.');
        }
        if ((string) $return['status'] !== 'onaylandi' || (string) $return['sevk_foto_durumu'] !== 'onay_bekliyor') {
            throw new RuntimeException('Bu arıza talebinin sevk fotoğrafı değerlendirmeye açık değil.');
        }
        $photoExists = pg_query_params(
            $connection,
            'SELECT EXISTS (
                SELECT 1 FROM public.sevk_fotograflari
                WHERE kayit_turu = \'ariza\' AND kayit_id = $1
             ) AS mevcut',
            [$returnId]
        );
        $photoRow = $photoExists !== false ? pg_fetch_assoc($photoExists) : false;
        if (!is_array($photoRow) || ($photoRow['mevcut'] ?? 'f') !== 't') {
            throw new RuntimeException('Değerlendirilecek arıza sevk fotoğrafı bulunamadı.');
        }

        if ($decision === 'approve_photo') {
            $update = pg_query_params(
                $connection,
                'UPDATE public.iadeler
                 SET sevk_foto_durumu = \'onaylandi\',
                     sevk_foto_red_nedeni = NULL,
                     sevk_foto_onaylayan_id = $2,
                     sevk_foto_onay_tarihi = NOW()
                 WHERE id = $1',
                [$returnId, (string) $user['id']]
            );
            $historyAction = 'sevk_fotografi_onaylandi';
            $historyText = 'Arıza sevk fotoğrafı admin tarafından onaylandı.';
            $newStatus = 'onaylandi';
        } else {
            if (!in_array($reason, ['fotograf_duzgun_degil', 'ariza_iptali'], true)) {
                throw new InvalidArgumentException('Geçerli bir ret nedeni seçmelisiniz.');
            }
            if ($reason === 'fotograf_duzgun_degil') {
                $update = pg_query_params(
                    $connection,
                    'UPDATE public.iadeler
                     SET sevk_foto_durumu = \'duzeltme_gerekli\',
                         sevk_foto_red_nedeni = $2,
                         sevk_foto_onaylayan_id = $3,
                         sevk_foto_onay_tarihi = NOW()
                     WHERE id = $1',
                    [$returnId, $reason, (string) $user['id']]
                );
                $historyAction = 'sevk_fotografi_reddedildi';
                $historyText = 'Arıza sevk fotoğrafı düzgün çekilmemiş. Yeni fotoğraf yüklenmesi gerekiyor.';
                $newStatus = 'onaylandi';
            } else {
                $update = pg_query_params(
                    $connection,
                    'UPDATE public.iadeler
                     SET durum = \'reddedildi\'::public.talep_durumu,
                         red_sebebi = \'Arıza iptali\',
                         sevk_foto_durumu = \'iptal\',
                         sevk_foto_red_nedeni = $2,
                         sevk_foto_onaylayan_id = $3,
                         sevk_foto_onay_tarihi = NOW()
                     WHERE id = $1',
                    [$returnId, $reason, (string) $user['id']]
                );
                $historyAction = 'ariza_iptal_edildi';
                $historyText = 'Arıza talebi sevk fotoğrafı değerlendirmesi sırasında iptal edildi.';
                $newStatus = 'reddedildi';
            }
        }

        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza fotoğraf değerlendirmesi kaydedilemedi.');
        }

        return_history_add(
            $connection,
            $returnId,
            'onaylandi',
            $newStatus,
            $historyAction,
            $historyText,
            (string) $user['id']
        );

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/** Fotoğrafı admin tarafından onaylanan arıza cihazlarını kargo bilgileriyle İstanbul'a yollar. */
function dispatch_return_with_shipment(array $user, string $returnId, array $cargoInput): void
{
    if (user_is_admin($user)) {
        throw new RuntimeException('Arıza talebini İstanbul’a yalnızca ilgili ilin sorumlusu gönderebilir.');
    }

    $cargo = shipment_validate_cargo($cargoInput);
    $connection = db_connect();

    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT i.id, i.il_id, i.durum::text AS status, i.sevk_foto_durumu
             FROM public.iadeler i
             WHERE i.id = $1 AND ' . return_scope_sql(2) . '
             FOR UPDATE',
            [$returnId, $isAdmin, $userId]
        );
        $return = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($return)) {
            throw new RuntimeException('Arıza talebi bulunamadı veya bu kayda erişim yetkiniz yok.');
        }
        if ((string) $return['status'] !== 'onaylandi') {
            throw new RuntimeException('Yalnızca onaylanan arıza talepleri kargoya verilebilir.');
        }
        if ((string) $return['sevk_foto_durumu'] !== 'onaylandi') {
            throw new RuntimeException('Arıza sevk fotoğrafı admin tarafından onaylanmadan kargo bilgileri girilemez.');
        }
        $cityId = (int) ($return['il_id'] ?? 0);
        if ($cityId <= 0 || !user_can_use_city($user, $cityId)) {
            throw new RuntimeException('Bu arıza talebini İstanbul’a gönderme yetkiniz yok.');
        }

        shipment_upsert_cargo($connection, 'ariza', $returnId, 'gidis', (string) $user['id'], $cargo);

        $update = pg_query_params(
            $connection,
            'UPDATE public.iadeler SET durum = \'yolda\'::public.talep_durumu, servis_asamasi = \'bekliyor\' WHERE id = $1',
            [$returnId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza kargoya verilemedi.');
        }

        return_history_add(
            $connection,
            $returnId,
            'onaylandi',
            'yolda',
            'yola_cikti',
            shipment_cargo_history_label($cargo),
            (string) $user['id']
        );

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/** Admin arızalı cihazları İstanbul'da teslim alır ve cihaz tamir satırlarını açar. */
function receive_return_in_istanbul(array $user, string $returnId): void
{
    if (!user_is_admin($user)) {
        throw new RuntimeException('Arıza kargosunu yalnızca admin teslim alabilir.');
    }
    $connection = db_connect();
    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        $result = pg_query_params(
            $connection,
            'SELECT durum::text AS status FROM public.iadeler WHERE id = $1 FOR UPDATE',
            [$returnId]
        );
        $row = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($row) || (string) $row['status'] !== 'yolda') {
            throw new RuntimeException('Yalnızca İstanbul’a yoldaki arıza kargosu teslim alınabilir.');
        }

        $update = pg_query_params(
            $connection,
            'UPDATE public.iadeler
             SET durum = \'teslim\'::public.talep_durumu,
                 servis_asamasi = \'teslim_alindi\',
                 istanbul_teslim_tarihi = NOW()
             WHERE id = $1',
            [$returnId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza kargosu teslim alınamadı.');
        }

        $repairs = pg_query_params(
            $connection,
            'INSERT INTO public.cihaz_tamir_kayitlari (iade_cihaz_id)
             SELECT id FROM public.iade_cihazlari WHERE iade_id = $1
             ON CONFLICT (iade_cihaz_id) DO NOTHING',
            [$returnId]
        );
        if ($repairs === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Tamir kayıtları oluşturulamadı.');
        }
        shipment_mark_delivered($connection, 'ariza', $returnId, 'gidis');
        return_history_add(
            $connection,
            $returnId,
            'yolda',
            'teslim',
            'istanbul_teslim_aldi',
            'Arıza kargosu İstanbul tarafından teslim alındı ve servis süreci açıldı.',
            (string) $user['id']
        );

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/** Admin cihazın tamir kaydını günceller. */
function update_device_repair(array $user, string $deviceId, array $input): array
{
    if (!user_is_admin($user)) {
        throw new RuntimeException('Tamir kayıtlarını yalnızca admin güncelleyebilir.');
    }
    $allowed = ['inceleme_bekliyor', 'inceleniyor', 'parca_bekliyor', 'tamir_edildi', 'tamir_edilemedi'];
    $status = trim((string) ($input['durum'] ?? ''));
    if (!in_array($status, $allowed, true)) {
        throw new InvalidArgumentException('Geçersiz tamir durumu.');
    }
    $fields = [
        'ariza_tespiti' => [50, 'Arıza tespiti'],
        'yapilan_islem' => [100, 'Yapılan işlem'],
        'degisen_parcalar' => [50, 'Değişen parçalar'],
        'teknisyen_notu' => [100, 'Teknisyen notu'],
    ];
    $clean = [];
    foreach ($fields as $key => [$limit, $label]) {
        $value = trim((string) ($input[$key] ?? ''));
        if (mb_strlen($value, 'UTF-8') > $limit) {
            throw new InvalidArgumentException($label . ' alanı ' . $limit . ' karakteri geçemez.');
        }
        $clean[$key] = $value !== '' ? $value : null;
    }
    if (in_array($status, ['tamir_edildi', 'tamir_edilemedi'], true) && $clean['ariza_tespiti'] === null) {
        throw new InvalidArgumentException('Tamir sonucu verilirken arıza tespiti zorunludur.');
    }

    $serviceAfter = trim((string) ($input['servis_sonrasi_islem'] ?? 'ile_geri_gonder'));
    if ($status === 'tamir_edildi') {
        if (!in_array($serviceAfter, ['ile_geri_gonder', 'istanbul_stok'], true)) {
            throw new InvalidArgumentException('Geçerli bir servis sonrası işlem seçin.');
        }
    } else {
        $serviceAfter = '';
    }

    $stockNote = trim((string) ($input['stok_notu'] ?? ''));
    if (mb_strlen($stockNote, 'UTF-8') > 200) {
        throw new InvalidArgumentException('Stok notu 200 karakteri geçemez.');
    }
    $stockNote = $stockNote !== '' ? $stockNote : null;

    $connection = db_connect();
    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        $result = pg_query_params(
            $connection,
            'SELECT c.id, c.iade_id, c.marka_model, c.seri_no,
                    COALESCE(r.durum, \'inceleme_bekliyor\') AS durum,
                    r.ariza_tespiti, r.yapilan_islem,
                    r.degisen_parcalar, r.teknisyen_notu,
                    r.servis_sonrasi_islem, r.stok_tarihi, r.stok_notu,
                    i.servis_asamasi
             FROM public.iade_cihazlari c
             JOIN public.iadeler i ON i.id = c.iade_id
             LEFT JOIN public.cihaz_tamir_kayitlari r ON r.iade_cihaz_id = c.id
             WHERE c.id = $1 AND i.servis_asamasi IN (\'teslim_alindi\', \'tamirde\', \'islemler_tamamlandi\')
             FOR UPDATE OF i',
            [$deviceId]
        );
        $before = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($before)) {
            throw new RuntimeException('Cihaz bulunamadı veya tamir sürecine açık değil.');
        }
        $returnId = (string) $before['iade_id'];

        $upsert = pg_query_params(
            $connection,
            'INSERT INTO public.cihaz_tamir_kayitlari
                (iade_cihaz_id, durum, ariza_tespiti, yapilan_islem, degisen_parcalar,
                 teknisyen_notu, servis_sonrasi_islem, stok_tarihi, stok_notu,
                 teknisyen_id, baslama_tarihi, bitis_tarihi)
             VALUES (
                $1,
                $2::varchar(20),
                $3,
                $4,
                $5,
                $6,
                NULLIF($7::varchar(20), \'\'),
                CASE WHEN $7::varchar(20) = \'istanbul_stok\' THEN NOW() ELSE NULL END,
                $8,
                $9,
                CASE WHEN $2::varchar(20) = \'inceleme_bekliyor\' THEN NULL ELSE NOW() END,
                CASE WHEN $2::varchar(20) IN (\'tamir_edildi\', \'tamir_edilemedi\') THEN NOW() ELSE NULL END
             )
             ON CONFLICT (iade_cihaz_id) DO UPDATE SET
                durum = EXCLUDED.durum,
                ariza_tespiti = EXCLUDED.ariza_tespiti,
                yapilan_islem = EXCLUDED.yapilan_islem,
                degisen_parcalar = EXCLUDED.degisen_parcalar,
                teknisyen_notu = EXCLUDED.teknisyen_notu,
                servis_sonrasi_islem = EXCLUDED.servis_sonrasi_islem,
                stok_tarihi = CASE
                    WHEN EXCLUDED.servis_sonrasi_islem = \'istanbul_stok\'
                    THEN COALESCE(public.cihaz_tamir_kayitlari.stok_tarihi, EXCLUDED.stok_tarihi, NOW())
                    ELSE NULL
                END,
                stok_notu = CASE
                    WHEN EXCLUDED.servis_sonrasi_islem = \'istanbul_stok\'
                    THEN EXCLUDED.stok_notu
                    ELSE NULL
                END,
                teknisyen_id = EXCLUDED.teknisyen_id,
                baslama_tarihi = COALESCE(public.cihaz_tamir_kayitlari.baslama_tarihi, EXCLUDED.baslama_tarihi),
                bitis_tarihi = EXCLUDED.bitis_tarihi,
                updated_at = NOW()',
            [
                $deviceId, $status, $clean['ariza_tespiti'], $clean['yapilan_islem'],
                $clean['degisen_parcalar'], $clean['teknisyen_notu'],
                $serviceAfter, $stockNote, (string) $user['id'],
            ]
        );
        if ($upsert === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Tamir kaydı güncellenemedi.');
        }

        $repairSummaryResult = pg_query_params(
            $connection,
            'SELECT
                COUNT(*)::integer AS cihaz_sayisi,
                COUNT(*) FILTER (
                    WHERE COALESCE(r.durum, \'inceleme_bekliyor\') NOT IN (\'tamir_edildi\', \'tamir_edilemedi\')
                )::integer AS tamamlanmayan,
                COUNT(*) FILTER (WHERE r.durum = \'tamir_edildi\')::integer AS tamir_edilen,
                COUNT(*) FILTER (WHERE r.durum = \'tamir_edilemedi\')::integer AS tamir_edilemeyen,
                COUNT(*) FILTER (
                    WHERE r.durum = \'tamir_edildi\'
                      AND COALESCE(r.servis_sonrasi_islem, \'ile_geri_gonder\') = \'ile_geri_gonder\'
                )::integer AS ile_geri_gonderilecek,
                COUNT(*) FILTER (
                    WHERE r.durum = \'tamir_edildi\'
                      AND r.servis_sonrasi_islem = \'istanbul_stok\'
                )::integer AS istanbul_stok
             FROM public.iade_cihazlari c
             LEFT JOIN public.cihaz_tamir_kayitlari r ON r.iade_cihaz_id = c.id
             WHERE c.iade_id = $1',
            [$returnId]
        );
        $repairSummary = $repairSummaryResult !== false ? pg_fetch_assoc($repairSummaryResult) : false;
        if (!is_array($repairSummary)) {
            throw new RuntimeException('Arıza cihazlarının sonuç durumu okunamadı.');
        }

        $deviceCount = (int) ($repairSummary['cihaz_sayisi'] ?? 0);
        $unfinishedCount = (int) ($repairSummary['tamamlanmayan'] ?? 0);
        $repairedCount = (int) ($repairSummary['tamir_edilen'] ?? 0);
        $unrepairableCount = (int) ($repairSummary['tamir_edilemeyen'] ?? 0);
        $returnableCount = (int) ($repairSummary['ile_geri_gonderilecek'] ?? 0);
        $stockedCount = (int) ($repairSummary['istanbul_stok'] ?? 0);
        $autoCompleted = $deviceCount > 0
            && $unfinishedCount === 0
            && $returnableCount === 0
            && ($unrepairableCount + $stockedCount) === $deviceCount;

        $stage = $unfinishedCount > 0
            ? 'tamirde'
            : ($autoCompleted ? 'tamamlandi' : 'islemler_tamamlandi');
        $stageUpdate = pg_query_params(
            $connection,
            'UPDATE public.iadeler
             SET servis_asamasi = $1::varchar(25),
                 tamamlanma_tarihi = CASE WHEN $1::varchar(25) = \'tamamlandi\' THEN NOW() ELSE tamamlanma_tarihi END
             WHERE id = $2',
            [$stage, $returnId]
        );
        if ($stageUpdate === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza servis aşaması güncellenemedi.');
        }

        $deviceLabel = trim((string) ($before['marka_model'] ?? '') . ' · ' . (string) ($before['seri_no'] ?? ''), ' ·');
        $serviceAfterText = $status === 'tamir_edildi'
            ? ' · Servis sonrası: ' . service_after_action_label($serviceAfter)
            : '';
        return_history_add(
            $connection,
            $returnId,
            'teslim',
            'teslim',
            'tamir_kaydi_guncellendi',
            ($deviceLabel !== '' ? $deviceLabel . ' · ' : '') . 'Tamir durumu: ' . repair_status_label($status) . $serviceAfterText,
            (string) $user['id']
        );

        if ($autoCompleted) {
            return_history_add(
                $connection,
                $returnId,
                'teslim',
                'teslim',
                'servis_sureci_tamamlandi',
                'İle geri gönderilecek cihaz kalmadığı için arıza talebi otomatik olarak sonuçlandırıldı.',
                (string) $user['id']
            );
        }

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }

        return [
            'return_id' => $returnId,
            'before' => $before,
            'after' => array_merge(
                ['durum' => $status, 'servis_sonrasi_islem' => $serviceAfter !== '' ? $serviceAfter : null, 'stok_notu' => $stockNote],
                $clean
            ),
            'stage' => $stage,
        ];
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/** Tamirleri tamamlanan arızayı fotoğraf ve kargo bilgileriyle ilgili ile geri yollar. */
function dispatch_repaired_return(array $user, string $returnId, array $cargoInput, array $photoFile): void
{
    if (!user_is_admin($user)) {
        throw new RuntimeException('Dönüş kargosunu yalnızca admin oluşturabilir.');
    }
    $cargo = shipment_validate_cargo($cargoInput);
    $photo = shipment_store_photo($photoFile, 'ariza_donus');
    $connection = db_connect();

    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        $result = pg_query_params(
            $connection,
            'SELECT
                i.servis_asamasi,
                (
                    SELECT COUNT(*)::integer
                    FROM public.iade_cihazlari c
                    JOIN public.cihaz_tamir_kayitlari r ON r.iade_cihaz_id = c.id
                    WHERE c.iade_id = i.id
                      AND r.durum = \'tamir_edildi\'
                      AND COALESCE(r.servis_sonrasi_islem, \'ile_geri_gonder\') = \'ile_geri_gonder\'
                ) AS ile_geri_gonderilecek
             FROM public.iadeler i
             WHERE i.id = $1
             FOR UPDATE OF i',
            [$returnId]
        );
        if ($result === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza kontrol sorgusu çalışmadı.');
        }

        $row = pg_fetch_assoc($result);
        if (!is_array($row)) {
            throw new RuntimeException('Arıza talebi bulunamadı. ID: ' . $returnId);
        }
        if (trim((string) $row['servis_asamasi']) !== 'islemler_tamamlandi') {
            throw new RuntimeException('Tüm cihazların tamir sonucu tamamlanmadan dönüş kargosu oluşturulamaz. Mevcut aşama: ' . service_status_label((string) $row['servis_asamasi']));
        }
        if ((int) ($row['ile_geri_gonderilecek'] ?? 0) <= 0) {
            throw new RuntimeException('İle geri gönderilecek cihaz olmadığı için dönüş kargosu oluşturulamaz.');
        }

        shipment_insert_photo($connection, 'ariza_donus', $returnId, (string) $user['id'], $photo);
        shipment_upsert_cargo($connection, 'ariza', $returnId, 'donus', (string) $user['id'], $cargo);
        $update = pg_query_params(
            $connection,
            'UPDATE public.iadeler SET servis_asamasi = \'geri_yolda\' WHERE id = $1',
            [$returnId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Dönüş kargosu başlatılamadı.');
        }
        return_history_add(
            $connection,
            $returnId,
            'teslim',
            'teslim',
            'geri_kargolandi',
            shipment_cargo_history_label($cargo),
            (string) $user['id']
        );
        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        shipment_remove_photo_file($photo['absolute_path'] ?? null);
        throw $exception;
    }
}

/** İl sorumlusu geri gelen cihazları teslim alır ve süreci kapatır. */
function receive_repaired_return(array $user, string $returnId): void
{
    if (user_is_admin($user)) {
        throw new RuntimeException('Arıza dönüş kargosunu yalnızca ilgili ilin sorumlusu teslim alabilir.');
    }

    $connection = db_connect();
    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT i.il_id, i.servis_asamasi
             FROM public.iadeler i
             WHERE i.id = $1 AND ' . return_scope_sql(2) . '
             FOR UPDATE',
            [$returnId, $isAdmin, $userId]
        );
        $row = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($row) || (string) $row['servis_asamasi'] !== 'geri_yolda') {
            throw new RuntimeException('Yalnızca ile geri yoldaki arıza kaydı teslim alınabilir.');
        }
        if (!user_can_use_city($user, (int) $row['il_id'])) {
            throw new RuntimeException('Bu dönüş kargosunu teslim alma yetkiniz yok.');
        }
        $update = pg_query_params(
            $connection,
            'UPDATE public.iadeler SET servis_asamasi = \'tamamlandi\', tamamlanma_tarihi = NOW() WHERE id = $1',
            [$returnId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza süreci tamamlanamadı.');
        }
        shipment_mark_delivered($connection, 'ariza', $returnId, 'donus');
        return_history_add(
            $connection,
            $returnId,
            'teslim',
            'teslim',
            'surec_tamamlandi',
            'İlgili il sorumlusu geri gelen cihazları teslim aldı ve arıza süreci tamamlandı.',
            (string) $user['id']
        );
        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/** Eski sürümde teslim edilmiş kayıtları yeni tamir akışına dahil eder. */
function initialize_return_service(array $user, string $returnId): void
{
    if (!user_is_admin($user)) {
        throw new RuntimeException('Tamir sürecini yalnızca admin başlatabilir.');
    }
    $connection = db_connect();
    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        $result = pg_query_params(
            $connection,
            'SELECT durum::text AS durum, servis_asamasi
             FROM public.iadeler WHERE id = $1 FOR UPDATE',
            [$returnId]
        );
        $row = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($row) || (string) $row['durum'] !== 'teslim' || (string) $row['servis_asamasi'] !== 'bekliyor') {
            throw new RuntimeException('Bu kayıt tamir sürecini başlatmaya uygun değil.');
        }
        $update = pg_query_params(
            $connection,
            'UPDATE public.iadeler SET servis_asamasi = \'teslim_alindi\', istanbul_teslim_tarihi = COALESCE(istanbul_teslim_tarihi, NOW()) WHERE id = $1',
            [$returnId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Tamir süreci başlatılamadı.');
        }
        $repairs = pg_query_params(
            $connection,
            'INSERT INTO public.cihaz_tamir_kayitlari (iade_cihaz_id)
             SELECT id FROM public.iade_cihazlari WHERE iade_id = $1
             ON CONFLICT (iade_cihaz_id) DO NOTHING',
            [$returnId]
        );
        if ($repairs === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Cihaz tamir kayıtları oluşturulamadı.');
        }
        return_history_add(
            $connection,
            $returnId,
            'teslim',
            'teslim',
            'tamir_sureci_baslatildi',
            'Arıza kaydı tamir sürecine alındı.',
            (string) $user['id']
        );
        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}
