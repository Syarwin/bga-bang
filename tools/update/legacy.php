<?php
/**
 * What `7c7f14f` calls and the shared fake framework no longer has. Loaded by the process that runs old code only, after
 * the fake framework and before the game's files.
 */
declare(strict_types=1);

namespace {
    use BgaTools\Harness\Db;

    /** `bang.game.php` requires `module/table/table.game.php` under it: an empty file, the class is the fake's. */
    define('APP_GAMEMODULE_PATH', __DIR__ . '/app/');

    function mysql_escape_string(mixed $value): string
    {
        return Db::escape((string) $value);
    }

    /**
     * The database helpers, static, for the classes that extend this and call them as `self::DbQuery()`. No
     * `__callStatic()`: `Globals` has its own.
     */
    class APP_DbObject
    {
        public static function DbQuery(string $sql): mixed
        {
            return \Bga\GameFramework\Table::DbQuery($sql);
        }

        public static function DbGetLastId(): int
        {
            return \Bga\GameFramework\Table::DbGetLastId();
        }

        public static function DbAffectedRow(): int
        {
            return \Bga\GameFramework\Table::DbAffectedRow();
        }

        public static function escapeStringForDB(string $string): string
        {
            return \Bga\GameFramework\Table::escapeStringForDB($string);
        }

        public static function getUniqueValueFromDB(string $sql): mixed
        {
            return \Bga\GameFramework\Table::getUniqueValueFromDB($sql);
        }

        public static function getObjectFromDB(string $sql): ?array
        {
            return \Bga\GameFramework\Table::getObjectFromDB($sql);
        }

        public static function getObjectListFromDB(string $sql, bool $uniqueValue = false): array
        {
            return \Bga\GameFramework\Table::getObjectListFromDB($sql, $uniqueValue);
        }

        public static function getCollectionFromDB(string $sql, bool $singleValue = false): array
        {
            return \Bga\GameFramework\Table::getCollectionFromDB($sql, $singleValue);
        }
    }

    /** The base of `action_bang`. */
    class APP_GameAction
    {
        public object $game;

        /** @var array<string, string> the request, as the client sends it */
        public array $params = [];

        protected function setAjaxMode(): void {}

        protected function ajaxResponse(): void {}

        protected function isArg(string $name): bool
        {
            return isset($this->params[$name]);
        }

        /** ASSUMPTION: as BGA does, the string that was sent, checked against its type; only a bool is converted. */
        protected function getArg(string $name, int $type, bool $required = false, mixed $default = null): mixed
        {
            $value = $this->params[$name] ?? null;
            if ($value === null || $value === '') {
                if ($required) {
                    throw new \BgaVisibleSystemException("Missing argument {$name}");
                }

                return $default;
            }
            $pattern = match ($type) {
                AT_posint => '/^\d+$/',
                AT_alphanum => '/^\w+$/',
                AT_numberlist => '/^-?\d+([;,]-?\d+)*$/',
                AT_bool => '/^(true|false|0|1)$/',
            };
            if (preg_match($pattern, $value) !== 1) {
                throw new \BgaVisibleSystemException("Bad argument {$name}: {$value}");
            }

            return $type === AT_bool ? in_array($value, ['true', '1'], true) : $value;
        }
    }

    const AT_posint = 1;
    const AT_alphanum = 2;
    const AT_numberlist = 3;
    const AT_bool = 4;
}
