<?php
declare(strict_types=1);

require_once __DIR__ . '/data.php';

function request_uuid_is_valid(string $id): bool
{
    return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $id) === 1;
}

/** @return array{before:array,after:array} */
function update_transfer_request_data(
    array $user,
    string $requestId,
    int $requestCityId,
    string $material,
    int $quantity,
    string $reason,
    ?int $ownerCityId
): array {
    if (!request_uuid_is_valid($requestId)) {
        throw new InvalidArgumentException('Geçersiz transfer kaydı.');
    }
    $material = trim($material);
    $reason = trim($reason);
    if ($material === '' || mb_strlen($material, 'UTF-8') > 50) {
        throw new InvalidArgumentException('Malzeme adı zorunludur ve 50 karakteri geçemez.');
    }
    if ($quantity < 1 || $quantity > 100000) {
        throw new InvalidArgumentException('Adet 1 ile 100000 arasında olmalıdır.');
    }
    if ($reason === '' || mb_strlen($reason, 'UTF-8') > 200) {
        throw new InvalidArgumentException('Talep sebebi zorunludur ve 200 karakteri geçemez.');
    }
    if (!user_can_use_city($user, $requestCityId)) {
        throw new RuntimeException('Seçilen talep eden il için yetkiniz bulunmuyor.');
    }
    if ($ownerCityId !== null) {
        if (db_value('SELECT EXISTS (SELECT 1 FROM public.iller WHERE id = $1)', [$ownerCityId]) !== 't') {
            throw new InvalidArgumentException('Gönderecek il geçersiz.');
        }
        if ($ownerCityId === $requestCityId) {
            throw new InvalidArgumentException('Talep eden il ile gönderecek il aynı olamaz.');
        }
    }

    $connection = db_connect();
    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT t.id, t.talep_no, t.talep_eden_id, t.talep_eden_il_id, t.sahip_il_id,
                    t.malzeme, t.adet, t.sebep, t.durum::text AS durum
             FROM public.talepler t
             WHERE t.id = $1 AND ' . transfer_scope_sql(2) . '
             FOR UPDATE',
            [$requestId, $isAdmin, $userId]
        );
        $before = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($before)) {
            throw new RuntimeException('Transfer talebi bulunamadı veya erişim yetkiniz yok.');
        }
        $status = (string) $before['durum'];
        $allowed = (user_is_admin($user) && $status !== 'beklemede')
            || (!user_is_admin($user) && $status === 'beklemede' && (
                (string) $before['talep_eden_id'] === (string) $user['id']
                || user_can_use_city($user, (int) $before['talep_eden_il_id'])
            ));
        if (!$allowed) {
            throw new RuntimeException('Bu transfer talebini düzenleme yetkiniz yok.');
        }
        if (!user_is_admin($user)) {
            $ownerCityId = $before['sahip_il_id'] !== null ? (int) $before['sahip_il_id'] : null;
        }

        $update = pg_query_params(
            $connection,
            'UPDATE public.talepler
             SET talep_eden_il_id = $1, malzeme = $2, adet = $3, sebep = $4, sahip_il_id = $5
             WHERE id = $6',
            [$requestCityId, $material, $quantity, $reason, $ownerCityId, $requestId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Transfer talebi güncellenemedi.');
        }
        $afterResult = pg_query_params(
            $connection,
            'SELECT id, talep_no, talep_eden_id, talep_eden_il_id, sahip_il_id,
                    malzeme, adet, sebep, durum::text AS durum
             FROM public.talepler WHERE id = $1',
            [$requestId]
        );
        $after = $afterResult !== false ? pg_fetch_assoc($afterResult) : false;
        if (!is_array($after)) {
            throw new RuntimeException('Güncellenen transfer bilgileri okunamadı.');
        }
        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
        return ['before' => $before, 'after' => $after];
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/** @return array<int,array<string,string|null>> */
function normalize_return_devices_for_edit(array $devices): array
{
    $normalized = [];
    $today = new DateTimeImmutable('today');
    foreach ($devices as $device) {
        if (!is_array($device)) {
            continue;
        }
        $row = [
            'ad_soyad' => trim((string) ($device['ad_soyad'] ?? '')),
            'sicil_no' => trim((string) ($device['sicil_no'] ?? '')),
            'departman' => trim((string) ($device['departman'] ?? '')),
            'tarih' => trim((string) ($device['tarih'] ?? '')),
            'marka_model' => trim((string) ($device['marka_model'] ?? '')),
            'seri_no' => trim((string) ($device['seri_no'] ?? '')),
            'ariza_tespit_tarihi' => trim((string) ($device['ariza_tespit_tarihi'] ?? '')),
            'ariza_tanimi' => trim((string) ($device['ariza_tanimi'] ?? '')),
            'aciklama' => trim((string) ($device['aciklama'] ?? '')),
        ];
        foreach (['ad_soyad','sicil_no','departman','tarih','marka_model','seri_no','ariza_tespit_tarihi','ariza_tanimi'] as $key) {
            if ($row[$key] === '') {
                throw new InvalidArgumentException('Tüm zorunlu cihaz alanlarını doldurun.');
            }
        }
        $limits = ['ad_soyad'=>50,'sicil_no'=>20,'departman'=>30,'marka_model'=>50,'seri_no'=>20,'ariza_tanimi'=>50,'aciklama'=>300];
        foreach ($limits as $key => $limit) {
            if (mb_strlen((string) $row[$key], 'UTF-8') > $limit) {
                throw new InvalidArgumentException($key . ' alanı sınırı aşıldı.');
            }
        }
        foreach (['tarih','ariza_tespit_tarihi'] as $key) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $row[$key]);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
                throw new InvalidArgumentException('Cihaz tarihlerinden biri geçersiz.');
            }
            if ($key === 'ariza_tespit_tarihi' && $date > $today) {
                throw new InvalidArgumentException('Arıza tespit tarihi gelecekte olamaz.');
            }
        }
        $normalized[] = $row;
    }
    if ($normalized === [] || count($normalized) > 25) {
        throw new InvalidArgumentException('Arıza talebinde 1 ile 25 arasında cihaz bulunmalıdır.');
    }
    return $normalized;
}

