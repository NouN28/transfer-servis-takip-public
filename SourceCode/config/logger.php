<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/**
 * Sistem loglarına yazılmadan önce parola ve gizli alanları ayıklar.
 */
function system_log_sanitize(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }

    $blockedFragments = [
        'password', 'pass', 'sifre', 'şifre', 'sifre_hash', 'smtp_sifre',
        'token', 'csrf', 'secret', 'api_key', 'apikey', 'authorization', 'bearer',
        'private_key', 'access_key', 'refresh', 'session', 'cookie',
    ];

    $clean = [];
    foreach ($value as $key => $item) {
        $normalizedKey = mb_strtolower((string) $key, 'UTF-8');
        foreach ($blockedFragments as $fragment) {
            if (str_contains($normalizedKey, $fragment)) {
                $clean[$key] = '[GİZLENDİ]';
                continue 2;
            }
        }
        $clean[$key] = is_array($item) ? system_log_sanitize($item) : $item;
    }

    return $clean;
}

/**
 * Log ekranında yalnızca arayüzden kolayca görülemeyen kritik değişiklikler tutulur.
 * Talep oluşturma ve durum geçişleri zaten talep geçmişinde görünür; bu yüzden
 * sistem loglarını gereksiz yere kalabalıklaştırmaz.
 */
function system_log_audit_actions(): array
{
    return [
        'giris_basarili',
        'giris_basarisiz',
        'cikis_yapildi',
        'transfer_guncellendi',
        'transfer_guncelleme_basarisiz',
        'ariza_guncellendi',
        'ariza_guncelleme_basarisiz',
        'kullanici_il_atamasi_guncellendi',
        'kullanici_olusturuldu',
        'kullanici_olusturma_basarisiz',
        'kullanici_yetki_guncellendi',
        'kullanici_yetki_guncelleme_basarisiz',
        'profil_guncellendi',
        'sifre_degistirildi',
        'sistem_ayarlari_guncellendi',
        'smtp_ayarlari_guncellendi',
        'kargo_bilgileri_guncellendi',
        'kargo_bilgileri_guncelleme_basarisiz',
    ];
}

function system_log_is_audit_action(string $actionType): bool
{
    return true;
}

function system_log_audit_actions_sql(): string
{
    return implode(', ', array_map(
        static fn(string $action): string => "'" . str_replace("'", "''", $action) . "'",
        system_log_audit_actions()
    ));
}

function system_log_user_id_or_null(mixed $value): ?int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99999]]);
    return $id === false ? null : (int) $id;
}

function system_log_uuid_or_null(?string $value): ?string
{
    $value = trim((string) $value);
    // Seed verilerde 00000000-0000-0000-0000-... biçimindeki UUID'ler de
    // kullanıldığı için sürüm/variant nibble'larını zorlamıyoruz.
    return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value)
        ? $value
        : null;
}


/** Karşılaştırmada boş metin/null ve eşdeğer basit değerleri aynı kabul eder. */
function system_log_scalar_for_compare(mixed $value): mixed
{
    if ($value === null) {
        return '';
    }
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    if (is_int($value) || is_float($value)) {
        return (string) $value;
    }
    if (is_string($value)) {
        return trim($value);
    }
    return $value;
}

/** JSON/log verisini karşılaştırma için tutarlı hâle getirir. */
function system_log_normalize_for_compare(mixed $value): mixed
{
    if (!is_array($value)) {
        return system_log_scalar_for_compare($value);
    }

    if (!array_is_list($value)) {
        ksort($value);
    }

    foreach ($value as $key => $item) {
        $value[$key] = system_log_normalize_for_compare($item);
    }

    return $value;
}

/**
 * Eski ve yeni veride yalnızca gerçekten değişen alanları döndürür.
 * Liste biçimindeki alanlar (ör. cihazlar) değiştiğinde bütün liste korunur.
 *
 * @return array{old:mixed,new:mixed,changed:bool}
 */
