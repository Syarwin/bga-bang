<?php
declare(strict_types=1);

namespace BgaTools\Harness;

/**
 * Every row of the current schema, to compare two moments of a table: the
 * bot takes one before a page load and one after, which must match (a page
 * load writes nothing). Auto-increment counters are left out.
 */
final class DbState
{
    /** Longest value a diff line prints before cutting it. */
    private const MAX_SHOWN = 120;

    /** Most JSON leaf differences a diff line lists for one column. */
    private const MAX_PATHS = 8;

    /**
     * @param list<string>                $skipTables tables left out entirely
     * @param array<string, list<string>> $skipRows   table => primary key values left out
     * @return array<string, array<string, array<string, ?string>>> table => primary key => row
     */
    public static function capture(array $skipTables = [], array $skipRows = []): array
    {
        ['tables' => $tables, 'keys' => $keys] = self::schema();

        $state = [];
        foreach ($tables as $table) {
            if (in_array($table, $skipTables, true)) {
                continue;
            }
            $primary = $keys[$table] ?? throw new \LogicException("{$table} has no primary key to compare its rows by");
            $rows    = [];
            foreach (Db::rows("SELECT * FROM `{$table}`") as $row) {
                $pk = implode('/', array_map(fn(string $c) => (string) $row[$c], $primary));
                if (!in_array($pk, $skipRows[$table] ?? [], true)) {
                    $rows[$pk] = $row;
                }
            }
            ksort($rows);
            $state[$table] = $rows;
        }

        return $state;
    }

    /**
     * A checksum per table, taken by MySQL itself: a page load that writes is
     * seen from two of these without copying every row into PHP. Which
     * rows changed is not known; take {@see capture()} for that.
     *
     * @param list<string> $skipTables tables left out
     * @return array<string, ?int> table => checksum
     */
    public static function checksums(array $skipTables = []): array
    {
        $tables = array_values(array_diff(self::schema()['tables'], $skipTables));
        if ($tables === []) {
            return [];
        }
        $sums = [];
        foreach (Db::rows('CHECKSUM TABLE ' . implode(', ', array_map(fn(string $t) => "`{$t}`", $tables))) as $row) {
            $sums[substr((string) strrchr('.' . $row['Table'], '.'), 1)] = $row['Checksum'] === null ? null : (int) $row['Checksum'];
        }

        return $sums;
    }

    /** Forget the tables and keys read so far: call it when the schema's tables are dropped or created again. */
    public static function forgetSchema(): void
    {
        self::$schema = null;
    }

    /** @var ?array{db: string, tables: list<string>, keys: array<string, list<string>>} */
    private static ?array $schema = null;

    /**
     * The tables and their primary keys, read once per schema: they do not
     * change during a game, and asking information_schema twice per capture
     * was a good part of its cost.
     *
     * @return array{db: string, tables: list<string>, keys: array<string, list<string>>}
     */
    private static function schema(): array
    {
        $db = (string) Db::value('SELECT DATABASE()');
        if (self::$schema !== null && self::$schema['db'] === $db) {
            return self::$schema;
        }
        $keys = [];
        foreach (Db::rows("SELECT `TABLE_NAME` AS `t`, `COLUMN_NAME` AS `c` FROM information_schema.`KEY_COLUMN_USAGE`
            WHERE `TABLE_SCHEMA` = DATABASE() AND `CONSTRAINT_NAME` = 'PRIMARY' ORDER BY `ORDINAL_POSITION`") as $key) {
            $keys[$key['t']][] = $key['c'];
        }
        $tables = Db::column('SELECT `TABLE_NAME` FROM information_schema.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE() ORDER BY `TABLE_NAME`');

        return self::$schema = ['db' => $db, 'tables' => $tables, 'keys' => $keys];
    }

    /**
     * What changed from `$before` to `$after`, one line per added, removed or
     * changed row; a JSON column lists the paths that differ inside it.
     *
     * @return list<string> empty when the two match
     */
    public static function diff(array $before, array $after): array
    {
        $lines = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $table) {
            $old = $before[$table] ?? [];
            $new = $after[$table] ?? [];
            foreach ($old as $pk => $row) {
                if (!array_key_exists($pk, $new)) {
                    $lines[] = "{$table} [{$pk}] removed: " . self::shown(json_encode($row));
                }
            }
            foreach ($new as $pk => $row) {
                if (!array_key_exists($pk, $old)) {
                    $lines[] = "{$table} [{$pk}] added: " . self::shown(json_encode($row));
                    continue;
                }
                foreach ($row as $column => $value) {
                    if ($value !== $old[$pk][$column]) {
                        $lines[] = "{$table} [{$pk}] {$column}: " . self::valueDiff($old[$pk][$column], $value);
                    }
                }
            }
        }

        return $lines;
    }

    private static function valueDiff(?string $old, ?string $new): string
    {
        $a = $old === null ? null : json_decode($old, true);
        $b = $new === null ? null : json_decode($new, true);
        if (!is_array($a) || !is_array($b)) {
            return self::shown($old) . ' → ' . self::shown($new);
        }

        $paths = [];
        self::jsonPaths($a, $b, '', $paths);
        $more = count($paths) - self::MAX_PATHS;

        return implode('; ', array_slice($paths, 0, self::MAX_PATHS)) . ($more > 0 ? "; … {$more} more" : '');
    }

    /** @param list<string> $paths */
    private static function jsonPaths(mixed $a, mixed $b, string $path, array &$paths): void
    {
        if (is_array($a) && is_array($b)) {
            foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $key) {
                self::jsonPaths($a[$key] ?? null, $b[$key] ?? null, $path . '.' . $key, $paths);
            }

            return;
        }
        if ($a !== $b) {
            $paths[] = ltrim($path, '.') . ': ' . self::shown(json_encode($a)) . ' → ' . self::shown(json_encode($b));
        }
    }

    private static function shown(?string $value): string
    {
        return $value === null ? 'NULL' : mb_strimwidth($value, 0, self::MAX_SHOWN, '…');
    }
}
