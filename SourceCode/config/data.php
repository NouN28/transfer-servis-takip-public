<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/shipping.php';

function user_is_admin(array $user): bool
{
    return ($user['role'] ?? '') === 'admin';
}

/**
 * Admin tüm kayıtları görür. İl sorumlusu yalnızca bağlı olduğu illerin
 * talep eden veya sahip olduğu kayıtları görür.
 */
function transfer_scope_sql(int $firstParameter = 1): string
{
    $isAdmin = '$' . $firstParameter;
    $userId = '$' . ($firstParameter + 1);

    return "(
        {$isAdmin}::boolean
        OR t.talep_eden_il_id IN (
            SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = {$userId}
        )
        OR t.sahip_il_id IN (
            SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = {$userId}
        )
    )";
}

function return_scope_sql(int $firstParameter = 1): string
{
    $isAdmin = '$' . $firstParameter;
    $userId = '$' . ($firstParameter + 1);

    return "(
        {$isAdmin}::boolean
        OR i.il_id IN (
            SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = {$userId}
        )
    )";
}

/**
 * Raporlarda il sorumlusu yalnızca kendi ilinden gönderilen transferleri görür.
 * Böylece talep eden başka bir il olsa bile, ürün analizi kullanıcının gerçekten
 * sevk ettiği ürünleri temel alır. Admin tüm kayıtları görür.
 */
function report_transfer_scope_sql(int $firstParameter = 1): string
{
    $isAdmin = '$' . $firstParameter;
    $userId = '$' . ($firstParameter + 1);

    return "(
        {$isAdmin}::boolean
        OR t.sahip_il_id IN (
            SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = {$userId}
        )
    )";
}

/**
 * Arıza raporlarında il sorumlusu yalnızca kendisine atanmış illerden açılan
 * arıza kayıtlarını görür. Admin tüm kayıtları görür.
 */
function report_return_scope_sql(int $firstParameter = 1): string
{
    return return_scope_sql($firstParameter);
}

function scope_params(array $user): array
{
    return [user_is_admin($user) ? 'true' : 'false', (string) $user['id']];
}

/** Arıza talebi işlem geçmişine tek satır ekler. */
function return_history_add(
    $connection,
    string $returnId,
    ?string $oldStatus,
    string $newStatus,
    string $action,
    ?string $description,
    ?string $actorId
): void {
    $result = pg_query_params(
        $connection,
        'INSERT INTO public.iade_gecmisi
            (iade_id, eski_durum, yeni_durum, aksiyon, aciklama, yapan_id)
         VALUES ($1, $2::public.talep_durumu, $3::public.talep_durumu, $4, $5, $6)',
        [$returnId, $oldStatus, $newStatus, $action, $description, $actorId]
    );

    if ($result === false) {
        throw new RuntimeException(pg_last_error($connection) ?: 'Arıza işlem geçmişi kaydedilemedi.');
    }
}

