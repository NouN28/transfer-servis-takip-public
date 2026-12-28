<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const SMTP_SENDER_NAMES = [PROJECT_LABEL, 'Transfer ve Servis Bildirimleri'];

function ensure_settings_schema(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    db_query(
        'CREATE TABLE IF NOT EXISTS public.sistem_ayarlari (
            anahtar varchar(50) PRIMARY KEY,
            deger varchar(1000) NOT NULL DEFAULT \'\',
            updated_at timestamptz NOT NULL DEFAULT now()
        )'
    );

    db_query(
        'CREATE TABLE IF NOT EXISTS public.kullanici_bildirim_ayarlari (
            kullanici_id integer PRIMARY KEY REFERENCES public.profiles(id) ON DELETE CASCADE,
            talep_onaylandi boolean NOT NULL DEFAULT true,
            talep_reddedildi boolean NOT NULL DEFAULT true,
            kargo_yola_cikti boolean NOT NULL DEFAULT true,
            teslim_alindi boolean NOT NULL DEFAULT true,
            updated_at timestamptz NOT NULL DEFAULT now()
        )'
    );

    $ready = true;
}

/** @return array<string, string> */
function system_setting_defaults(): array
{
    return [
        'kurum_adi' => PROJECT_NAME,
        'kurum_adresi' => '',
        'kurum_telefon' => '',
        'kurum_eposta' => '',
        'kurum_logo_yolu' => 'assets/img/favicon.svg',
        'ariza_kargo_hedefi' => 'İstanbul IT Merkezi',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_kullanici' => '',
        'smtp_sifre' => '',
        'smtp_sifreleme' => 'tls',
        'smtp_gonderen_eposta' => '',
        'smtp_gonderen_adi' => SMTP_SENDER_NAMES[0],
    ];
}

/** @return array<string, string> */
function system_settings(): array
{
    ensure_settings_schema();
    $settings = system_setting_defaults();
    foreach (db_all('SELECT anahtar, deger FROM public.sistem_ayarlari') as $row) {
        $key = (string) ($row['anahtar'] ?? '');
        if ($key !== '' && array_key_exists($key, $settings)) {
            $settings[$key] = (string) ($row['deger'] ?? '');
        }
    }
    return $settings;
}

function system_setting(string $key, ?string $fallback = null): string
{
    $settings = system_settings();
    if (array_key_exists($key, $settings)) {
        return $settings[$key];
    }
    return $fallback ?? '';
}

/** @param array<string, string> $values */
function save_system_settings(array $values): void
{
    ensure_settings_schema();
    $allowed = system_setting_defaults();
    foreach ($values as $key => $value) {
        if (!array_key_exists($key, $allowed)) {
            continue;
        }
        db_query(
            'INSERT INTO public.sistem_ayarlari (anahtar, deger, updated_at)
             VALUES ($1, $2, now())
             ON CONFLICT (anahtar) DO UPDATE SET deger = EXCLUDED.deger, updated_at = now()',
            [$key, $value]
        );
    }
}

/** @return array<string, bool> */
function user_notification_settings(string $userId): array
{
    ensure_settings_schema();
    $row = db_one(
        'SELECT talep_onaylandi, talep_reddedildi, kargo_yola_cikti, teslim_alindi
         FROM public.kullanici_bildirim_ayarlari
         WHERE kullanici_id = $1',
        [$userId]
    );

    return [
        'talep_onaylandi' => $row === null ? true : ($row['talep_onaylandi'] === 't'),
        'talep_reddedildi' => $row === null ? true : ($row['talep_reddedildi'] === 't'),
        'kargo_yola_cikti' => $row === null ? true : ($row['kargo_yola_cikti'] === 't'),
        'teslim_alindi' => $row === null ? true : ($row['teslim_alindi'] === 't'),
    ];
}

/** @param array<string, bool> $values */
function save_user_notification_settings(string $userId, array $values): void
{
    ensure_settings_schema();
    db_query(
        'INSERT INTO public.kullanici_bildirim_ayarlari
            (kullanici_id, talep_onaylandi, talep_reddedildi, kargo_yola_cikti, teslim_alindi, updated_at)
         VALUES ($1, $2::boolean, $3::boolean, $4::boolean, $5::boolean, now())
         ON CONFLICT (kullanici_id) DO UPDATE SET
            talep_onaylandi = EXCLUDED.talep_onaylandi,
            talep_reddedildi = EXCLUDED.talep_reddedildi,
            kargo_yola_cikti = EXCLUDED.kargo_yola_cikti,
            teslim_alindi = EXCLUDED.teslim_alindi,
            updated_at = now()',
        [
            $userId,
            $values['talep_onaylandi'] ? 'true' : 'false',
            $values['talep_reddedildi'] ? 'true' : 'false',
            $values['kargo_yola_cikti'] ? 'true' : 'false',
            $values['teslim_alindi'] ? 'true' : 'false',
        ]
    );
}
