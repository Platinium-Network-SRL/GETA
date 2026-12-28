<?php
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (!self::$pdo) {
            $c = cfg('db');
            self::$pdo = new PDO($c['dsn'], $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            self::$pdo->exec("SET time_zone = '" . date('P') . "', sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
        }
        return self::$pdo;
    }

    public static function q(string $sql, array $args = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($args);
        return $st;
    }

    public static function all(string $sql, array $args = []): array { return self::q($sql, $args)->fetchAll(); }
    public static function one(string $sql, array $args = []): ?array { return self::q($sql, $args)->fetch() ?: null; }
    public static function val(string $sql, array $args = []): mixed { return self::q($sql, $args)->fetchColumn(); }
    public static function col(string $sql, array $args = []): array { return self::q($sql, $args)->fetchAll(PDO::FETCH_COLUMN); }
    public static function pairs(string $sql, array $args = []): array { return self::q($sql, $args)->fetchAll(PDO::FETCH_KEY_PAIR); }

    /** Numele de coloane vin exclusiv din cod, niciodată din cerere. */
    public static function insert(string $table, array $row): int
    {
        $cols = array_keys($row);
        self::q("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($row));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $table, array $row, string $where, array $args): int
    {
        $set = implode(',', array_map(fn($c) => "$c=?", array_keys($row)));
        return self::q("UPDATE $table SET $set WHERE $where", [...array_values($row), ...$args])->rowCount();
    }

    /** Tranzacție cu reluare la deadlock / lock timeout. Apelurile imbricate intră în tranzacția existentă. */
    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn();
        for ($try = 1; ; $try++) {
            $pdo->beginTransaction();
            try {
                $r = $fn();
                $pdo->commit();
                return $r;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $retry = $e instanceof PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205, 1020], true);
                if (!$retry || $try >= 5) throw $e;
                usleep(random_int(20, 120) * 1000 * $try);
            }
        }
    }
}
