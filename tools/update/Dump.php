<?php
declare(strict_types=1);

namespace BgaTools\Update;

use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;

/** A whole database as a file of SQL, `gamelog` included. */
final class Dump
{
    private const ROWS_PER_INSERT = 500;

    public static function save(string $path): void
    {
        $sql = '';
        foreach (Db::column('SHOW TABLES') as $table) {
            $sql .= Db::rows("SHOW CREATE TABLE `{$table}`")[0]['Create Table'] . ";\n";
            foreach (array_chunk(Db::rows("SELECT * FROM `{$table}`"), self::ROWS_PER_INSERT) as $rows) {
                $columns = '`' . implode('`, `', array_keys($rows[0])) . '`';
                $values = array_map(
                    fn(array $row) => '(' . implode(', ', array_map(fn(?string $v) => $v === null ? 'NULL' : Db::quote($v), $row)) . ')',
                    $rows,
                );
                $sql .= "INSERT INTO `{$table}` ({$columns}) VALUES " . implode(', ', $values) . ";\n";
            }
        }
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $sql);
    }

    /** `$schema` is dropped and made again from the file. */
    public static function load(string $path, string $schema): void
    {
        Db::query("DROP DATABASE IF EXISTS `{$schema}`");
        Db::query("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4");
        Db::query("USE `{$schema}`");
        Db::query('SET FOREIGN_KEY_CHECKS = 0');
        Db::multiQuery(file_get_contents($path));
        Db::query('SET FOREIGN_KEY_CHECKS = 1');
        DbState::forgetSchema();
    }
}
