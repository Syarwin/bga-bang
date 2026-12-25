<?php
declare(strict_types=1);

namespace BgaTools\Harness;

/**
 * One mysqli connection to the test database. Values come back as strings,
 * as they do on BGA.
 */
final class Db
{
    private static ?\mysqli $conn = null;

    public static function connect(string $host, int $port, string $user, string $password): void
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        self::$conn = new \mysqli($host, $user, $password, null, $port);
        self::$conn->set_charset('utf8mb4');
    }

    public static function conn(): \mysqli
    {
        return self::$conn ?? throw new \LogicException('Db::connect() first');
    }

    public static function query(string $sql): \mysqli_result|bool
    {
        try {
            return self::conn()->query($sql);
        } catch (\mysqli_sql_exception $e) {
            throw new \RuntimeException($e->getMessage() . "\nSQL: " . $sql, 0, $e);
        }
    }

    /** Runs a file of `;`-separated statements, such as `dbmodel.sql`. */
    public static function multiQuery(string $sql): void
    {
        if (trim($sql) === '') {
            return;
        }
        $conn = self::conn();
        $conn->multi_query($sql);
        do {
            $result = $conn->store_result();
            if ($result instanceof \mysqli_result) {
                $result->free();
            }
        } while ($conn->more_results() && $conn->next_result());
    }

    /** @return array<int, array<string, ?string>> */
    public static function rows(string $sql): array
    {
        $result = self::query($sql);

        return $result instanceof \mysqli_result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    }

    /** @return string[] the first column of every row */
    public static function column(string $sql): array
    {
        return array_map(fn(array $row) => (string) reset($row), self::rows($sql));
    }

    /** The first column of the first row, or null. */
    public static function value(string $sql): ?string
    {
        $rows = self::rows($sql);

        return $rows === [] ? null : reset($rows[0]);
    }

    public static function escape(string $s): string
    {
        return self::conn()->real_escape_string($s);
    }

    public static function quote(string $s): string
    {
        return "'" . self::escape($s) . "'";
    }

    public static function affectedRows(): int
    {
        return (int) self::conn()->affected_rows;
    }

    public static function lastId(): int
    {
        return (int) self::conn()->insert_id;
    }
}
