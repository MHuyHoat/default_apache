<?php

/**
 * Kết nối PostgreSQL dùng chung + các helper truy vấn an toàn (prepared statement).
 * Toàn bộ SQL trong project đi qua lớp này, không nối chuỗi giá trị người dùng.
 */
class Database
{
    private static ?PDO $pdo = null;
    private static bool $bootstrapped = false;

    public static function config(): array
    {
        return [
            'host'     => getenv('DB_HOST') ?: '127.0.0.1',
            'port'     => getenv('DB_PORT') ?: '5432',
            'name'     => getenv('DB_NAME') ?: 'hub',
            'user'     => getenv('DB_USER') ?: 'hub_app',
            'password' => getenv('DB_PASSWORD') ?: 'hub_secure_2026',
            'sslmode'  => getenv('DB_SSLMODE') ?: 'prefer',
        ];
    }

    public static function dsn(): string
    {
        $c = self::config();
        return sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
            $c['host'],
            $c['port'],
            $c['name'],
            $c['sslmode']
        );
    }

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $c = self::config();
        self::$pdo = new PDO(self::dsn(), $c['user'], $c['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        self::$pdo->exec("SET TIME ZONE 'Asia/Ho_Chi_Minh'");

        return self::$pdo;
    }

    /** Chạy schema lần đầu nếu database còn trống. */
    public static function bootstrap(): void
    {
        if (self::$bootstrapped) {
            return;
        }
        self::$bootstrapped = true;

        $exists = self::scalar("SELECT to_regclass('public.resources') IS NOT NULL");
        if ($exists === true || $exists === 't' || $exists === 1 || $exists === '1') {
            return;
        }

        $schema = __DIR__ . '/schema_pg.sql';
        if (is_file($schema)) {
            $sql = file_get_contents($schema);
            if ($sql !== false && $sql !== '') {
                self::pdo()->exec($sql);
            }
        }
    }

    public static function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        foreach (array_values($params) as $i => $value) {
            $stmt->bindValue($i + 1, $value, self::paramType($value));
        }
        $stmt->execute();
        return $stmt;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function scalar(string $sql, array $params = [], mixed $default = null): mixed
    {
        $value = self::query($sql, $params)->fetchColumn();
        return $value === false ? $default : $value;
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql  = sprintf(
            'INSERT INTO %s (%s) VALUES (%s) RETURNING id',
            self::ident($table),
            implode(', ', array_map([self::class, 'ident'], $cols)),
            implode(', ', array_map(static fn($c) => ':' . $c, $cols))
        );
        $stmt = self::pdo()->prepare($sql);
        foreach ($data as $column => $value) {
            $stmt->bindValue(':' . $column, $value, self::paramType($value));
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    public static function update(string $table, int $id, array $data): int
    {
        if (!$data) {
            return 0;
        }
        $sets = implode(', ', array_map(
            static fn($c) => self::ident($c) . ' = :' . $c,
            array_keys($data)
        ));
        $stmt = self::pdo()->prepare(
            sprintf('UPDATE %s SET %s WHERE id = :__id', self::ident($table), $sets)
        );
        foreach ($data as $column => $value) {
            $stmt->bindValue(':' . $column, $value, self::paramType($value));
        }
        $stmt->bindValue(':__id', $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }

    public static function delete(string $table, int $id): int
    {
        return self::query(
            sprintf('DELETE FROM %s WHERE id = ?', self::ident($table)),
            [$id]
        )->rowCount();
    }

    public static function setting(string $key, ?string $default = null): ?string
    {
        $value = self::scalar('SELECT value FROM settings WHERE key = ?', [$key]);
        return $value === null ? $default : (string) $value;
    }

    public static function setSetting(string $key, string $value): void
    {
        self::query(
            'INSERT INTO settings (key, value) VALUES (?, ?)
             ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value',
            [$key, $value]
        );
    }

    /** Chuyển vector PHP sang literal pgvector: '[0.1,0.2,...]' */
    public static function vector(array $values): string
    {
        $parts = array_map(
            static fn($v) => rtrim(rtrim(sprintf('%.7F', (float) $v), '0'), '.'),
            $values
        );
        return '[' . implode(',', $parts) . ']';
    }

    private static function paramType(mixed $value): int
    {
        return match (true) {
            is_int($value)  => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            is_null($value) => PDO::PARAM_NULL,
            default         => PDO::PARAM_STR,
        };
    }

    private static function ident(string $name): string
    {
        return '"' . preg_replace('/[^a-zA-Z0-9_]/', '', $name) . '"';
    }
}