function dashboard_stats(array $user): array
{
    [$isAdmin, $userId] = scope_params($user);

    $transfer = db_one(
        'SELECT
            COUNT(*) FILTER (WHERE t.durum NOT IN (\'teslim\', \'reddedildi\')) AS open_requests,
            COUNT(*) FILTER (WHERE t.durum = \'beklemede\') AS pending_requests,
            COUNT(*) FILTER (WHERE t.durum = \'onaylandi\') AS approved_requests,
            COUNT(*) FILTER (WHERE t.durum = \'yolda\') AS on_road_requests,
            COUNT(*) FILTER (WHERE t.durum = \'teslim\') AS completed_requests,
            COUNT(*) FILTER (
                WHERE t.durum = \'onaylandi\'
                  AND t.sevk_foto_durumu = \'onay_bekliyor\'
            ) AS photo_review_requests,
            COUNT(*) FILTER (
                WHERE t.durum = \'onaylandi\'
                  AND t.sevk_foto_durumu = \'duzeltme_gerekli\'
            ) AS photo_revision_requests,
            COUNT(*) AS total_requests
         FROM public.talepler t
         WHERE ' . transfer_scope_sql(),
        [$isAdmin, $userId]
    ) ?? [];

    $returns = db_one(
        'SELECT
            COUNT(*) FILTER (WHERE i.durum = \'beklemede\') AS pending_returns,
            COUNT(*) FILTER (WHERE i.durum = \'yolda\') AS on_road_returns,
            COUNT(*) FILTER (
                WHERE i.durum = \'onaylandi\'
                  AND i.sevk_foto_durumu = \'onay_bekliyor\'
            ) AS photo_review_returns,
            COUNT(*) FILTER (
                WHERE i.durum = \'onaylandi\'
                  AND i.sevk_foto_durumu = \'duzeltme_gerekli\'
            ) AS photo_revision_returns,
            COUNT(*) AS total_returns
         FROM public.iadeler i
         WHERE ' . return_scope_sql(),
        [$isAdmin, $userId]
    ) ?? [];

    $shippingWaitingTransfer = 0;
    $shippingWaitingReturn = 0;
    if (!user_is_admin($user)) {
        $shippingWaitingRow = db_one(
            'SELECT
                (
                    SELECT COUNT(*)
                    FROM public.talepler t
                    WHERE ' . transfer_scope_sql(1) . '
                      AND t.durum = \'onaylandi\'
                      AND t.sevk_foto_durumu IN (\'bekleniyor\', \'duzeltme_gerekli\', \'onaylandi\')
                      AND t.sahip_il_id IN (
                          SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = $2
                      )
                ) AS transfer_waiting,
                (
                    SELECT COUNT(*)
                    FROM public.iadeler i
                    WHERE ' . return_scope_sql(1) . '
                      AND i.durum = \'onaylandi\'
                      AND i.sevk_foto_durumu IN (\'bekleniyor\', \'duzeltme_gerekli\', \'onaylandi\')
                      AND i.il_id IN (
                          SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = $2
                      )
                ) AS return_waiting',
            [$isAdmin, $userId]
        ) ?? [];
        $shippingWaitingTransfer = (int) ($shippingWaitingRow['transfer_waiting'] ?? 0);
        $shippingWaitingReturn = (int) ($shippingWaitingRow['return_waiting'] ?? 0);
    }
    $shippingWaiting = $shippingWaitingTransfer + $shippingWaitingReturn;

    $photoReviewTotal = (int) ($transfer['photo_review_requests'] ?? 0)
        + (int) ($returns['photo_review_returns'] ?? 0);
    $photoRevisionTotal = (int) ($transfer['photo_revision_requests'] ?? 0)
        + (int) ($returns['photo_revision_returns'] ?? 0);

    $transferPendingTotal = (int) ($transfer['pending_requests'] ?? 0)
        + (int) ($transfer['photo_review_requests'] ?? 0)
        + (int) ($transfer['photo_revision_requests'] ?? 0);
    $returnPendingTotal = (int) ($returns['pending_returns'] ?? 0)
        + (int) ($returns['photo_review_returns'] ?? 0)
        + (int) ($returns['photo_revision_returns'] ?? 0);
    $pendingTotal = $transferPendingTotal + $returnPendingTotal;
    $transferOnRoad = (int) ($transfer['on_road_requests'] ?? 0);
    $returnOnRoad = (int) ($returns['on_road_returns'] ?? 0);

    return [
        'open_requests' => (int) ($transfer['open_requests'] ?? 0),
        'pending_requests' => (int) ($transfer['pending_requests'] ?? 0),
        'approved_requests' => (int) ($transfer['approved_requests'] ?? 0),
        'on_road_requests' => $transferOnRoad + $returnOnRoad,
        'transfer_on_road_requests' => $transferOnRoad,
        'return_on_road_requests' => $returnOnRoad,
        'completed_requests' => (int) ($transfer['completed_requests'] ?? 0),
        'total_requests' => (int) ($transfer['total_requests'] ?? 0),
        'pending_returns' => (int) ($returns['pending_returns'] ?? 0),
        'total_returns' => (int) ($returns['total_returns'] ?? 0),
        'photo_review_requests' => $photoReviewTotal,
        'photo_revision_requests' => $photoRevisionTotal,
        'return_photo_review_requests' => (int) ($returns['photo_review_returns'] ?? 0),
        'return_photo_revision_requests' => (int) ($returns['photo_revision_returns'] ?? 0),
        'pending_total' => $pendingTotal,
        'transfer_pending_total' => $transferPendingTotal,
        'return_pending_total' => $returnPendingTotal,
        'shipping_waiting' => $shippingWaiting,
        'transfer_shipping_waiting' => $shippingWaitingTransfer,
        'return_shipping_waiting' => $shippingWaitingReturn,
    ];
}

function transfer_requests(array $user, ?string $status = null, ?int $limit = null): array
{
    [$isAdmin, $userId] = scope_params($user);
    $params = [$isAdmin, $userId];
    $where = transfer_scope_sql();

    if ($status !== null) {
        $params[] = $status;
        $where .= ' AND t.durum = $3::public.talep_durumu';
    }

    $limitSql = '';
    if ($limit !== null) {
        $limitSql = ' LIMIT ' . max(1, $limit);
    }

    $rows = db_all(
        'SELECT
            t.id,
            t.talep_no AS no,
            p.ad_soyad AS person,
            talep_il.ad AS "from",
            t.malzeme AS material,
            t.adet AS qty,
            COALESCE(sahip_il.ad, \'Atanmadı\') AS owner,
            t.durum::text AS status,
            t.sevk_foto_durumu,
            t.sevk_foto_red_nedeni,
            t.sebep,
            t.red_sebebi,
            t.created_at,
            t.updated_at,
            t.teslim_tarihi
         FROM public.talepler t
         JOIN public.profiles p ON p.id = t.talep_eden_id
         JOIN public.iller talep_il ON talep_il.id = t.talep_eden_il_id
         LEFT JOIN public.iller sahip_il ON sahip_il.id = t.sahip_il_id
         WHERE ' . $where . '
         ORDER BY t.created_at DESC' . $limitSql,
        $params
    );

    return array_map(static function (array $row): array {
        $row['qty'] = (int) $row['qty'];
        $row['date'] = format_date_tr($row['created_at'] ?? null);
        return $row;
    }, $rows);
}

function return_requests(array $user, ?string $status = null, ?int $limit = null): array
{
    [$isAdmin, $userId] = scope_params($user);
    $params = [$isAdmin, $userId];
    $where = return_scope_sql();

    if ($status !== null) {
        $params[] = $status;
        $where .= ' AND i.durum = $3::public.talep_durumu';
    }

    $limitSql = $limit !== null ? ' LIMIT ' . max(1, $limit) : '';

    $rows = db_all(
        'SELECT
            i.id,
            i.iade_no AS no,
            il.ad AS city,
            COUNT(c.id) AS devices,
            i.durum::text AS status,
            i.servis_asamasi,
            i.sevk_foto_durumu,
            i.sevk_foto_red_nedeni,
            i.aciklama,
            i.red_sebebi,
            i.created_at,
            i.updated_at,
            p.ad_soyad AS creator
         FROM public.iadeler i
         JOIN public.iller il ON il.id = i.il_id
         JOIN public.profiles p ON p.id = i.olusturan_id
         LEFT JOIN public.iade_cihazlari c ON c.iade_id = i.id
         WHERE ' . $where . '
         GROUP BY i.id, il.ad, p.ad_soyad
         ORDER BY i.created_at DESC' . $limitSql,
        $params
    );

    return array_map(static function (array $row): array {
        $row['devices'] = (int) $row['devices'];
        $row['date'] = format_date_tr($row['created_at'] ?? null);
        return $row;
    }, $rows);
}


/** Talep ekranındaki filtrelerde gösterilecek illeri döndürür. */
function request_filter_cities(array $user): array
{
    if (user_is_admin($user)) {
        return db_all('SELECT id, ad FROM public.iller ORDER BY ad ASC');
    }

    return available_cities_for_user($user);
}

/**
 * Transfer taleplerini veritabanı tarafında filtreleyip sayfalar.
 * @return array{items:array,total:int,page:int,pages:int,per_page:int}
 */
function transfer_requests_page(
    array $user,
    string $search = '',
    string $city = '',
    string $status = '',
    int $page = 1,
    int $perPage = 15
): array {
    [$isAdmin, $userId] = scope_params($user);
    $page = max(1, $page);
    $perPage = max(5, min(100, $perPage));
    $params = [$isAdmin, $userId];
    $where = transfer_scope_sql();

    $search = trim($search);
    if ($search !== '') {
        $params[] = $search;
        $n = count($params);
        $where .= " AND (t.talep_no ILIKE '%' || \${$n} || '%'
                    OR t.malzeme ILIKE '%' || \${$n} || '%'
                    OR p.ad_soyad ILIKE '%' || \${$n} || '%'
                    OR talep_il.ad ILIKE '%' || \${$n} || '%'
                    OR COALESCE(sahip_il.ad, '') ILIKE '%' || \${$n} || '%')";
    }

    $city = trim($city);
    if ($city !== '') {
        $params[] = $city;
        $n = count($params);
        $where .= " AND (talep_il.ad = \${$n} OR sahip_il.ad = \${$n})";
    }

    if ($status === 'aksiyon_bekliyor') {
        $where .= " AND (
            t.durum = 'beklemede'
            OR (t.durum = 'onaylandi' AND t.sevk_foto_durumu IN ('onay_bekliyor', 'duzeltme_gerekli'))
        )";
    } elseif ($status === 'kargoya_bekliyor') {
        $where .= " AND t.durum = 'onaylandi'
                    AND t.sevk_foto_durumu IN ('bekleniyor', 'duzeltme_gerekli', 'onaylandi')
                    AND t.sahip_il_id IN (
                        SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = $2
                    )";
    } elseif (in_array($status, ['beklemede', 'onaylandi', 'yolda', 'teslim', 'reddedildi'], true)) {
        $params[] = $status;
        $n = count($params);
        $where .= " AND t.durum = \${$n}::public.talep_durumu";
    }

    $fromSql = ' FROM public.talepler t
         JOIN public.profiles p ON p.id = t.talep_eden_id
         JOIN public.iller talep_il ON talep_il.id = t.talep_eden_il_id
         LEFT JOIN public.iller sahip_il ON sahip_il.id = t.sahip_il_id
         WHERE ' . $where;

    $total = (int) (db_value('SELECT COUNT(*)' . $fromSql, $params) ?? 0);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $rows = db_all(
        'SELECT
            t.id,
            t.talep_no AS no,
            p.ad_soyad AS person,
            talep_il.ad AS "from",
            t.malzeme AS material,
            t.adet AS qty,
            COALESCE(sahip_il.ad, \'Atanmadı\') AS owner,
            t.durum::text AS status,
            t.sevk_foto_durumu,
            t.sevk_foto_red_nedeni,
            t.sebep,
            t.red_sebebi,
            t.created_at,
            t.updated_at,
            t.teslim_tarihi' . $fromSql . '
         ORDER BY t.created_at DESC
         LIMIT ' . $perPage . ' OFFSET ' . $offset,
        $params
    );

    $items = array_map(static function (array $row): array {
        $row['qty'] = (int) ($row['qty'] ?? 0);
        $row['date'] = format_date_tr($row['created_at'] ?? null);
        return $row;
    }, $rows);

    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
}

/**
 * Arıza taleplerini veritabanı tarafında filtreleyip sayfalar.
 * @return array{items:array,total:int,page:int,pages:int,per_page:int}
 */
function return_requests_page(
    array $user,
    string $search = '',
    string $city = '',
    string $status = '',
    int $page = 1,
    int $perPage = 15
): array {
    [$isAdmin, $userId] = scope_params($user);
    $page = max(1, $page);
    $perPage = max(5, min(100, $perPage));
    $params = [$isAdmin, $userId];
    $where = return_scope_sql();

    $search = trim($search);
    if ($search !== '') {
        $params[] = $search;
        $n = count($params);
        $where .= " AND (i.iade_no ILIKE '%' || \${$n} || '%'
                    OR il.ad ILIKE '%' || \${$n} || '%'
                    OR p.ad_soyad ILIKE '%' || \${$n} || '%'
                    OR COALESCE(i.aciklama, '') ILIKE '%' || \${$n} || '%'
                    OR EXISTS (
                        SELECT 1 FROM public.iade_cihazlari sc
                        WHERE sc.iade_id = i.id
                          AND (sc.marka_model ILIKE '%' || \${$n} || '%'
                               OR sc.seri_no ILIKE '%' || \${$n} || '%'
                               OR sc.ariza_tanimi ILIKE '%' || \${$n} || '%')
                    ))";
    }

    $city = trim($city);
    if ($city !== '') {
        $params[] = $city;
        $n = count($params);
        $where .= " AND il.ad = \${$n}";
    }

    if ($status === 'aksiyon_bekliyor') {
        $where .= " AND (
            i.durum = 'beklemede'
            OR (i.durum = 'onaylandi' AND i.sevk_foto_durumu IN ('onay_bekliyor', 'duzeltme_gerekli'))
        )";
    } elseif ($status === 'kargoya_bekliyor') {
        $where .= " AND i.durum = 'onaylandi'
                    AND i.sevk_foto_durumu IN ('bekleniyor', 'duzeltme_gerekli', 'onaylandi')
                    AND i.il_id IN (
                        SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = $2
                    )";
    } elseif (in_array($status, ['beklemede', 'onaylandi', 'yolda', 'teslim', 'reddedildi'], true)) {
        $params[] = $status;
        $n = count($params);
        $where .= " AND i.durum = \${$n}::public.talep_durumu";
    }

    $fromSql = ' FROM public.iadeler i
         JOIN public.iller il ON il.id = i.il_id
         JOIN public.profiles p ON p.id = i.olusturan_id
         WHERE ' . $where;

    $total = (int) (db_value('SELECT COUNT(*)' . $fromSql, $params) ?? 0);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $rows = db_all(
        'SELECT
            i.id,
            i.iade_no AS no,
            il.ad AS city,
            (SELECT COUNT(*) FROM public.iade_cihazlari c WHERE c.iade_id = i.id) AS devices,
            i.durum::text AS status,
            i.servis_asamasi,
            i.sevk_foto_durumu,
            i.sevk_foto_red_nedeni,
            i.aciklama,
            i.red_sebebi,
            i.created_at,
            i.updated_at,
            p.ad_soyad AS creator' . $fromSql . '
         ORDER BY i.created_at DESC
         LIMIT ' . $perPage . ' OFFSET ' . $offset,
        $params
    );

    $items = array_map(static function (array $row): array {
        $row['devices'] = (int) ($row['devices'] ?? 0);
        $row['date'] = format_date_tr($row['created_at'] ?? null);
        return $row;
    }, $rows);

    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
}

/** Dashboard için yoldaki transfer ve İstanbul'a giden arıza kayıtlarını birleştirir. */
function on_road_items(array $user, int $limit = 5): array
{
    $transfers = array_map(static function (array $row): array {
        return [
            'id' => (string) $row['id'],
            'no' => (string) $row['no'],
            'type' => 'transfer',
            'material' => (string) $row['material'],
            'qty' => (int) $row['qty'],
            'from' => (string) $row['owner'],
            'to' => (string) $row['from'],
            'status' => (string) $row['status'],
            'date' => (string) $row['date'],
            'sort_date' => (string) ($row['created_at'] ?? ''),
        ];
    }, transfer_requests($user, 'yolda', $limit));

    $returns = array_map(static function (array $row): array {
        return [
            'id' => (string) $row['id'],
            'no' => (string) $row['no'],
            'type' => 'return',
            'material' => 'Arızalı cihaz',
            'qty' => (int) $row['devices'],
            'from' => (string) $row['city'],
            'to' => 'İstanbul',
            'status' => (string) $row['status'],
            'date' => (string) $row['date'],
            'sort_date' => (string) ($row['created_at'] ?? ''),
        ];
    }, return_requests($user, 'yolda', $limit));

    $items = array_merge($transfers, $returns);
    usort($items, static fn(array $a, array $b): int => strcmp((string) $b['sort_date'], (string) $a['sort_date']));
    return array_slice($items, 0, max(1, $limit));
}

function recent_movements(array $user, int $limit = 5): array
{
    [$isAdmin, $userId] = scope_params($user);

    $rows = db_all(
        'SELECT
            t.id,
            g.aksiyon AS action,
            t.talep_no AS no,
            COALESCE(p.ad_soyad, \'Sistem\') AS person,
            g.created_at,
            g.yeni_durum::text AS status
         FROM public.talep_gecmisi g
         JOIN public.talepler t ON t.id = g.talep_id
         LEFT JOIN public.profiles p ON p.id = g.yapan_id
         WHERE ' . transfer_scope_sql() . '
         ORDER BY g.created_at DESC
         LIMIT ' . max(1, $limit),
        [$isAdmin, $userId]
    );

    return array_map(static function (array $row): array {
        $status = (string) ($row['status'] ?? '');
        $row['time'] = time_ago_tr($row['created_at'] ?? null);
        $row['tone'] = match ($status) {
            'yolda' => 'info',
            'reddedildi' => 'danger',
            'beklemede' => 'warn',
            default => 'ok',
        };
        return $row;
    }, $rows);
}

/** Transfer, arıza ve fotoğraf düzeltme/onay işlerini tek listede döndürür. */
function pending_approval_items(array $user, int $limit = 8): array
{
    [$isAdmin, $userId] = scope_params($user);

    $transferRows = db_all(
        'SELECT
            t.id,
            t.talep_no AS no,
            t.created_at,
            t.updated_at,
            talep_il.ad AS city,
            COALESCE(sahip_il.ad, \'Atanmadı\') AS owner,
            t.durum::text AS status,
            t.sevk_foto_durumu,
            \'transfer\' AS type,
            CASE
                WHEN t.durum = \'beklemede\' THEN \'Transfer onayı bekliyor\'
                WHEN t.sevk_foto_durumu = \'onay_bekliyor\' THEN \'Sevk fotoğrafı admin onayı bekliyor\'
                WHEN t.sevk_foto_durumu = \'duzeltme_gerekli\' THEN \'Sevk fotoğrafı yeniden yüklenmeli\'
                ELSE \'İşlem bekliyor\'
            END AS task_label
         FROM public.talepler t
         JOIN public.iller talep_il ON talep_il.id = t.talep_eden_il_id
         LEFT JOIN public.iller sahip_il ON sahip_il.id = t.sahip_il_id
         WHERE ' . transfer_scope_sql() . '
           AND (
                t.durum = \'beklemede\'
                OR (
                    t.durum = \'onaylandi\'
                    AND t.sevk_foto_durumu IN (\'onay_bekliyor\', \'duzeltme_gerekli\')
                )
           )',
        [$isAdmin, $userId]
    );

    $returnRows = db_all(
        'SELECT
            i.id,
            i.iade_no AS no,
            i.created_at,
            i.updated_at,
            il.ad AS city,
            \'İstanbul\' AS owner,
            i.durum::text AS status,
            i.sevk_foto_durumu,
            \'return\' AS type,
            CASE
                WHEN i.durum = \'beklemede\' THEN \'Arıza talebi admin onayı bekliyor\'
                WHEN i.sevk_foto_durumu = \'onay_bekliyor\' THEN \'Arıza sevk fotoğrafı admin onayı bekliyor\'
                WHEN i.sevk_foto_durumu = \'duzeltme_gerekli\' THEN \'Arıza sevk fotoğrafı yeniden yüklenmeli\'
                ELSE \'İşlem bekliyor\'
            END AS task_label
         FROM public.iadeler i
         JOIN public.iller il ON il.id = i.il_id
         WHERE ' . return_scope_sql() . '
           AND (
                i.durum = \'beklemede\'
                OR (
                    i.durum = \'onaylandi\'
                    AND i.sevk_foto_durumu IN (\'onay_bekliyor\', \'duzeltme_gerekli\')
                )
           )',
        [$isAdmin, $userId]
    );

    $items = array_merge($transferRows, $returnRows);
    usort($items, static function (array $a, array $b): int {
        $aDate = (string) (($a['updated_at'] ?? '') ?: ($a['created_at'] ?? ''));
        $bDate = (string) (($b['updated_at'] ?? '') ?: ($b['created_at'] ?? ''));
        return strcmp($bDate, $aDate);
    });

    return array_slice(array_map(static function (array $row): array {
        $row['date'] = format_date_tr((string) (($row['updated_at'] ?? '') ?: ($row['created_at'] ?? '')), 'd.m.Y H:i');
        return $row;
    }, $items), 0, max(1, $limit));
}

/** İl sorumlusunun kargoya vermesi gereken transfer ve arıza kayıtlarını döndürür. */
function shipping_waiting_items(array $user, int $limit = 6): array
{
    if (user_is_admin($user)) {
        return [];
    }
    [$isAdmin, $userId] = scope_params($user);

    $transfers = db_all(
        'SELECT
            t.id,
            t.talep_no AS no,
            t.updated_at,
            talep_il.ad AS city,
            sahip_il.ad AS owner,
            t.sevk_foto_durumu,
            \'transfer\' AS type,
            CASE
                WHEN t.sevk_foto_durumu = \'bekleniyor\' THEN \'Sevk fotoğrafı yüklenmeli\'
                WHEN t.sevk_foto_durumu = \'duzeltme_gerekli\' THEN \'Sevk fotoğrafı yenilenmeli\'
                WHEN t.sevk_foto_durumu = \'onaylandi\' THEN \'Kargo bilgileri girilmeli\'
                ELSE \'Sevk işlemi bekliyor\'
            END AS task_label
         FROM public.talepler t
         JOIN public.iller talep_il ON talep_il.id = t.talep_eden_il_id
         JOIN public.iller sahip_il ON sahip_il.id = t.sahip_il_id
         WHERE ' . transfer_scope_sql() . '
           AND t.durum = \'onaylandi\'
           AND t.sevk_foto_durumu IN (\'bekleniyor\', \'duzeltme_gerekli\', \'onaylandi\')
           AND t.sahip_il_id IN (
               SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = $2
           )',
        [$isAdmin, $userId]
    );

    $returns = db_all(
        'SELECT
            i.id,
            i.iade_no AS no,
            i.updated_at,
            il.ad AS city,
            \'İstanbul\' AS owner,
            i.sevk_foto_durumu,
            \'return\' AS type,
            CASE
                WHEN i.sevk_foto_durumu = \'bekleniyor\' THEN \'Arıza sevk fotoğrafı yüklenmeli\'
                WHEN i.sevk_foto_durumu = \'duzeltme_gerekli\' THEN \'Arıza sevk fotoğrafı yenilenmeli\'
                WHEN i.sevk_foto_durumu = \'onaylandi\' THEN \'İstanbul kargo bilgileri girilmeli\'
                ELSE \'Sevk işlemi bekliyor\'
            END AS task_label
         FROM public.iadeler i
         JOIN public.iller il ON il.id = i.il_id
         WHERE ' . return_scope_sql() . '
           AND i.durum = \'onaylandi\'
           AND i.sevk_foto_durumu IN (\'bekleniyor\', \'duzeltme_gerekli\', \'onaylandi\')
           AND i.il_id IN (
               SELECT ki.il_id FROM public.kullanici_iller ki WHERE ki.kullanici_id = $2
           )',
        [$isAdmin, $userId]
    );

    $items = array_merge($transfers, $returns);
    usort($items, static fn(array $a, array $b): int => strcmp((string) $a['updated_at'], (string) $b['updated_at']));
    return array_slice($items, 0, max(1, $limit));
}

function pending_items(array $user, int $limit = 5): array
{
    [$isAdmin, $userId] = scope_params($user);

    $transferRows = db_all(
        'SELECT
            t.id,
            t.talep_no AS no,
            t.durum::text AS status,
            t.created_at,
            talep_il.ad AS city,
            COALESCE(sahip_il.ad, \'Atanmadı\') AS owner,
            \'transfer\' AS type
         FROM public.talepler t
         JOIN public.iller talep_il ON talep_il.id = t.talep_eden_il_id
         LEFT JOIN public.iller sahip_il ON sahip_il.id = t.sahip_il_id
         WHERE ' . transfer_scope_sql() . '
           AND t.durum NOT IN (\'teslim\', \'reddedildi\')',
        [$isAdmin, $userId]
    );

    $returnRows = db_all(
        'SELECT
            i.id,
            i.iade_no AS no,
            i.durum::text AS status,
            i.servis_asamasi,
            i.created_at,
            il.ad AS city,
            \'İstanbul\' AS owner,
            \'return\' AS type
         FROM public.iadeler i
         JOIN public.iller il ON il.id = i.il_id
         WHERE ' . return_scope_sql() . '
           AND i.durum <> \'reddedildi\'
           AND NOT (i.durum = \'teslim\' AND i.servis_asamasi = \'tamamlandi\')',
        [$isAdmin, $userId]
    );

    $items = array_merge($transferRows, $returnRows);
    usort($items, static fn(array $a, array $b): int => strcmp((string) $a['created_at'], (string) $b['created_at']));

    return array_slice(array_map(static function (array $row): array {
        try {
            $created = new DateTimeImmutable((string) $row['created_at']);
            $days = max(0, (int) $created->diff(new DateTimeImmutable('now'))->format('%a'));
        } catch (Throwable) {
            $days = 0;
        }

        $row['age'] = $days === 0 ? 'Bugün' : $days . ' gün';
        $row['tone'] = $days >= 5 ? 'critical' : ($days >= 2 ? 'warning' : 'normal');
        return $row;
    }, $items), 0, max(1, $limit));
}

function transfer_history(array $user, int $limit = 250): array
{
    [$isAdmin, $userId] = scope_params($user);

    $rows = db_all(
        'SELECT
            g.id,
            g.talep_id,
            t.talep_no AS no,
            g.eski_durum::text AS old_status,
            g.yeni_durum::text AS new_status,
            g.aksiyon AS action,
            g.aciklama AS description,
            g.created_at,
            COALESCE(p.ad_soyad, \'Sistem\') AS person,
            talep_il.ad AS request_city,
            COALESCE(sahip_il.ad, \'Atanmadı\') AS owner_city,
            t.malzeme AS material,
            t.adet AS qty
         FROM public.talep_gecmisi g
         JOIN public.talepler t ON t.id = g.talep_id
         LEFT JOIN public.profiles p ON p.id = g.yapan_id
         JOIN public.iller talep_il ON talep_il.id = t.talep_eden_il_id
         LEFT JOIN public.iller sahip_il ON sahip_il.id = t.sahip_il_id
         WHERE ' . transfer_scope_sql() . '
         ORDER BY g.created_at DESC
         LIMIT ' . max(1, min($limit, 1000)),
        [$isAdmin, $userId]
    );

    return array_map(static function (array $row): array {
        $row['qty'] = (int) ($row['qty'] ?? 0);
        $row['date'] = format_date_tr($row['created_at'] ?? null, 'd.m.Y H:i');
        $row['time_ago'] = time_ago_tr($row['created_at'] ?? null);
        return $row;
    }, $rows);
}

function sidebar_open_count(array $user): int
{
    return dashboard_stats($user)['open_requests'];
}

function available_cities_for_user(array $user): array
{
    if (user_is_admin($user)) {
        return db_all('SELECT id, ad FROM public.iller ORDER BY ad');
    }

    return db_all(
        'SELECT il.id, il.ad
         FROM public.kullanici_iller ki
         JOIN public.iller il ON il.id = ki.il_id
         WHERE ki.kullanici_id = $1
         ORDER BY il.ad',
        [(string) $user['id']]
    );
}

function user_can_use_city(array $user, int $cityId): bool
{
    if ($cityId <= 0) {
        return false;
    }

    if (user_is_admin($user)) {
        return db_value('SELECT EXISTS (SELECT 1 FROM public.iller WHERE id = $1)', [$cityId]) === 't';
    }

    return db_value(
        'SELECT EXISTS (
            SELECT 1
            FROM public.kullanici_iller
            WHERE kullanici_id = $1 AND il_id = $2
        )',
        [(string) $user['id'], $cityId]
    ) === 't';
}

function create_transfer_request(
    array $user,
    int $cityId,
    string $material,
    int $quantity,
    string $reason,
    ?int $ownerCityId = null
): array {
    $material = trim($material);
    $reason = trim($reason);
    $isAdmin = user_is_admin($user);

    if (!user_can_use_city($user, $cityId)) {
        throw new InvalidArgumentException('Bu il için talep oluşturma yetkiniz bulunmuyor.');
    }
    if ($material === '' || mb_strlen($material, 'UTF-8') > 50) {
        throw new InvalidArgumentException('Malzeme adı zorunludur ve 50 karakteri geçemez.');
    }
    if ($quantity < 1 || $quantity > 100000) {
        throw new InvalidArgumentException('Adet 1 ile 100000 arasında olmalıdır.');
    }
    if ($reason === '' || mb_strlen($reason, 'UTF-8') > 200) {
        throw new InvalidArgumentException('Talep sebebi zorunludur ve 200 karakteri geçemez.');
    }

    $status = 'beklemede';
    $resolvedOwnerCityId = null;

    if ($isAdmin) {
        if ($ownerCityId === null || $ownerCityId <= 0) {
            throw new InvalidArgumentException('Admin talep oluştururken transferi gönderecek ili seçmelidir.');
        }
        if (db_value('SELECT EXISTS (SELECT 1 FROM public.iller WHERE id = $1)', [$ownerCityId]) !== 't') {
            throw new InvalidArgumentException('Transferi gönderecek il geçersiz.');
        }
        if ($ownerCityId === $cityId) {
            throw new InvalidArgumentException('Talep eden il ile transferi gönderecek il aynı olamaz.');
        }

        $status = 'onaylandi';
        $resolvedOwnerCityId = $ownerCityId;
    }

    $row = db_one(
        'INSERT INTO public.talepler
            (talep_no, talep_eden_id, talep_eden_il_id, malzeme, adet, sebep, sahip_il_id, durum)
         VALUES
            (\'\', $1, $2, $3, $4, $5, $6, $7::public.talep_durumu)
         RETURNING id, talep_no, durum::text AS status',
        [
            (string) $user['id'],
            $cityId,
            $material,
            $quantity,
            $reason,
            $resolvedOwnerCityId,
            $status,
        ]
    );

    if ($row === null) {
        throw new RuntimeException('Transfer talebi oluşturuldu ancak kayıt bilgisi alınamadı.');
    }

    return $row;
}

function normalize_return_devices(array $devices): array
{
    $normalized = [];
    $limits = [
        'ad_soyad' => 50,
        'sicil_no' => 20,
        'departman' => 30,
        'marka_model' => 50,
        'seri_no' => 20,
        'ariza_tanimi' => 50,
        'aciklama' => 300,
    ];
    $labels = [
        'ad_soyad' => 'Ad soyad',
        'sicil_no' => 'Sicil no',
        'departman' => 'Departman',
        'marka_model' => 'Marka / model',
        'seri_no' => 'Cihaz seri no',
        'ariza_tanimi' => 'Arıza tanımı',
        'aciklama' => 'Açıklama',
    ];

    foreach ($devices as $device) {
        if (!is_array($device)) {
            continue;
        }

        $row = [
            'ad_soyad' => trim((string) ($device['ad_soyad'] ?? '')),
            'sicil_no' => trim((string) ($device['sicil_no'] ?? '')),
            'departman' => trim((string) ($device['departman'] ?? '')),
            'tarih' => (new DateTimeImmutable('today'))->format('Y-m-d'),
            'marka_model' => trim((string) ($device['marka_model'] ?? '')),
            'seri_no' => trim((string) ($device['seri_no'] ?? '')),
            'ariza_tespit_tarihi' => trim((string) ($device['ariza_tespit_tarihi'] ?? '')),
            'ariza_tanimi' => trim((string) ($device['ariza_tanimi'] ?? '')),
            'aciklama' => trim((string) ($device['aciklama'] ?? '')),
        ];

        foreach (['ad_soyad', 'sicil_no', 'departman', 'tarih', 'marka_model', 'seri_no', 'ariza_tespit_tarihi', 'ariza_tanimi'] as $required) {
            if ($row[$required] === '') {
                throw new InvalidArgumentException('Tüm zorunlu cihaz alanlarını doldurun.');
            }
        }

        foreach ($limits as $field => $limit) {
            if (mb_strlen($row[$field], 'UTF-8') > $limit) {
                throw new InvalidArgumentException($labels[$field] . ' alanı ' . $limit . ' karakteri geçemez.');
            }
        }

        $detectedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $row['ariza_tespit_tarihi']);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if ($detectedDate === false || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
            throw new InvalidArgumentException('Arıza tespit tarihi geçersiz.');
        }
        if ($detectedDate > new DateTimeImmutable('today')) {
            throw new InvalidArgumentException('Arıza tespit tarihi gelecek bir tarih olamaz.');
        }

        $normalized[] = $row;
    }

    if ($normalized === []) {
        throw new InvalidArgumentException('En az bir cihaz eklemelisiniz.');
    }
    if (count($normalized) > 25) {
        throw new InvalidArgumentException('Tek talepte en fazla 25 cihaz ekleyebilirsiniz.');
    }

    return $normalized;
}

function create_return_request(
    array $user,
    int $cityId,
    string $description,
    array $devices
): array {
    if (!user_can_use_city($user, $cityId)) {
        throw new InvalidArgumentException('Bu il için arıza talebi oluşturma yetkiniz bulunmuyor.');
    }

    $description = trim($description);
    if (mb_strlen($description, 'UTF-8') > 300) {
        throw new InvalidArgumentException('Genel açıklama 300 karakteri geçemez.');
    }

    $devices = normalize_return_devices($devices);
    $connection = db_connect();

    if (!pg_query($connection, 'BEGIN')) {
        throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
    }

    try {
        $result = pg_query_params(
            $connection,
            'INSERT INTO public.iadeler (iade_no, il_id, olusturan_id, aciklama)
             VALUES (\'\', $1, $2, NULLIF($3, \'\'))
             RETURNING id, iade_no',
            [$cityId, (string) $user['id'], $description]
        );

        if ($result === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza talebi oluşturulamadı.');
        }

        $return = pg_fetch_assoc($result);
        if (!is_array($return)) {
            throw new RuntimeException('Arıza talebi oluşturuldu ancak kayıt bilgisi alınamadı.');
        }

        foreach ($devices as $index => $device) {
            $deviceResult = pg_query_params(
                $connection,
                'INSERT INTO public.iade_cihazlari
                    (iade_id, sira, ad_soyad, sicil_no, departman, tarih, marka_model, seri_no,
                     ariza_tespit_tarihi, ariza_tanimi, aciklama)
                 VALUES
                    ($1, $2, $3, $4, $5, $6::date, $7, $8, $9::date, $10, NULLIF($11, \'\'))',
                [
                    (string) $return['id'],
                    $index + 1,
                    $device['ad_soyad'],
                    $device['sicil_no'],
                    $device['departman'],
                    $device['tarih'],
                    $device['marka_model'],
                    $device['seri_no'],
                    $device['ariza_tespit_tarihi'],
                    $device['ariza_tanimi'],
                    $device['aciklama'],
                ]
            );

            if ($deviceResult === false) {
                throw new RuntimeException(pg_last_error($connection) ?: 'Cihaz bilgileri kaydedilemedi.');
            }
        }

        return_history_add(
            $connection,
            (string) $return['id'],
            null,
            'beklemede',
            'olusturuldu',
            'Arıza talebi oluşturuldu.',
            (string) $user['id']
        );

        if (!pg_query($connection, 'COMMIT')) {
            throw new RuntimeException('Veritabanı işlemi tamamlanamadı.');
        }

        return $return;
    } catch (Throwable $exception) {
        @pg_query($connection, 'ROLLBACK');
        throw $exception;
    }
}

/**
 * Arıza tutanağı için yetkili kullanıcının erişebileceği talep ve cihazları döndürür.
 * Admin tüm illere; il sorumlusu yalnızca kendisine bağlı illere erişebilir.
 */
function return_request_document(array $user, string $returnId): ?array
{
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $returnId)) {
        return null;
    }

    [$isAdmin, $userId] = scope_params($user);

    $return = db_one(
        'SELECT
            i.id,
            i.iade_no,
            i.il_id,
            il.ad AS il_adi,
            i.olusturan_id,
            p.ad_soyad AS olusturan_adi,
            p.eposta AS olusturan_eposta,
            i.aciklama,
            i.durum::text AS durum,
            i.red_sebebi,
            i.sevk_foto_durumu,
            i.sevk_foto_red_nedeni,
            i.sevk_foto_onaylayan_id,
            i.sevk_foto_onay_tarihi,
            i.created_at,
            i.updated_at,
            i.servis_asamasi,
            i.istanbul_teslim_tarihi,
            i.tamamlanma_tarihi
         FROM public.iadeler i
         JOIN public.iller il ON il.id = i.il_id
         JOIN public.profiles p ON p.id = i.olusturan_id
         WHERE i.id = $1
           AND ' . return_scope_sql(2) . '
         LIMIT 1',
        [$returnId, $isAdmin, $userId]
    );

    if ($return === null) {
        return null;
    }

    $return['devices'] = db_all(
        'SELECT
            c.id,
            c.iade_id,
            c.sira,
            c.ad_soyad,
            c.sicil_no,
            c.departman,
            c.tarih,
            c.marka_model,
            c.seri_no,
            c.ariza_tespit_tarihi,
            c.ariza_tanimi,
            c.aciklama,
            c.created_at,
            COALESCE(r.durum, \'inceleme_bekliyor\') AS tamir_durumu,
            r.ariza_tespiti,
            r.yapilan_islem,
            r.degisen_parcalar,
            r.teknisyen_notu,
            r.servis_sonrasi_islem,
            r.stok_tarihi,
            r.stok_notu,
            r.baslama_tarihi,
            r.bitis_tarihi,
            tp.ad_soyad AS teknisyen_adi
         FROM public.iade_cihazlari c
         LEFT JOIN public.cihaz_tamir_kayitlari r ON r.iade_cihaz_id = c.id
         LEFT JOIN public.profiles tp ON tp.id = r.teknisyen_id
         WHERE c.iade_id = $1
         ORDER BY c.sira ASC, c.created_at ASC',
        [$returnId]
    );

    return $return;
}

/**
 * Kullanıcının erişebildiği tek bir transfer talebini geçmişiyle birlikte döndürür.
 */
function transfer_request_detail(array $user, string $requestId): ?array
{
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $requestId)) {
        return null;
    }

    [$isAdmin, $userId] = scope_params($user);

    $request = db_one(
        'SELECT
            t.id,
            t.talep_no AS no,
            t.talep_eden_id,
            t.talep_eden_il_id,
            t.sahip_il_id,
            p.ad_soyad AS person,
            p.eposta AS person_email,
            talep_il.ad AS request_city,
            COALESCE(sahip_il.ad, \'Atanmadı\') AS owner_city,
            t.malzeme AS material,
            t.adet AS quantity,
            t.sebep AS reason,
            t.durum::text AS status,
            t.red_sebebi AS rejection_reason,
            t.sevk_foto_durumu,
            t.sevk_foto_red_nedeni,
            t.sevk_foto_onaylayan_id,
            t.sevk_foto_onay_tarihi,
            t.teslim_tarihi,
            t.created_at,
            t.updated_at
         FROM public.talepler t
         JOIN public.profiles p ON p.id = t.talep_eden_id
         JOIN public.iller talep_il ON talep_il.id = t.talep_eden_il_id
         LEFT JOIN public.iller sahip_il ON sahip_il.id = t.sahip_il_id
         WHERE t.id = $1
           AND ' . transfer_scope_sql(2) . '
         LIMIT 1',
        [$requestId, $isAdmin, $userId]
    );

    if ($request === null) {
        return null;
    }

    $request['quantity'] = (int) $request['quantity'];
    $request['created_label'] = format_date_tr($request['created_at'] ?? null);
    $request['updated_label'] = format_date_tr($request['updated_at'] ?? null);
    $request['delivered_label'] = format_date_tr($request['teslim_tarihi'] ?? null);
    $request['history'] = db_all(
        'SELECT
            g.id,
            g.eski_durum::text AS old_status,
            g.yeni_durum::text AS new_status,
            g.aksiyon AS action,
            g.aciklama AS explanation,
            g.created_at,
            COALESCE(p.ad_soyad, \'Sistem\') AS actor
         FROM public.talep_gecmisi g
         LEFT JOIN public.profiles p ON p.id = g.yapan_id
         WHERE g.talep_id = $1
         ORDER BY g.created_at DESC, g.id DESC',
        [$requestId]
    );

    foreach ($request['history'] as &$history) {
        $history['date_label'] = format_date_tr($history['created_at'] ?? null);
        $history['time_label'] = time_ago_tr($history['created_at'] ?? null);
    }
    unset($history);

    $status = (string) $request['status'];
    $ownerCityId = (int) ($request['sahip_il_id'] ?? 0);
    $requestCityId = (int) $request['talep_eden_il_id'];

    $photoStatus = (string) ($request['sevk_foto_durumu'] ?? 'bekleniyor');
    $request['can_approve'] = user_is_admin($user) && $status === 'beklemede';
    $request['can_reject'] = user_is_admin($user) && $status === 'beklemede';
    $request['can_upload_photo'] = !user_is_admin($user)
        && $status === 'onaylandi'
        && in_array($photoStatus, ['bekleniyor', 'duzeltme_gerekli'], true)
        && $ownerCityId > 0
        && user_can_use_city($user, $ownerCityId);
    $request['can_review_photo'] = user_is_admin($user)
        && $status === 'onaylandi'
        && $photoStatus === 'onay_bekliyor';
    // Transfer kargo operasyonlarını yalnızca ilgili il sorumluları yürütür.
    // Kargo formu ancak sevk fotoğrafı admin tarafından onaylandıktan sonra açılır.
    $request['can_dispatch'] = !user_is_admin($user)
        && $status === 'onaylandi'
        && $photoStatus === 'onaylandi'
        && $ownerCityId > 0
        && user_can_use_city($user, $ownerCityId);
    $request['can_receive'] = !user_is_admin($user)
        && $status === 'yolda'
        && user_can_use_city($user, $requestCityId);
    $request['can_edit'] = (user_is_admin($user) && $status !== 'beklemede')
        || (!user_is_admin($user) && $status === 'beklemede' && (
            (string) $request['talep_eden_id'] === (string) $user['id']
            || user_can_use_city($user, $requestCityId)
        ));
    $request['cargo'] = shipment_cargo_records('transfer', $requestId);
    $request['photos'] = shipment_photo_records('transfer', $requestId);

    return $request;
}

/**
 * Arıza talebi detayını cihaz listesi ve işlem yetkileriyle döndürür.
 */
function return_request_detail(array $user, string $returnId): ?array
{
    $return = return_request_document($user, $returnId);
    if ($return === null) {
        return null;
    }

    $status = (string) $return['durum'];
    $stage = (string) ($return['servis_asamasi'] ?? 'bekliyor');
    $cityId = (int) $return['il_id'];
    $photoStatus = (string) ($return['sevk_foto_durumu'] ?? 'bekleniyor');

    $return['created_label'] = format_date_tr($return['created_at'] ?? null);
    $return['updated_label'] = format_date_tr($return['updated_at'] ?? null);
    $return['istanbul_received_label'] = format_date_tr($return['istanbul_teslim_tarihi'] ?? null, 'd.m.Y H:i');
    $return['completed_label'] = format_date_tr($return['tamamlanma_tarihi'] ?? null, 'd.m.Y H:i');

    $return['history'] = db_all(
        'SELECT
            g.id,
            g.eski_durum::text AS old_status,
            g.yeni_durum::text AS new_status,
            g.aksiyon AS action,
            g.aciklama AS explanation,
            g.created_at,
            COALESCE(p.ad_soyad, \'Sistem\') AS actor
         FROM public.iade_gecmisi g
         LEFT JOIN public.profiles p ON p.id = g.yapan_id
         WHERE g.iade_id = $1
         ORDER BY g.created_at DESC, g.id DESC',
        [$returnId]
    );

    foreach ($return['history'] as &$history) {
        $history['date_label'] = format_date_tr($history['created_at'] ?? null);
        $history['time_label'] = time_ago_tr($history['created_at'] ?? null);
    }
    unset($history);

    $return['can_approve'] = user_is_admin($user) && $status === 'beklemede';
    $return['can_reject'] = user_is_admin($user) && $status === 'beklemede';
    $return['can_upload_photo'] = !user_is_admin($user)
        && $status === 'onaylandi'
        && in_array($photoStatus, ['bekleniyor', 'duzeltme_gerekli'], true)
        && user_can_use_city($user, $cityId);
    $return['can_review_photo'] = user_is_admin($user)
        && $status === 'onaylandi'
        && $photoStatus === 'onay_bekliyor';

    // İlgili il sorumlusu fotoğraf onayından sonra İstanbul'a sevk eder.
    $return['can_dispatch'] = !user_is_admin($user)
        && $status === 'onaylandi'
        && $photoStatus === 'onaylandi'
        && user_can_use_city($user, $cityId);
    // İstanbul'a gidiş kargosunu yalnızca admin teslim alır.
    $return['can_receive'] = user_is_admin($user) && $status === 'yolda';
    $return['can_edit'] = (user_is_admin($user) && $status === 'onaylandi')
        || (!user_is_admin($user) && $status === 'beklemede' && (
            (string) $return['olusturan_id'] === (string) $user['id']
            || user_can_use_city($user, $cityId)
        ));
    $return['can_start_service'] = user_is_admin($user) && $status === 'teslim' && $stage === 'bekliyor';
    $return['can_update_repair'] = user_is_admin($user)
        && $status === 'teslim'
        && in_array($stage, ['teslim_alindi', 'tamirde', 'islemler_tamamlandi'], true);
    $returnableDeviceCount = 0;
    foreach ($return['devices'] as $device) {
        if ((string) ($device['tamir_durumu'] ?? '') === 'tamir_edildi'
            && (string) ($device['servis_sonrasi_islem'] ?? 'ile_geri_gonder') === 'ile_geri_gonder') {
            $returnableDeviceCount++;
        }
    }
    $return['returnable_device_count'] = $returnableDeviceCount;
    $return['can_return_dispatch'] = user_is_admin($user) && $stage === 'islemler_tamamlandi' && $returnableDeviceCount > 0;
    // İstanbul'dan geri gönderilen cihazları yalnızca ilgili ilin sorumlusu teslim alır.
    $return['can_return_receive'] = !user_is_admin($user)
        && $stage === 'geri_yolda'
        && user_can_use_city($user, $cityId);
    $return['cargo'] = shipment_cargo_records('ariza', $returnId);
    $return['outbound_photos'] = shipment_photo_records('ariza', $returnId);
    $return['return_photos'] = shipment_photo_records('ariza_donus', $returnId);

    return $return;
}

/**
 * Transfer talebinin durumunu rol ve il yetkisine göre güvenli biçimde değiştirir.
 */
function update_transfer_request_status(
    array $user,
    string $requestId,
    string $action,
    ?int $ownerCityId = null,
    string $reason = ''
): void {
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $requestId)) {
        throw new InvalidArgumentException('Geçersiz transfer kaydı.');
    }

    $connection = db_connect();
    if (!pg_query($connection, 'BEGIN')) {
        throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
    }

    try {
        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT
                t.id,
                t.durum::text AS status,
                t.talep_eden_il_id,
                t.sahip_il_id
             FROM public.talepler t
             WHERE t.id = $1
               AND ' . transfer_scope_sql(2) . '
             FOR UPDATE',
            [$requestId, $isAdmin, $userId]
        );

        if ($result === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Transfer kaydı okunamadı.');
        }

        $request = pg_fetch_assoc($result);
        if (!is_array($request)) {
            throw new RuntimeException('Transfer talebi bulunamadı veya bu kayda erişim yetkiniz yok.');
        }

        $oldStatus = (string) $request['status'];
        $newStatus = $oldStatus;
        $historyAction = '';
        $historyExplanation = null;
        $updateSql = '';
        $updateParams = [];

        switch ($action) {
            case 'approve':
                if (!user_is_admin($user)) {
                    throw new RuntimeException('Talebi yalnızca admin onaylayabilir.');
                }
                if ($oldStatus !== 'beklemede') {
                    throw new RuntimeException('Yalnızca onay bekleyen talepler onaylanabilir.');
                }
                if ($ownerCityId === null || $ownerCityId <= 0 || db_value('SELECT EXISTS (SELECT 1 FROM public.iller WHERE id = $1)', [$ownerCityId]) !== 't') {
                    throw new InvalidArgumentException('Geçerli bir sahip il seçmelisiniz.');
                }
                $newStatus = 'onaylandi';
                $historyAction = 'onaylandi';
                $updateSql = 'UPDATE public.talepler
                              SET durum = $1::public.talep_durumu,
                                  sahip_il_id = $2,
                                  red_sebebi = NULL,
                                  sevk_foto_durumu = \'bekleniyor\',
                                  sevk_foto_red_nedeni = NULL,
                                  sevk_foto_onaylayan_id = NULL,
                                  sevk_foto_onay_tarihi = NULL
                              WHERE id = $3';
                $updateParams = [$newStatus, $ownerCityId, $requestId];
                break;

            case 'reject':
                if (!user_is_admin($user)) {
                    throw new RuntimeException('Talebi yalnızca admin reddedebilir.');
                }
                if ($oldStatus !== 'beklemede') {
                    throw new RuntimeException('Yalnızca onay bekleyen talepler reddedilebilir.');
                }
                $reason = trim($reason);
                if ($reason === '' || mb_strlen($reason, 'UTF-8') > 200) {
                    throw new InvalidArgumentException('Ret sebebi zorunludur ve 200 karakteri geçemez.');
                }
                $newStatus = 'reddedildi';
                $historyAction = 'reddedildi';
                $historyExplanation = $reason;
                $updateSql = 'UPDATE public.talepler
                              SET durum = $1::public.talep_durumu,
                                  red_sebebi = $2,
                                  sevk_foto_durumu = \'iptal\'
                              WHERE id = $3';
                $updateParams = [$newStatus, $reason, $requestId];
                break;

            case 'dispatch':
                if (user_is_admin($user)) {
                    throw new RuntimeException('Transferi kargoya verme işlemini yalnızca gönderen ilin sorumlusu yapabilir.');
                }
                if ($oldStatus !== 'onaylandi') {
                    throw new RuntimeException('Yalnızca onaylanmış talepler yola çıkarılabilir.');
                }
                $assignedCityId = (int) ($request['sahip_il_id'] ?? 0);
                if ($assignedCityId <= 0 || !user_can_use_city($user, $assignedCityId)) {
                    throw new RuntimeException('Bu talebi yola çıkarma yetkiniz yok.');
                }
                $newStatus = 'yolda';
                $historyAction = 'yola_cikti';
                $updateSql = 'UPDATE public.talepler SET durum = $1::public.talep_durumu WHERE id = $2';
                $updateParams = [$newStatus, $requestId];
                break;

            case 'receive':
                if (user_is_admin($user)) {
                    throw new RuntimeException('Transferi teslim alma işlemini yalnızca alıcı ilin sorumlusu yapabilir.');
                }
                if ($oldStatus !== 'yolda') {
                    throw new RuntimeException('Yalnızca yoldaki talepler teslim alınabilir.');
                }
                $requestCityId = (int) $request['talep_eden_il_id'];
                if (!user_can_use_city($user, $requestCityId)) {
                    throw new RuntimeException('Bu talebi teslim alma yetkiniz yok.');
                }
                $newStatus = 'teslim';
                $historyAction = 'teslim_alindi';
                $updateSql = 'UPDATE public.talepler SET durum = $1::public.talep_durumu, teslim_tarihi = NOW() WHERE id = $2';
                $updateParams = [$newStatus, $requestId];
                break;

            default:
                throw new InvalidArgumentException('Geçersiz transfer işlemi.');
        }

        $updateResult = pg_query_params($connection, $updateSql, $updateParams);
        if ($updateResult === false || pg_affected_rows($updateResult) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Transfer durumu güncellenemedi.');
        }

        $historyResult = pg_query_params(
            $connection,
            'INSERT INTO public.talep_gecmisi
                (talep_id, eski_durum, yeni_durum, aksiyon, aciklama, yapan_id)
             VALUES
                ($1, $2::public.talep_durumu, $3::public.talep_durumu, $4, $5, $6)',
            [$requestId, $oldStatus, $newStatus, $historyAction, $historyExplanation, (string) $user['id']]
        );

        if ($historyResult === false) {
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

/**
 * Arıza talebinin durum akışını yönetir.
 */
function update_return_request_status(
    array $user,
    string $returnId,
    string $action,
    string $reason = ''
): void {
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $returnId)) {
        throw new InvalidArgumentException('Geçersiz arıza kaydı.');
    }

    $connection = db_connect();
    if (!pg_query($connection, 'BEGIN')) {
        throw new RuntimeException('Veritabanı işlemi başlatılamadı.');
    }

    try {
        [$isAdmin, $userId] = scope_params($user);
        $result = pg_query_params(
            $connection,
            'SELECT i.id, i.il_id, i.durum::text AS status, i.sevk_foto_durumu
             FROM public.iadeler i
             WHERE i.id = $1
               AND ' . return_scope_sql(2) . '
             FOR UPDATE',
            [$returnId, $isAdmin, $userId]
        );

        if ($result === false) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza kaydı okunamadı.');
        }

        $return = pg_fetch_assoc($result);
        if (!is_array($return)) {
            throw new RuntimeException('Arıza talebi bulunamadı veya bu kayda erişim yetkiniz yok.');
        }

        $oldStatus = (string) $return['status'];
        $newStatus = $oldStatus;
        $updateSql = '';
        $updateParams = [];
        $historyAction = '';
        $historyText = '';

        switch ($action) {
            case 'approve':
                if (!user_is_admin($user)) {
                    throw new RuntimeException('Arıza talebini yalnızca admin onaylayabilir.');
                }
                if ($oldStatus !== 'beklemede') {
                    throw new RuntimeException('Yalnızca onay bekleyen arıza talepleri onaylanabilir.');
                }
                $newStatus = 'onaylandi';
                $updateSql = 'UPDATE public.iadeler
                              SET durum = $1::public.talep_durumu,
                                  red_sebebi = NULL,
                                  sevk_foto_durumu = \'bekleniyor\',
                                  sevk_foto_red_nedeni = NULL,
                                  sevk_foto_onaylayan_id = NULL,
                                  sevk_foto_onay_tarihi = NULL
                              WHERE id = $2';
                $updateParams = [$newStatus, $returnId];
                $historyAction = 'onaylandi';
                $historyText = 'Arıza talebi onaylandı. İl sorumlusu sevk fotoğrafı yükleyebilir.';
                break;

            case 'reject':
                if (!user_is_admin($user)) {
                    throw new RuntimeException('Arıza talebini yalnızca admin reddedebilir.');
                }
                if ($oldStatus !== 'beklemede') {
                    throw new RuntimeException('Yalnızca onay bekleyen arıza talepleri reddedilebilir.');
                }
                $reason = trim($reason);
                if ($reason === '' || mb_strlen($reason, 'UTF-8') > 200) {
                    throw new InvalidArgumentException('Ret sebebi zorunludur ve 200 karakteri geçemez.');
                }
                $newStatus = 'reddedildi';
                $updateSql = 'UPDATE public.iadeler
                              SET durum = $1::public.talep_durumu,
                                  red_sebebi = $2,
                                  sevk_foto_durumu = \'iptal\'
                              WHERE id = $3';
                $updateParams = [$newStatus, $reason, $returnId];
                $historyAction = 'reddedildi';
                $historyText = $reason;
                break;

            case 'dispatch':
                if (user_is_admin($user)) {
                    throw new RuntimeException('Arıza talebini İstanbul’a yalnızca ilgili ilin sorumlusu gönderebilir.');
                }
                if ($oldStatus !== 'onaylandi' || (string) $return['sevk_foto_durumu'] !== 'onaylandi') {
                    throw new RuntimeException('Arıza sevk fotoğrafı onaylanmadan kargoya verilemez.');
                }
                if (!user_can_use_city($user, (int) $return['il_id'])) {
                    throw new RuntimeException('Bu arıza talebini İstanbul’a gönderme yetkiniz yok.');
                }
                $newStatus = 'yolda';
                $updateSql = 'UPDATE public.iadeler SET durum = $1::public.talep_durumu WHERE id = $2';
                $updateParams = [$newStatus, $returnId];
                $historyAction = 'yola_cikti';
                $historyText = 'Arıza cihazları İstanbul’a kargoya verildi.';
                break;

            case 'receive':
                if (!user_is_admin($user)) {
                    throw new RuntimeException('Arıza kargosunu yalnızca admin teslim alabilir.');
                }
                if ($oldStatus !== 'yolda') {
                    throw new RuntimeException('Yalnızca yoldaki arıza talepleri teslim alınabilir.');
                }
                $newStatus = 'teslim';
                $updateSql = 'UPDATE public.iadeler SET durum = $1::public.talep_durumu WHERE id = $2';
                $updateParams = [$newStatus, $returnId];
                $historyAction = 'istanbul_teslim_aldi';
                $historyText = 'Arıza kargosu İstanbul’da teslim alındı.';
                break;

            default:
                throw new InvalidArgumentException('Geçersiz arıza işlemi.');
        }

        $updateResult = pg_query_params($connection, $updateSql, $updateParams);
        if ($updateResult === false || pg_affected_rows($updateResult) !== 1) {
            throw new RuntimeException(pg_last_error($connection) ?: 'Arıza durumu güncellenemedi.');
        }

        return_history_add(
            $connection,
            $returnId,
            $oldStatus,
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

/**
 * Admin Excel dışa aktarımı için transfer ve arıza cihaz hareketlerini döndürür.
 * Kişisel bilgiler özellikle dahil edilmez; yalnızca ürünün nereden nereye gittiği gösterilir.
 */
function export_product_movements(string $returnDestination = 'İstanbul IT Merkezi'): array
{
    return db_all(
        "SELECT
            'Transfer'::text AS request_type,
            t.talep_no AS request_no,
            t.malzeme AS product,
            COALESCE(source_city.ad, 'Atanmadı') AS source_city,
            destination_city.ad AS destination_city,
            t.adet::integer AS quantity,
            t.durum::text AS status,
            t.created_at
         FROM public.talepler t
         JOIN public.iller destination_city ON destination_city.id = t.talep_eden_il_id
         LEFT JOIN public.iller source_city ON source_city.id = t.sahip_il_id

         UNION ALL

         SELECT
            'Arıza'::text AS request_type,
            i.iade_no AS request_no,
            c.marka_model AS product,
            source_city.ad AS source_city,
            $1::text AS destination_city,
            1::integer AS quantity,
            i.durum::text AS status,
            i.created_at
         FROM public.iadeler i
         JOIN public.iller source_city ON source_city.id = i.il_id
         JOIN public.iade_cihazlari c ON c.iade_id = i.id

         ORDER BY created_at DESC, request_no DESC, product ASC",
        [$returnDestination]
    );
}

/**
 * Raporlar ekranında kullanılacak özet ve grafik verilerini hazırlar.
 * Admin tüm kayıtları, il sorumlusu ise yalnızca yetkili olduğu illeri görür.
 */
function reports_data(array $user): array
{
    [$isAdmin, $userId] = scope_params($user);

    $typeRow = db_one(
        'SELECT
            (SELECT COUNT(*)::integer FROM public.talepler t WHERE ' . report_transfer_scope_sql(1) . ') AS transfer_total,
            (SELECT COUNT(*)::integer FROM public.iadeler i WHERE ' . report_return_scope_sql(3) . ') AS return_total',
        [$isAdmin, $userId, $isAdmin, $userId]
    ) ?? ['transfer_total' => 0, 'return_total' => 0];

    $monthlyRows = db_all(
        'WITH months AS (
            SELECT generate_series(
                date_trunc(\'month\', CURRENT_DATE) - interval \'11 months\',
                date_trunc(\'month\', CURRENT_DATE),
                interval \'1 month\'
            ) AS month_start
         ),
         transfer_counts AS (
            SELECT date_trunc(\'month\', t.created_at) AS month_start, COUNT(*)::integer AS total
            FROM public.talepler t
            WHERE ' . report_transfer_scope_sql(1) . '
              AND t.created_at >= date_trunc(\'month\', CURRENT_DATE) - interval \'11 months\'
            GROUP BY 1
         ),
         return_counts AS (
            SELECT date_trunc(\'month\', i.created_at) AS month_start, COUNT(*)::integer AS total
            FROM public.iadeler i
            WHERE ' . report_return_scope_sql(3) . '
              AND i.created_at >= date_trunc(\'month\', CURRENT_DATE) - interval \'11 months\'
            GROUP BY 1
         )
         SELECT
            to_char(m.month_start, \'YYYY-MM\') AS month_key,
            COALESCE(t.total, 0)::integer AS transfer_total,
            COALESCE(r.total, 0)::integer AS return_total
         FROM months m
         LEFT JOIN transfer_counts t ON t.month_start = m.month_start
         LEFT JOIN return_counts r ON r.month_start = m.month_start
         ORDER BY m.month_start',
        [$isAdmin, $userId, $isAdmin, $userId]
    );

    $productRows = db_all(
        'WITH transfer_products AS (
            SELECT
                LOWER(BTRIM(t.malzeme)) AS product_key,
                MIN(BTRIM(t.malzeme)) AS label,
                SUM(t.adet)::integer AS transfer_total
            FROM public.talepler t
            WHERE ' . report_transfer_scope_sql(1) . '
              AND NULLIF(BTRIM(t.malzeme), \'\') IS NOT NULL
            GROUP BY LOWER(BTRIM(t.malzeme))
         ),
         return_products AS (
            SELECT
                LOWER(BTRIM(c.marka_model)) AS product_key,
                MIN(BTRIM(c.marka_model)) AS label,
                COUNT(c.id)::integer AS return_total
            FROM public.iadeler i
            JOIN public.iade_cihazlari c ON c.iade_id = i.id
            WHERE ' . report_return_scope_sql(3) . '
              AND NULLIF(BTRIM(c.marka_model), \'\') IS NOT NULL
            GROUP BY LOWER(BTRIM(c.marka_model))
         )
         SELECT
            COALESCE(tp.product_key, rp.product_key) AS product_key,
            COALESCE(tp.label, rp.label, \'—\') AS label,
            COALESCE(tp.transfer_total, 0)::integer AS transfer_total,
            COALESCE(rp.return_total, 0)::integer AS return_total,
            (COALESCE(tp.transfer_total, 0) + COALESCE(rp.return_total, 0))::integer AS total
         FROM transfer_products tp
         FULL OUTER JOIN return_products rp ON rp.product_key = tp.product_key
         ORDER BY total DESC, label ASC
         LIMIT 10',
        [$isAdmin, $userId, $isAdmin, $userId]
    );

    // İl sıralamaları yalnızca admin raporunda gösterilir. İl sorumluları için
    // aylık, ürün ve tür dağılımı zaten yetkili oldukları illere göre filtrelenir.
    $transferCityRows = [];
    $returnCityRows = [];

    if (user_is_admin($user)) {
        $transferCityRows = db_all(
            'SELECT il.ad AS label, COUNT(*)::integer AS total
             FROM public.talepler t
             JOIN public.iller il ON il.id = t.talep_eden_il_id
             GROUP BY il.ad
             ORDER BY total DESC, il.ad ASC
             LIMIT 8'
        );

        $returnCityRows = db_all(
            'SELECT il.ad AS label, COUNT(*)::integer AS total
             FROM public.iadeler i
             JOIN public.iller il ON il.id = i.il_id
             GROUP BY il.ad
             ORDER BY total DESC, il.ad ASC
             LIMIT 8'
        );
    }

    $monthsTr = [
        '01' => 'Oca', '02' => 'Şub', '03' => 'Mar', '04' => 'Nis',
        '05' => 'May', '06' => 'Haz', '07' => 'Tem', '08' => 'Ağu',
        '09' => 'Eyl', '10' => 'Eki', '11' => 'Kas', '12' => 'Ara',
    ];
    foreach ($monthlyRows as &$row) {
        $key = (string) ($row['month_key'] ?? '');
        $month = substr($key, 5, 2);
        $row['label'] = ($monthsTr[$month] ?? $month) . ' ' . substr($key, 2, 2);
        $row['transfer_total'] = (int) ($row['transfer_total'] ?? 0);
        $row['return_total'] = (int) ($row['return_total'] ?? 0);
    }
    unset($row);

    return [
        'type_distribution' => [
            'transfer' => (int) ($typeRow['transfer_total'] ?? 0),
            'return' => (int) ($typeRow['return_total'] ?? 0),
        ],
        'monthly' => $monthlyRows,
        'products' => array_map(static fn(array $row): array => [
            'label' => (string) ($row['label'] ?? '—'),
            'transfer_total' => (int) ($row['transfer_total'] ?? 0),
            'return_total' => (int) ($row['return_total'] ?? 0),
            'total' => (int) ($row['total'] ?? 0),
        ], $productRows),
        'transfer_cities' => array_map(static fn(array $row): array => [
            'label' => (string) ($row['label'] ?? '—'),
            'total' => (int) ($row['total'] ?? 0),
        ], $transferCityRows),
        'return_cities' => array_map(static fn(array $row): array => [
            'label' => (string) ($row['label'] ?? '—'),
            'total' => (int) ($row['total'] ?? 0),
        ], $returnCityRows),
    ];
}

/**
 * Kullanıcılar ekranı için kullanıcı, il ve mevcut atama bilgilerini döndürür.
 * Bu ekran yalnızca admin tarafından kullanılabilir.
 */
function users_management_data(array $user): array
{
    if (!user_is_admin($user)) {
        throw new RuntimeException('Bu sayfayı görüntülemek için yönetici yetkisi gerekir.');
    }

    $profiles = db_all(
        'SELECT id, id AS kullanici_no, ad_soyad, eposta, rol::text AS rol, aktif, created_at
         FROM public.profiles
         ORDER BY CASE WHEN rol = \'admin\' THEN 0 ELSE 1 END, ad_soyad ASC'
    );

    $cities = db_all('SELECT id, ad FROM public.iller ORDER BY ad ASC');
    $assignments = db_all(
        'SELECT ki.kullanici_id, il.id AS il_id, il.ad
         FROM public.kullanici_iller ki
         JOIN public.iller il ON il.id = ki.il_id
         ORDER BY il.ad ASC'
    );

    $byUser = [];
    foreach ($assignments as $assignment) {
        $id = (string) ($assignment['kullanici_id'] ?? '');
        $byUser[$id][] = [
            'id' => (int) ($assignment['il_id'] ?? 0),
            'ad' => (string) ($assignment['ad'] ?? ''),
        ];
    }

    foreach ($profiles as &$profile) {
        $id = (string) ($profile['id'] ?? '');
        $profile['aktif'] = ($profile['aktif'] ?? 'f') === 't';
        $profile['cities'] = $byUser[$id] ?? [];
        $profile['city_ids'] = array_map(
            static fn(array $city): int => (int) $city['id'],
            $profile['cities']
        );
    }
    unset($profile);

    return [
        'users' => $profiles,
        'cities' => array_map(static fn(array $city): array => [
            'id' => (int) ($city['id'] ?? 0),
            'ad' => (string) ($city['ad'] ?? ''),
        ], $cities),
    ];
}

/**
 * İl sorumlusunun erişebileceği illeri günceller.
 * Admin kullanıcılar tüm illeri görebildiği için onlara il ataması yapılmaz.
 */
function update_user_city_assignments(array $actor, string $targetUserId, array $cityIds): void
{
    if (!user_is_admin($actor)) {
        throw new RuntimeException('İl ataması yapmak için yönetici yetkisi gerekir.');
    }

    $targetUserIdValue = filter_var($targetUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99999]]);
    if ($targetUserIdValue === false) {
        throw new RuntimeException('Geçersiz kullanıcı kimliği.');
    }
    $targetUserId = (string) $targetUserIdValue;

    $target = db_one(
        'SELECT id, ad_soyad, rol::text AS rol FROM public.profiles WHERE id = $1 LIMIT 1',
        [$targetUserId]
    );
    if ($target === null) {
        throw new RuntimeException('Kullanıcı bulunamadı.');
    }
    if (($target['rol'] ?? '') === 'admin') {
        throw new RuntimeException('Yönetici kullanıcılar tüm illere erişir; ayrıca il ataması yapılamaz.');
    }

    $normalized = [];
    foreach ($cityIds as $cityId) {
        $id = filter_var($cityId, FILTER_VALIDATE_INT);
        if ($id !== false && $id > 0) {
            $normalized[] = (int) $id;
        }
    }
    $normalized = array_values(array_unique($normalized));

    if ($normalized !== []) {
        $validRows = db_all('SELECT id FROM public.iller WHERE id = ANY($1::smallint[])', ['{' . implode(',', $normalized) . '}']);
        $validIds = array_map(static fn(array $row): int => (int) $row['id'], $validRows);
        sort($normalized);
        sort($validIds);
        if ($normalized !== $validIds) {
            throw new RuntimeException('Seçilen illerden biri geçersiz.');
        }
    }

    db_query('BEGIN');
    try {
        db_query('DELETE FROM public.kullanici_iller WHERE kullanici_id = $1', [$targetUserId]);
        foreach ($normalized as $cityId) {
            db_query(
                'INSERT INTO public.kullanici_iller (kullanici_id, il_id) VALUES ($1, $2::smallint)',
                [$targetUserId, $cityId]
            );
        }
        db_query('COMMIT');
    } catch (Throwable $exception) {
        try {
            db_query('ROLLBACK');
        } catch (Throwable) {
        }
        throw $exception;
    }
}


/**
 * Admin panelinden yeni kullanıcı oluşturur.
 *
 * @return array{id:string,ad_soyad:string,eposta:string,rol:string,aktif:bool}
 */
function create_user_account(
    array $actor,
    string $name,
    string $email,
    string $password,
    string $role,
    bool $active = true,
    array $cityIds = []
): array {
    if (!user_is_admin($actor)) {
        throw new RuntimeException('Kullanıcı oluşturmak için yönetici yetkisi gerekir.');
    }

    $name = trim($name);
    $email = mb_strtolower(trim($email), 'UTF-8');
    $role = trim($role);

    if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 50) {
        throw new InvalidArgumentException('Ad soyad 2 ile 50 karakter arasında olmalıdır.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Geçerli bir e-posta adresi giriniz.');
    }
    $policyError = password_policy_error($password);
    if ($policyError !== null) {
        throw new InvalidArgumentException($policyError);
    }
    if (!in_array($role, ['admin', 'il_sorumlusu'], true)) {
        throw new InvalidArgumentException('Geçersiz kullanıcı rolü.');
    }
    if ((int) db_value('SELECT COUNT(*) FROM public.profiles WHERE LOWER(eposta) = LOWER($1)', [$email]) > 0) {
        throw new RuntimeException('Bu e-posta adresiyle kayıtlı bir kullanıcı zaten var.');
    }

    $normalizedCities = [];
    foreach ($cityIds as $cityId) {
        $id = filter_var($cityId, FILTER_VALIDATE_INT);
        if ($id !== false && $id > 0) {
            $normalizedCities[] = (int) $id;
        }
    }
    $normalizedCities = array_values(array_unique($normalizedCities));

    if ($role === 'il_sorumlusu' && $normalizedCities !== []) {
        $validRows = db_all(
            'SELECT id FROM public.iller WHERE id = ANY($1::smallint[])',
            ['{' . implode(',', $normalizedCities) . '}']
        );
        $validIds = array_map(static fn(array $row): int => (int) $row['id'], $validRows);
        sort($normalizedCities);
        sort($validIds);
        if ($normalizedCities !== $validIds) {
            throw new RuntimeException('Seçilen illerden biri geçersiz.');
        }
    }

    db_query('BEGIN');
    try {
        $created = db_one(
            'INSERT INTO public.profiles (ad_soyad, eposta, sifre_hash, rol, aktif, sifre_degistirme_zorunlu)
             VALUES ($1, $2, $3, $4::public.kullanici_rolu, $5::boolean, true)
             RETURNING id, id AS kullanici_no, ad_soyad, eposta, rol::text AS rol, aktif',
            [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $active ? 'true' : 'false']
        );

        if ($created === null) {
            throw new RuntimeException('Kullanıcı oluşturulamadı.');
        }

        if ($role === 'il_sorumlusu') {
            foreach ($normalizedCities as $cityId) {
                db_query(
                    'INSERT INTO public.kullanici_iller (kullanici_id, il_id)
                     VALUES ($1, $2::smallint)',
                    [(string) $created['id'], $cityId]
                );
            }
        }

        db_query('COMMIT');

        return [
            'id' => (string) $created['id'],
            'kullanici_no' => (int) ($created['kullanici_no'] ?? 0),
            'ad_soyad' => (string) $created['ad_soyad'],
            'eposta' => (string) $created['eposta'],
            'rol' => (string) $created['rol'],
            'aktif' => ($created['aktif'] ?? 'f') === 't',
        ];
    } catch (Throwable $exception) {
        try {
            db_query('ROLLBACK');
        } catch (Throwable) {
        }
        throw $exception;
    }
}

/**
 * Bir kullanıcının rolünü ve aktiflik durumunu günceller.
 *
 * @return array{before:array,after:array}
 */
function update_user_access(
    array $actor,
    string $targetUserId,
    string $role,
    bool $active
): array {
    if (!user_is_admin($actor)) {
        throw new RuntimeException('Kullanıcı yetkisi düzenlemek için yönetici yetkisi gerekir.');
    }
    $targetUserIdValue = filter_var($targetUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99999]]);
    if ($targetUserIdValue === false) {
        throw new RuntimeException('Geçersiz kullanıcı kimliği.');
    }
    $targetUserId = (string) $targetUserIdValue;
    if (!in_array($role, ['admin', 'il_sorumlusu'], true)) {
        throw new InvalidArgumentException('Geçersiz kullanıcı rolü.');
    }

    db_query('BEGIN');
    try {
        $before = db_one(
            'SELECT id, id AS kullanici_no, ad_soyad, eposta, rol::text AS rol, aktif
             FROM public.profiles
             WHERE id = $1
             FOR UPDATE',
            [$targetUserId]
        );
        if ($before === null) {
            throw new RuntimeException('Kullanıcı bulunamadı.');
        }

        $isSelf = (string) $actor['id'] === $targetUserId;
        if ($isSelf && ($role !== 'admin' || !$active)) {
            throw new RuntimeException('Kendi yönetici yetkinizi kaldıramaz veya hesabınızı pasife alamazsınız.');
        }

        $wasActiveAdmin = (string) $before['rol'] === 'admin' && ($before['aktif'] ?? 'f') === 't';
        $willBeActiveAdmin = $role === 'admin' && $active;
        if ($wasActiveAdmin && !$willBeActiveAdmin) {
            $activeAdminCount = (int) db_value(
                'SELECT COUNT(*) FROM public.profiles WHERE rol = \'admin\'::public.kullanici_rolu AND aktif = true'
            );
            if ($activeAdminCount <= 1) {
                throw new RuntimeException('Sistemde en az bir aktif admin hesabı bulunmalıdır.');
            }
        }

        $after = db_one(
            'UPDATE public.profiles
             SET rol = $1::public.kullanici_rolu,
                 aktif = $2::boolean,
                 updated_at = NOW()
             WHERE id = $3
             RETURNING id, id AS kullanici_no, ad_soyad, eposta, rol::text AS rol, aktif',
            [$role, $active ? 'true' : 'false', $targetUserId]
        );
        if ($after === null) {
            throw new RuntimeException('Kullanıcı yetkisi güncellenemedi.');
        }

        if ($role === 'admin') {
            db_query('DELETE FROM public.kullanici_iller WHERE kullanici_id = $1', [$targetUserId]);
        }

        db_query('COMMIT');

        return [
            'before' => [
                'id' => (string) $before['id'],
                'ad_soyad' => (string) $before['ad_soyad'],
                'eposta' => (string) $before['eposta'],
                'rol' => (string) $before['rol'],
                'aktif' => ($before['aktif'] ?? 'f') === 't',
            ],
            'after' => [
                'id' => (string) $after['id'],
                'ad_soyad' => (string) $after['ad_soyad'],
                'eposta' => (string) $after['eposta'],
                'rol' => (string) $after['rol'],
                'aktif' => ($after['aktif'] ?? 'f') === 't',
            ],
        ];
    } catch (Throwable $exception) {
        try {
            db_query('ROLLBACK');
        } catch (Throwable) {
        }
        throw $exception;
    }
}