/** @return array{before:array,after:array} */
function update_return_request_data(array $user, string $returnId, int $cityId, string $description, array $devices): array
{
    if (!request_uuid_is_valid($returnId)) {
        throw new InvalidArgumentException('Geçersiz arıza kaydı.');
    }
    if (!user_can_use_city($user, $cityId)) {
        throw new RuntimeException('Seçilen il için yetkiniz bulunmuyor.');
    }
    $description = trim($description);
    if (mb_strlen($description, 'UTF-8') > 300) {
        throw new InvalidArgumentException('Genel açıklama 300 karakteri geçemez.');
    }
    $devices = normalize_return_devices_for_edit($devices);
    $connection = db_connect();
    try {
        if (!pg_query($connection, 'BEGIN')) {
            throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
        }
        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT i.id, i.iade_no, i.il_id, i.olusturan_id, i.aciklama, i.durum::text AS durum
             FROM public.iadeler i
             WHERE i.id = $1 AND ' . return_scope_sql(2) . '
             FOR UPDATE',
            [$returnId, $isAdmin, $userId]
        );
        $beforeHeader = $result !== false ? pg_fetch_assoc($result) : false;
        if (!is_array($beforeHeader)) {
            throw new RuntimeException('Arıza talebi bulunamadı veya erişim yetkiniz yok.');
        }
        $status = (string) $beforeHeader['durum'];
        $allowed = (user_is_admin($user) && $status === 'onaylandi')
            || (!user_is_admin($user) && $status === 'beklemede' && (
                (string) $beforeHeader['olusturan_id'] === (string) $user['id']
                || user_can_use_city($user, (int) $beforeHeader['il_id'])
            ));
        if (!$allowed) {
            throw new RuntimeException('Kargoya verilen arıza taleplerinde cihaz bilgileri düzenlenemez.');
        }
        $beforeDevicesResult = pg_query_params(
            $connection,
            'SELECT ad_soyad, sicil_no, departman, tarih, marka_model, seri_no,
                    ariza_tespit_tarihi, ariza_tanimi, aciklama
             FROM public.iade_cihazlari WHERE iade_id = $1 ORDER BY sira',
            [$returnId]
        );
        $beforeDevices = $beforeDevicesResult !== false ? pg_fetch_all($beforeDevicesResult) ?: [] : [];
        foreach ($beforeDevices as &$beforeDevice) {
            foreach ($beforeDevice as $key => $value) {
                $beforeDevice[$key] = (string) ($value ?? '');
            }
        }
        unset($beforeDevice);

        $update = pg_query_params(
            $connection,
            'UPDATE public.iadeler SET il_id = $1, aciklama = NULLIF($2, \'\') WHERE id = $3',
            [$cityId, $description, $returnId]
        );
        if ($update === false || pg_affected_rows($update) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza talebi güncellenemedi.');
        }
        $delete = pg_query_params($connection, 'DELETE FROM public.iade_cihazlari WHERE iade_id = $1', [$returnId]);
        if ($delete === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Eski cihaz bilgileri temizlenemedi.');
        }
        foreach ($devices as $index => $device) {
            $insert = pg_query_params(
                $connection,
                'INSERT INTO public.iade_cihazlari
                    (iade_id, sira, ad_soyad, sicil_no, departman, tarih, marka_model, seri_no,
                     ariza_tespit_tarihi, ariza_tanimi, aciklama)
                 VALUES ($1,$2,$3,$4,$5,$6::date,$7,$8,$9::date,$10,NULLIF($11,\'\'))',
                [$returnId,$index+1,$device['ad_soyad'],$device['sicil_no'],$device['departman'],$device['tarih'],$device['marka_model'],$device['seri_no'],$device['ariza_tespit_tarihi'],$device['ariza_tanimi'],$device['aciklama']]
            );
            if ($insert === false) {
                throw new RuntimeException(pg_last_error($connection) ?: 'Cihaz bilgileri güncellenemedi.');
            }
        }
        $beforeData = [
            'talep' => [
                'id' => $returnId,
                'iade_no' => $beforeHeader['iade_no'],
                'il_id' => (int) $beforeHeader['il_id'],
                'aciklama' => (string) ($beforeHeader['aciklama'] ?? ''),
                'durum' => $status,
            ],
            'cihazlar' => $beforeDevices,
        ];
        $afterData = [
            'talep' => [
                'id' => $returnId,
                'iade_no' => $beforeHeader['iade_no'],
                'il_id' => $cityId,
                'aciklama' => $description,
                'durum' => $status,
            ],
            'cihazlar' => $devices,
        ];

        if (json_encode($beforeData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            !== json_encode($afterData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) {
            return_history_add(
                $connection,
                $returnId,
                $status,
                $status,
                'duzenlendi',
                'Arıza talebi ve cihaz bilgileri düzenlendi.',
                (string) $user['id']
            );
        }

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }
        return ['before' => $beforeData, 'after' => $afterData];
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}