function system_log_changed_pair(mixed $oldValue, mixed $newValue): array
{
    if (is_array($oldValue) && is_array($newValue) && array_is_list($oldValue) && array_is_list($newValue)) {
        $oldChanged = [];
        $newChanged = [];
        $max = max(count($oldValue), count($newValue));

        for ($index = 0; $index < $max; $index++) {
            $hasOld = array_key_exists($index, $oldValue);
            $hasNew = array_key_exists($index, $newValue);
            $child = system_log_changed_pair(
                $hasOld ? $oldValue[$index] : null,
                $hasNew ? $newValue[$index] : null
            );

            if ($child['changed']) {
                // Sayısal anahtar tek başına JSON dizisine dönüşebildiği için okunur
                // ve her zaman nesne olarak kodlanan bir anahtar kullanıyoruz.
                $key = 'kayit_' . ($index + 1);
                $oldChanged[$key] = $child['old'];
                $newChanged[$key] = $child['new'];
            }
        }

        return [
            'old' => $oldChanged,
            'new' => $newChanged,
            'changed' => $oldChanged !== [] || $newChanged !== [],
        ];
    }

    if (is_array($oldValue) && is_array($newValue) && !array_is_list($oldValue) && !array_is_list($newValue)) {
        $oldChanged = [];
        $newChanged = [];

        // Yeni veri çoğu işlemde yalnızca güncellenebilir alanları içerir.
        // Eski kayıtta olup yeni veride hiç gönderilmeyen teknik alanları değişmiş sayma.
        if (array_key_exists('eski_durum', $oldValue) && array_key_exists('durum', $newValue) && !array_key_exists('durum', $oldValue)) {
            $oldValue['durum'] = $oldValue['eski_durum'];
        }
        $keys = array_keys($newValue);

        foreach ($keys as $key) {
            $hasOld = array_key_exists($key, $oldValue);
            $hasNew = array_key_exists($key, $newValue);
            $child = system_log_changed_pair(
                $hasOld ? $oldValue[$key] : null,
                $hasNew ? $newValue[$key] : null
            );

            if ($child['changed']) {
                $oldChanged[$key] = $child['old'];
                $newChanged[$key] = $child['new'];
            }
        }

        return [
            'old' => $oldChanged,
            'new' => $newChanged,
            'changed' => $oldChanged !== [] || $newChanged !== [],
        ];
    }

    $oldNormalized = system_log_normalize_for_compare($oldValue);
    $newNormalized = system_log_normalize_for_compare($newValue);
    $changed = json_encode($oldNormalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        !== json_encode($newNormalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return [
        'old' => $changed ? $oldValue : null,
        'new' => $changed ? $newValue : null,
        'changed' => $changed,
    ];
}

/**
 * Kritik işlemi public.sistem_loglari tablosuna kaydeder.
 * Log yazma hatası ana işlemi bozmaz; hata storage/logs/error.log dosyasına düşer.
 */
function system_log_add(
    ?string $userId,
    string $actionType,
    string $description,
    ?string $recordType = null,
    ?string $recordId = null,
    ?string $recordNo = null,
    ?array $oldData = null,
    ?array $newData = null,
    bool $successful = true,
    ?string $errorMessage = null
): bool {
    $actionType = mb_substr(trim($actionType), 0, 60, 'UTF-8');

    try {
        $description = mb_substr(trim($description), 0, 100, 'UTF-8');
        $recordType = $recordType !== null ? mb_substr(trim($recordType), 0, 25, 'UTF-8') : null;
        $recordNo = $recordNo !== null ? mb_substr(trim($recordNo), 0, 30, 'UTF-8') : null;
        $errorMessage = $errorMessage !== null ? mb_substr(trim($errorMessage), 0, 500, 'UTF-8') : null;

        $sanitizedOld = $oldData !== null ? system_log_sanitize($oldData) : null;
        $sanitizedNew = $newData !== null ? system_log_sanitize($newData) : null;

        // Başarılı değişikliklerde sadece farklı alanları sakla. Böylece log detayı
        // tüm kayıt dökümü yerine gerçek değişikliği gösterir.
        if ($successful && $sanitizedOld !== null && $sanitizedNew !== null) {
            $difference = system_log_changed_pair($sanitizedOld, $sanitizedNew);
            $sanitizedOld = $difference['changed'] ? $difference['old'] : null;
            $sanitizedNew = $difference['changed'] ? $difference['new'] : null;
        }

        $oldJson = $sanitizedOld !== null
            ? json_encode($sanitizedOld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        $newJson = $sanitizedNew !== null
            ? json_encode($sanitizedNew, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        if ($oldJson === false) {
            $oldJson = null;
        }
        if ($newJson === false) {
            $newJson = null;
        }

        $ipAddress = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($ipAddress === '' || filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
            $ipAddress = null;
        }

        $userAgent = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $userAgent = $userAgent !== '' ? mb_substr($userAgent, 0, 200, 'UTF-8') : null;

        db_query(
            'INSERT INTO public.sistem_loglari (
                kullanici_id, islem_turu, kayit_turu, kayit_id, kayit_no,
                aciklama, eski_veri, yeni_veri, ip_adresi, user_agent,
                basarili, hata_mesaji
             ) VALUES (
                $1, $2, $3, $4, $5,
                $6, $7::jsonb, $8::jsonb, $9::inet, $10,
                $11::boolean, $12
             )',
            [
                system_log_user_id_or_null($userId),
                $actionType,
                $recordType,
                system_log_uuid_or_null($recordId),
                $recordNo,
                $description,
                $oldJson,
                $newJson,
                $ipAddress,
                $userAgent,
                $successful ? 'true' : 'false',
                $errorMessage,
            ]
        );

        return true;
    } catch (Throwable $exception) {
        $line = sprintf(
            "[%s] [SİSTEM LOGU YAZILAMADI] %s\n",
            date('Y-m-d H:i:s'),
            $exception->getMessage()
        );
        @file_put_contents(dirname(__DIR__) . '/storage/logs/error.log', $line, FILE_APPEND | LOCK_EX);
        return false;
    }
}

function system_log_action_label(string $action): string
{
    return [
        'giris_basarili' => 'Başarılı giriş',
        'giris_basarisiz' => 'Başarısız giriş',
        'cikis_yapildi' => 'Çıkış yapıldı',
        'transfer_olusturuldu' => 'Transfer oluşturuldu',
        'transfer_onaylandi' => 'Transfer onaylandı',
        'transfer_reddedildi' => 'Transfer reddedildi',
        'transfer_yola_cikti' => 'Transfer yola çıktı',
        'transfer_teslim_alindi' => 'Transfer teslim alındı',
        'ariza_olusturuldu' => 'Arıza talebi oluşturuldu',
        'ariza_onaylandi' => 'Arıza talebi onaylandı',
        'ariza_reddedildi' => 'Arıza talebi reddedildi',
        'ariza_kargoya_verildi' => 'Arıza kargoya verildi',
        'ariza_teslim_alindi' => 'Arıza teslim alındı',
        'kullanici_il_atamasi_guncellendi' => 'İl ataması güncellendi',
        'kullanici_olusturuldu' => 'Kullanıcı oluşturuldu',
        'kullanici_olusturma_basarisiz' => 'Kullanıcı oluşturma başarısız',
        'kullanici_yetki_guncellendi' => 'Kullanıcı yetkisi güncellendi',
        'kullanici_yetki_guncelleme_basarisiz' => 'Kullanıcı yetkisi güncellenemedi',
        'profil_guncellendi' => 'Profil güncellendi',
        'sifre_degistirildi' => 'Şifre değiştirildi',
        'bildirim_ayarlari_guncellendi' => 'Bildirim ayarları güncellendi',
        'sistem_ayarlari_guncellendi' => 'Sistem ayarları güncellendi',
        'smtp_ayarlari_guncellendi' => 'SMTP ayarları güncellendi',
        'transfer_guncellendi' => 'Transfer düzenlendi',
        'transfer_guncelleme_basarisiz' => 'Transfer düzenleme başarısız',
        'ariza_guncellendi' => 'Arıza talebi düzenlendi',
        'ariza_guncelleme_basarisiz' => 'Arıza düzenleme başarısız',
        'ariza_istanbul_teslim_aldi' => 'İstanbul teslim aldı',
        'cihaz_tamir_guncellendi' => 'Cihaz tamir kaydı güncellendi',
        'cihaz_tamir_guncelleme_basarisiz' => 'Cihaz tamir kaydı başarısız',
        'ariza_geri_kargolandi' => 'Arıza ile geri kargolandı',
        'ariza_sureci_tamamlandi' => 'Arıza süreci tamamlandı',
        'ariza_tamir_sureci_baslatildi' => 'Tamir süreci başlatıldı',
    ][$action] ?? ucwords(str_replace('_', ' ', $action));
}

function system_log_record_label(?string $recordType): string
{
    return [
        'transfer' => 'Transfer',
        'ariza' => 'Arıza',
        'kullanici' => 'Kullanıcı',
        'ayar' => 'Ayar',
        'oturum' => 'Oturum',
        'kargo' => 'Kargo',
        'tamir' => 'Tamir',
    ][$recordType ?? ''] ?? ($recordType !== null && $recordType !== '' ? ucfirst($recordType) : 'Sistem');
}
