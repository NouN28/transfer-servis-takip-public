<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';

/** @return resource|PgSql\Connection */
function db_connect()
{
    static $connection = null;

    if ($connection !== null) {
        return $connection;
    }

    if (!function_exists('pg_connect')) {
        throw new RuntimeException(
            'PHP PostgreSQL eklentisi (pgsql) etkin değil. Laragon > PHP > Extensions menüsünden php_pgsql ve php_pdo_pgsql eklentilerini etkinleştirin.'
        );
    }

    global $pgHost, $pgPort, $pgDatabase, $pgUser, $pgPassword;

    $quote = static fn(string $v):string => "'" . str_replace(["\\","'"],["\\\\","\\'"],$v) . "'";
    $parts = [
        'host=' . $quote($pgHost),
        'port=' . $quote($pgPort),
        'dbname=' . $quote($pgDatabase),
        'user=' . $quote($pgUser),
        'connect_timeout=5',
        "options='--client_encoding=UTF8 -c timezone=Europe/Istanbul'",
    ];

    if ($pgPassword !== '') {
        $parts[] = 'password=' . $quote($pgPassword);
    }

    $connection = @pg_connect(implode(' ', $parts));

    if ($connection === false) {
        throw new RuntimeException(
            sprintf(
                'PostgreSQL bağlantısı kurulamadı. config/env.php içindeki host, port, veritabanı, kullanıcı ve şifre ayarlarını kontrol edin. Hedef: %s:%s/%s',
                $pgHost,
                $pgPort,
                $pgDatabase
            )
        );
    }

    pg_set_client_encoding($connection, 'UTF8');

    return $connection;
}

/**
 * @param array<int, mixed> $params
 * @return resource|PgSql\Result
 */
function db_query(string $sql, array $params = [])
{
    $connection = db_connect();
    $result = $params === []
        ? @pg_query($connection, $sql)
        : @pg_query_params($connection, $sql, $params);

    if ($result === false) {
        $message = pg_last_error($connection) ?: 'Bilinmeyen PostgreSQL hatası.';
        throw new RuntimeException('Veritabanı sorgusu başarısız: ' . $message);
    }

    return $result;
}

/** @param array<int, mixed> $params */
function db_all(string $sql, array $params = []): array
{
    $rows = pg_fetch_all(db_query($sql, $params));
    return is_array($rows) ? $rows : [];
}

/** @param array<int, mixed> $params */
function db_one(string $sql, array $params = []): ?array
{
    $row = pg_fetch_assoc(db_query($sql, $params));
    return is_array($row) ? $row : null;
}

/** @param array<int, mixed> $params */
function db_value(string $sql, array $params = []): mixed
{
    $result = db_query($sql, $params);
    return pg_num_rows($result) > 0 ? pg_fetch_result($result, 0, 0) : null;
}
