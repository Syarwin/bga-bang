<?php
/**
 * A fake of the BGA framework classes the game uses, with the class and
 * method names of `_ide_helper.php`. Loaded by the harness bootstrap only,
 * never by PHPStan (which reads `_ide_helper.php`) and never deployed.
 *
 * States are `GameState` classes in `States/`, or BGA's legacy arrays in
 * `states.inc.php`, whose `args`, `action` and `act*` are methods of Game.
 *
 * Only what the game calls exists: a missing method fails with "undefined
 * method", which is the signal to add it here. Behaviour follows BGA where it
 * is known; each guess is marked `ASSUMPTION`.
 */
declare(strict_types=1);

/* BGA's legacy exceptions first: the framework's own extend them. */
namespace {
    const FEX_NOERROR = 0;
    const FEX_NOCODE = 100;
    const FEX_bad_input_argument = 300;
    const FEX_game_action_no_allowed = 900;
    const FEX_this_is_not_your_turn = 901;

    class feException extends Exception
    {
        public function __construct(
            $message = '',
            $expected = false,
            $visibility = true,
            $code = FEX_NOCODE,
            $publicMsg = '',
            public ?array $args = null,
        ) {
            parent::__construct((string) $message, (int) $code);
        }
    }

    class BgaSystemException extends feException
    {
        public function __construct($message = '', $code = FEX_NOCODE, ?array $args = null)
        {
            parent::__construct($message, false, true, $code, '', $args);
        }
    }

    class BgaVisibleSystemException extends BgaSystemException {}

    class BgaUserException extends BgaVisibleSystemException {}
}

namespace Bga\GameFramework\Actions {
    #[\Attribute]
    class CheckAction
    {
        public function __construct(public bool $enabled = true) {}
    }

    #[\Attribute]
    class Debug
    {
        public function __construct(public bool $reload = false) {}
    }
}

namespace Bga\GameFramework\Actions\Types {
    #[\Attribute]
    class IntParam
    {
        public function __construct(?string $name = null, public ?int $min = null, public ?int $max = null) {}
    }

    #[\Attribute]
    class BoolParam
    {
        public function __construct(?string $name = null) {}
    }

    #[\Attribute]
    class IntArrayParam
    {
        public function __construct(?string $name = null, public ?int $min = null, public ?int $max = null) {}
    }

    #[\Attribute]
    class StringParam
    {
        public function __construct(
            ?string $name = null,
            public ?bool $alphanum = false,
            public ?bool $alphanum_dash = false,
            public ?bool $base64 = false,
            public ?array $enum = null,
        ) {}
    }

    #[\Attribute]
    class JsonParam
    {
        public function __construct(?string $name = null, public ?bool $associative = true, public ?bool $alphanum = true, public ?string $class = null) {}
    }
}

namespace Bga\GameFramework\GameResult {
    /** What a state returns to end the game; {@see \Bga\GameFramework\GamestateMachine::applyResult()}. */
    class GameResult
    {
        private function __construct(public readonly string $kind, public readonly ?int $score = null, public readonly ?bool $win = null) {}

        public static function individualRanking(?array $players = null, bool $reverseScore = false, bool $reverseScoreAux = false): self
        {
            return new self('individual');
        }

        public static function solo(mixed $player = null, int $score = 0, bool $win = true): self
        {
            return new self('solo', $score, $win);
        }

        public static function coop(?array $players = null, int $score = 0, bool $win = true): self
        {
            return new self('coop', $score, $win);
        }
    }
}

namespace Bga\GameFramework\States {
    use Bga\GameFramework\StateType;
    use Bga\GameFramework\Table;

    #[\Attribute]
    class PossibleAction {}

    abstract class GameState
    {
        public \Bga\GameFramework\Bga $bga;
        public ?\Bga\GameFramework\GamestateMachine $gamestate = null;
        // The services BGA hands every state and Table directly, as well as through `bga`
        public $globals, $notify, $tableOptions, $userPreferences, $tableStats, $playerStats, $playerScore, $playerScoreAux;
        /** A state's own `$game` is usually declared by the subclass (`protected Game $game`): this one is only for the base class */
        private $game;

        public function __construct(
            Table $game,
            public int $id,
            public StateType $type,
            public ?string $name = null,
            public string $description = '',
            public string $descriptionMyTurn = '',
            public array $transitions = [],
            public bool $updateGameProgression = false,
            public int|string|null $initialPrivate = null,
        ) {
            $this->bga       = $game->bga;
            $this->gamestate = $game->gamestate;
            $this->game      = $game;
            foreach (['globals', 'notify', 'tableOptions', 'userPreferences', 'tableStats', 'playerStats', 'playerScore', 'playerScoreAux'] as $service) {
                $this->$service = $game->bga->$service;
            }
        }

        /** Rolled with `bga_rand()`, so a test's seed or `queueRand()` decides it. */
        public function getRandomZombieChoice(array $choices): mixed
        {
            $choices = array_values($choices);

            return $choices[bga_rand(0, count($choices) - 1)];
        }

        /** @param array<int|string, int|float> $choices choice => points; a tie is rolled */
        public function getBestZombieChoice(array $choices, bool $reversed = false): mixed
        {
            return $this->getRandomZombieChoice(array_keys($choices, $reversed ? min($choices) : max($choices)));
        }
    }
}

namespace BgaTools\Harness {
    use Bga\GameFramework\StateType;
    use Bga\GameFramework\States\GameState;
    use Bga\GameFramework\Table;

    /** An array of `states.inc.php` behind the interface of a state class. */
    final class LegacyState extends GameState
    {
        /** @var list<string> */
        public readonly array $possibleActions;

        private readonly ?string $argsMethod;
        private readonly ?string $actionMethod;

        public function __construct(private readonly Table $table, int $id, array $state)
        {
            parent::__construct(
                $table,
                $id,
                StateType::from($state['type']),
                $state['name'],
                $state['description'] ?? '',
                $state['descriptionmyturn'] ?? '',
                $state['transitions'] ?? [],
                (bool) ($state['updateGameProgression'] ?? false),
            );
            $this->possibleActions = $state['possibleactions'] ?? [];
            $this->argsMethod      = $state['args'] ?? null;
            $this->actionMethod    = $state['action'] ?? null;
        }

        public function getArgs(): array
        {
            return $this->argsMethod === null ? [] : $this->call($this->argsMethod);
        }

        /** Returns nothing: only a state class names the next state by what it returns. */
        public function onEnteringState(): void
        {
            if ($this->actionMethod !== null) {
                $this->call($this->actionMethod);
            }
        }

        public function zombie(int $playerId): void
        {
            $state = ['id' => $this->id, 'name' => $this->name, 'type' => $this->type->value, 'args' => $this->getArgs()];
            $this->call('zombieTurn', $state, $playerId);
        }

        /** By reflection: BGA calls a protected method of the game too. */
        private function call(string $method, mixed ...$args): mixed
        {
            return (new \ReflectionMethod($this->table, $method))->invoke($this->table, ...$args);
        }
    }
}

namespace Bga\GameFramework\Db {
    use BgaTools\Harness\Db;

    /**
     * `bga->globals`: JSON values in the `bga_globals` table, so they roll
     * back with the action's transaction.
     */
    class Globals
    {
        public function get(string $name, mixed $defaultValue = null, ?string $class = null): mixed
        {
            $raw = Db::value('SELECT `value` FROM `bga_globals` WHERE `name` = ' . Db::quote($name));

            return $raw === null ? $defaultValue : json_decode($raw, true);
        }

        public function set(string $name, mixed $value): void
        {
            Db::query('REPLACE INTO `bga_globals` (`name`, `value`) VALUES (' . Db::quote($name) . ', ' . Db::quote(json_encode($value)) . ')');
        }

        public function getAll(string ...$names): array
        {
            $all = [];
            foreach (Db::rows('SELECT `name`, `value` FROM `bga_globals`') as $row) {
                if ($names === [] || in_array($row['name'], $names, true)) {
                    $all[$row['name']] = json_decode($row['value'], true);
                }
            }

            return $all;
        }

        public function has(string $name): bool
        {
            return Db::value('SELECT 1 FROM `bga_globals` WHERE `name` = ' . Db::quote($name)) !== null;
        }

        public function delete(string ...$names): void
        {
            foreach ($names as $name) {
                Db::query('DELETE FROM `bga_globals` WHERE `name` = ' . Db::quote($name));
            }
        }

        public function inc(string $name, int $step): int
        {
            $value = (int) $this->get($name, 0) + $step;
            $this->set($name, $value);

            return $value;
        }
    }
}

namespace Bga\GameFramework\Db {
    use Bga\GameFramework\SystemException;
    use BgaTools\Harness\Db as TestDb;

    /**
     * `bga->db`: bound values, on the game's own tables only. Strict where
     * `_ide_helper.php` says BGA is: the statement type, the framework's tables,
     * `FOR UPDATE`, the row and column counts.
     */
    class Db
    {
        private const FRAMEWORK_TABLES = '/^(gamelog|global|player|playermultiactive|replaysavepoint|stats|bga_.*|zz_savepoint_.*|zz_replay.*)$/i';

        /** A quoted string, in either kind of quotes. */
        private const STRING = "'(?:[^'\\\\]|\\\\.)*'|\"(?:[^\"\\\\]|\\\\.)*\"";

        public function execute(string $sql, array $params = []): void
        {
            $this->run($sql, $params, 'INSERT|UPDATE|DELETE|REPLACE');
        }

        public function getValue(string $sql, array $params = []): ?string
        {
            $rows = $this->select($sql, $params, 1);
            self::atMostOne($rows, $sql);

            return $rows === [] ? null : reset($rows[0]);
        }

        public function getObjectList(string $sql, array $params = []): array
        {
            return $this->select($sql, $params);
        }

        public function getSingleValueList(string $sql, array $params = []): array
        {
            return array_map(fn(array $row) => reset($row), $this->select($sql, $params, 1));
        }

        public function getObject(string $sql, array $params = []): ?array
        {
            $rows = $this->select($sql, $params);
            self::atMostOne($rows, $sql);

            return $rows[0] ?? null;
        }

        public function getCollection(string $sql, array $params = []): array
        {
            $rows = $this->select($sql, $params);

            return array_combine(array_map(fn(array $row) => (string) reset($row), $rows), $rows);
        }

        public function getSingleValueCollection(string $sql, array $params = []): array
        {
            $rows = array_map(array_values(...), $this->select($sql, $params, 2));

            return array_column($rows, 1, 0);
        }

        public function getLastInsertId(): int
        {
            return TestDb::lastId();
        }

        public function getNumAffectedRows(): int
        {
            return TestDb::affectedRows();
        }

        private function select(string $sql, array $params, ?int $columns = null): array
        {
            $result = $this->run($sql, $params, 'SELECT');
            if ($columns !== null && $result->field_count !== $columns) {
                throw new SystemException("bga->db: {$columns} column(s) expected, got {$result->field_count}: {$sql}");
            }

            return $result->fetch_all(MYSQLI_ASSOC);
        }

        private function run(string $sql, array $params, string $types): \mysqli_result|bool
        {
            if (preg_match("/^\s*(?:{$types})\b/i", $sql) !== 1) {
                throw new SystemException("bga->db: only {$types} here: {$sql}");
            }
            $bare = preg_replace('/' . self::STRING . '/s', "''", $sql);
            if (preg_match('/\bFOR\s+UPDATE\b/i', $bare) === 1) {
                throw new SystemException("bga->db: FOR UPDATE is refused: {$sql}");
            }
            foreach (self::tables($bare) as $table) {
                if (preg_match(self::FRAMEWORK_TABLES, $table) === 1) {
                    throw new SystemException("bga->db: `{$table}` is the framework's table: {$sql}");
                }
            }

            return TestDb::query(self::bind($sql, $params));
        }

        /** @return list<string> the tables after FROM, JOIN, INTO, UPDATE and REPLACE, comma lists included */
        private static function tables(string $sql): array
        {
            $name = '`?\w+`?(?:\s+(?:AS\s+)?`?\w+`?)?';
            preg_match_all("/(?<!KEY )\b(?:FROM|JOIN|INTO|UPDATE|REPLACE)\s+({$name}(?:\s*,\s*{$name})*)/i", $sql, $m);
            $tables = [];
            foreach ($m[1] as $list) {
                foreach (explode(',', $list) as $table) {
                    $tables[] = trim(preg_split('/\s+/', trim($table))[0], '`');
                }
            }

            return $tables;
        }

        /** The values written into the SQL: every `?` in order, or every `:name`; one too few or too many throws. */
        private static function bind(string $sql, array $params): string
        {
            $named = $params !== [] && !array_is_list($params);
            $used  = [];
            $next  = 0;
            $bound = preg_replace_callback('/' . self::STRING . '|`[^`]*`|\?|:[a-z_]\w*/is', function (array $m) use ($params, $named, &$used, &$next, $sql): string {
                $token = $m[0];
                if ($token !== '?' && $token[0] !== ':') {
                    return $token;
                }
                if (($token === '?') === $named) {
                    throw new SystemException("bga->db: ? and named placeholders do not mix with these values: {$sql}");
                }
                $key = $token === '?' ? $next++ : (array_key_exists($token, $params) ? $token : substr($token, 1));
                if (!array_key_exists($key, $params)) {
                    throw new SystemException("bga->db: no value for placeholder {$token} ({$key}): {$sql}");
                }
                $used[$key] = true;

                return self::literal($params[$key]);
            }, $sql);
            if (count($used) !== count($params)) {
                throw new SystemException('bga->db: ' . count($params) . ' value(s) for ' . count($used) . " placeholder(s): {$sql}");
            }

            return $bound;
        }

        private static function literal(mixed $value): string
        {
            return match (true) {
                $value === null                    => 'NULL',
                is_bool($value)                    => $value ? '1' : '0',
                is_int($value), is_float($value)   => (string) $value,
                is_string($value)                  => TestDb::quote($value),
                default                            => throw new SystemException('bga->db: cannot bind a ' . get_debug_type($value)),
            };
        }

        private static function atMostOne(array $rows, string $sql): void
        {
            if (count($rows) > 1) {
                throw new SystemException("bga->db: more than one row: {$sql}");
            }
        }
    }
}

namespace Bga\GameFramework\Components\Counters {
    use Bga\GameFramework\NotificationMessage;
    use BgaTools\Harness\Db;
    use BgaTools\Harness\Harness;

    /** `playerScore` and `playerScoreAux`: a column of `player`, whose name BGA's client knows the counter by. */
    class PlayerCounter
    {
        public function __construct(private string $column) {}

        public function get(int $playerIdOrNo): int
        {
            return (int) Db::value("SELECT `{$this->column}` FROM `player` WHERE `player_id` = {$playerIdOrNo}");
        }

        /** @return array<int, int> */
        public function getAll(): array
        {
            return array_map('intval', array_column(Db::rows("SELECT `player_id`, `{$this->column}` FROM `player`"), $this->column, 'player_id'));
        }

        public function set(int $playerIdOrNo, int $value, ?NotificationMessage $message = new NotificationMessage()): int
        {
            $old = $this->get($playerIdOrNo);
            Db::query("UPDATE `player` SET `{$this->column}` = {$value} WHERE `player_id` = {$playerIdOrNo}");
            if ($message !== null) {
                Harness::current()->recordNotification(null, 'setPlayerCounter', $message, [
                    'name'        => $this->column,
                    'value'       => $value,
                    'oldValue'    => $old,
                    'inc'         => $value - $old,
                    'absInc'      => abs($value - $old),
                    'playerId'    => $playerIdOrNo,
                    'player_name' => (string) Db::value("SELECT `player_name` FROM `player` WHERE `player_id` = {$playerIdOrNo}"),
                ]);
            }

            return $value;
        }

        public function inc(int $playerIdOrNo, int $inc, ?NotificationMessage $message = new NotificationMessage()): int
        {
            // A zero step sends nothing, as on BGA
            return $this->set($playerIdOrNo, $this->get($playerIdOrNo) + $inc, $inc === 0 ? null : $message);
        }
    }
}

namespace Bga\GameFramework {
    use Bga\GameFramework\Components\Counters\PlayerCounter;
    use Bga\GameFramework\Db\Globals;
    use Bga\GameFramework\States\GameState;
    use Bga\GameFramework\States\PossibleAction;
    use BgaTools\Harness\Db;
    use BgaTools\Harness\Harness;
    use BgaTools\Harness\LegacyState;

    enum StateType: string
    {
        case ACTIVE_PLAYER          = 'activeplayer';
        case MULTIPLE_ACTIVE_PLAYER = 'multipleactiveplayer';
        case PRIVATE                = 'private';
        case GAME                   = 'game';
        case MANAGER                = 'manager';
    }

    class NotificationMessage
    {
        public function __construct(public string $message = '', public array $args = []) {}
    }

    /** BGA's exceptions keep only the class; the message is kept here to read failures. */
    class UserException extends \BgaUserException
    {
        public function __construct(string|NotificationMessage $message)
        {
            parent::__construct(is_string($message) ? $message : $message->message);
        }
    }

    class SystemException extends \BgaSystemException
    {
        public function __construct(string|NotificationMessage $message)
        {
            parent::__construct(is_string($message) ? $message : $message->message);
        }
    }

    class VisibleSystemException extends \BgaVisibleSystemException
    {
        public function __construct(string|NotificationMessage $message)
        {
            parent::__construct(is_string($message) ? $message : $message->message);
        }
    }

    /** Records instead of sending; {@see Harness} flushes them when the action commits. */
    class Notify
    {
        /** @var list<callable> */
        private array $decorators = [];

        /** `function(string $message, array $args): array`, applied to the args of every notification sent after. */
        public function addDecorator(callable $fn): void
        {
            $this->decorators[] = $fn;
        }

        private function decorate(string|NotificationMessage $message, array $args): array
        {
            $text = $message instanceof NotificationMessage ? $message->message : $message;
            if ($message instanceof NotificationMessage) {
                $args = $message->args + $args;
            }
            foreach ($this->decorators as $fn) {
                $args = $fn($text, $args);
            }

            return [$text, $args];
        }

        public function all(string $notifName, string|NotificationMessage $message = '', array $args = []): void
        {
            [$text, $args] = $this->decorate($message, $args);
            Harness::current()->recordNotification(null, $notifName, $text, $args);
        }

        public function player(int $playerIdOrNo, string $notifName, string|NotificationMessage $message = '', array $args = []): void
        {
            [$text, $args] = $this->decorate($message, $args);
            Harness::current()->recordNotification($playerIdOrNo, $notifName, $text, $args);
        }
    }

    /** Option values live in the `global` table under their option id, as on BGA. */
    class TableOptions
    {
        public function get(int $optionId): ?int
        {
            $value = Db::value("SELECT `global_value` FROM `global` WHERE `global_id` = {$optionId}");

            return $value === null ? null : (int) $value;
        }
    }

    class UserPreferences
    {
        public function get(int $playerId, int $prefId): ?int
        {
            return Harness::current()->userPreference($playerId, $prefId);
        }
    }

    /** Stats rows keyed by the ids in `stats.jsonc`; an unknown name throws, as on BGA. */
    class TableStats
    {
        public function init(string|array $nameOrNames, int|float|bool $value): void
        {
            foreach ((array) $nameOrNames as $name) {
                $type = Harness::current()->statId('table', $name);
                Db::query("INSERT INTO `stats` (`stats_type`, `stats_player_id`, `stats_value`) VALUES ({$type}, NULL, " . (float) $value . ')');
            }
        }

        public function set(string $name, int|float|bool $value): void
        {
            $type = Harness::current()->statId('table', $name);
            Db::query("UPDATE `stats` SET `stats_value` = " . (float) $value . " WHERE `stats_type` = {$type} AND `stats_player_id` IS NULL");
        }

        public function inc(string $name, int|float $delta): void
        {
            $type = Harness::current()->statId('table', $name);
            Db::query("UPDATE `stats` SET `stats_value` = `stats_value` + {$delta} WHERE `stats_type` = {$type} AND `stats_player_id` IS NULL");
        }

        public function get(string $name): int|float|bool
        {
            $type = Harness::current()->statId('table', $name);

            return (float) Db::value("SELECT `stats_value` FROM `stats` WHERE `stats_type` = {$type} AND `stats_player_id` IS NULL");
        }
    }

    class PlayerStats
    {
        public function init(string|array $nameOrNames, int|float|bool $value, bool $updateTableStat = false): void
        {
            foreach ((array) $nameOrNames as $name) {
                $type = Harness::current()->statId('player', $name);
                foreach (Db::column('SELECT `player_id` FROM `player`') as $playerId) {
                    Db::query("INSERT INTO `stats` (`stats_type`, `stats_player_id`, `stats_value`) VALUES ({$type}, {$playerId}, " . (float) $value . ')');
                }
            }
        }

        public function set(string $name, int|float|bool $value, int $player_id): void
        {
            $type = Harness::current()->statId('player', $name);
            Db::query("UPDATE `stats` SET `stats_value` = " . (float) $value . " WHERE `stats_type` = {$type} AND `stats_player_id` = {$player_id}");
        }

        public function inc(string $name, int|float $delta, int $player_id, bool $updateTableStat = false): void
        {
            $type = Harness::current()->statId('player', $name);
            Db::query("UPDATE `stats` SET `stats_value` = `stats_value` + {$delta} WHERE `stats_type` = {$type} AND `stats_player_id` = {$player_id}");
        }

        public function get(string $name, int $player_id): int|float|bool
        {
            $type = Harness::current()->statId('player', $name);

            return (float) Db::value("SELECT `stats_value` FROM `stats` WHERE `stats_type` = {$type} AND `stats_player_id` = {$player_id}");
        }
    }

    class Debug
    {
        /**
         * Every active player's state plays its `zombie()` until `$fn` says stop,
         * the game ends or no player is to act. ASSUMPTION: one iteration is one
         * player's move; `_ide_helper.php` only says "completed iterations".
         */
        public function playUntil(callable $fn): void
        {
            $machine = Harness::current()->game()->gamestate;
            for ($count = 0; $machine->getCurrentMainStateId() !== 99 && !$fn($count); $count++) {
                $players = $machine->getActivePlayerList();
                $state   = $machine->getCurrentMainState();
                if ($players === [] || $state === null || $state->type === StateType::GAME) {
                    return;
                }
                $machine->runStateClassZombie($state, (int) $players[0]);
            }
        }
    }

    class Bga
    {
        public \Bga\GameFramework\Db\Db $db;
        public Debug $debug;
        public Globals $globals;
        public Notify $notify;
        public TableOptions $tableOptions;
        public UserPreferences $userPreferences;
        public TableStats $tableStats;
        public PlayerStats $playerStats;
        public PlayerCounter $playerScore;
        public PlayerCounter $playerScoreAux;

        public function __construct()
        {
            $this->db              = new \Bga\GameFramework\Db\Db();
            $this->debug           = new Debug();
            $this->globals         = new Globals();
            $this->notify          = new Notify();
            $this->tableOptions    = new TableOptions();
            $this->userPreferences = new UserPreferences();
            $this->tableStats      = new TableStats();
            $this->playerStats     = new PlayerStats();
            $this->playerScore     = new PlayerCounter('player_score');
            $this->playerScoreAux  = new PlayerCounter('player_score_aux');
        }
    }

    /**
     * The state machine. The current state id is `global` row 1 and the
     * active player row 2, as on BGA, so both roll back with the action.
     *
     * `jumpToState()` enters the new state at once, nested in the caller:
     * verified on Studio 2026-11-15 (the new state's `onEnteringState()` ran
     * before the code after the `jumpToState()` call).
     */
    class GamestateMachine
    {
        /** @var array<int, GameState> */
        private array $states = [];

        private int $transitions = 0;

        /** @var array<string, array<int, array>> game directory => its `$machinestates`, read once per process */
        private static array $machinestates = [];

        public function __construct(private Table $table) {}

        /** The arrays of `states.inc.php`, if the game has the file, then the classes of States/. */
        public function loadStates(): void
        {
            $gameDir = Harness::current()->gameDir;
            self::$machinestates[$gameDir] ??= (static function (string $file): array {
                $machinestates = [];
                if (is_file($file)) {
                    require $file;
                }

                return $machinestates;
            })("{$gameDir}/states.inc.php");
            foreach (self::$machinestates[$gameDir] as $id => $state) {
                $this->states[$id] = new LegacyState($this->table, $id, $state);
            }
            $this->loadStateClasses();
            $this->states[99] ??= new LegacyState($this->table, 99, ['name' => 'gameEnd', 'type' => 'manager', 'description' => 'End of game']);
        }

        /**
         * Every file in States/ is loaded when the table is: an interface
         * there breaks table setup on BGA ("Class not found"), so it throws
         * here too. Abstract classes and traits are skipped.
         */
        private function loadStateClasses(): void
        {
            $dir = Harness::current()->gameDir . '/modules/php/States';
            $ns  = Harness::current()->gameNamespace . '\\States\\';
            if (!is_dir($dir)) {
                return;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                // States/Flow/SetupTurn.php => States\Flow\SetupTurn
                $rel   = substr($file->getPathname(), strlen($dir) + 1, -4);
                $class = $ns . str_replace('/', '\\', $rel);
                if (interface_exists($class)) {
                    throw new \LogicException("States/ holds an interface ({$class}): BGA fails table setup on it");
                }
                if (!class_exists($class) || (new \ReflectionClass($class))->isAbstract()) {
                    continue;
                }
                $state = new $class($this->table);
                if (isset($this->states[$state->id])) {
                    throw new \LogicException("State id {$state->id} is taken twice, the second time by {$class}");
                }
                $this->states[$state->id] = $state;
            }
        }

        /** @return array<int, GameState> every state of the game, by id */
        public function states(): array
        {
            return $this->states;
        }

        public function stateFor(int|string $idOrClass): GameState
        {
            if (is_int($idOrClass) || ctype_digit($idOrClass)) {
                return $this->states[(int) $idOrClass] ?? throw new \LogicException("No state with id {$idOrClass}");
            }
            foreach ($this->states as $state) {
                if ($state::class === ltrim($idOrClass, '\\')) {
                    return $state;
                }
            }
            throw new \LogicException("No state class {$idOrClass}");
        }

        public function getCurrentMainStateId(): ?int
        {
            $id = Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 1');

            return $id === null ? null : (int) $id;
        }

        public function getCurrentMainState(): ?GameState
        {
            $id = $this->getCurrentMainStateId();

            return $id === null ? null : $this->stateFor($id);
        }

        public function getCurrentMainStateClass(): ?GameState
        {
            return $this->getCurrentMainState();
        }

        /** A state's `zombie()`; what it returns is the next state, as an action's is. */
        public function runStateClassZombie(GameState $state, int $playerId): void
        {
            $this->applyResult(Harness::current()->invoke($state, 'zombie', ['playerId' => $playerId]));
        }

        /**
         * What a state's method returned: a state to go to, the game's result, or nothing.
         * ASSUMPTION: a result ends the game and leaves `player_score` as the game set it.
         */
        public function applyResult(mixed $next): void
        {
            if ($next instanceof GameResult\GameResult) {
                Harness::current()->gameResult = $next;
                $this->goTo(99);
            } elseif (is_string($next) || is_int($next)) {
                $this->goTo($next);
            }
        }

        /** By transition name, never by state id: only a name the current state lists is possible. */
        public function nextState(string $transition = ''): void
        {
            $state = $this->getCurrentMainState() ?? throw new SystemException('No current state');
            $this->goTo($state->transitions[$transition]
                ?? throw new \BgaVisibleSystemException("This transition ({$transition}) is impossible at this state ({$state->id})"));
        }

        /** What the multiactive methods accept: a transition's name, else a state's id or class. */
        private function takeTransition(int|string $next): void
        {
            $state = $this->getCurrentMainState();
            if ($state instanceof LegacyState || isset($state->transitions[$next])) {
                $this->nextState((string) $next);
            } else {
                $this->goTo($next);
            }
        }

        public function jumpToState(int|string $next_state): void
        {
            $this->goTo($next_state);
        }

        /**
         * A transition by id or class. 99 is BGA's own end-of-game state: the
         * game has no class for it, and nothing runs after it.
         */
        public function goTo(int|string $next): void
        {
            if ($next === 99 || $next === '99') {
                Db::query('REPLACE INTO `global` (`global_id`, `global_value`) VALUES (1, 99)');
                Harness::current()->recordTransition(99);

                return;
            }
            $this->enter($this->stateFor($next));
        }

        /**
         * Enters `$state`. For a player state its `getArgs()` runs first, as
         * on BGA (args are sent before `onEnteringState()` runs); a legacy
         * state's `args` also run for a game state. `_no_notify` in the args
         * keeps the state from the clients. A class or
         * id returned by `onEnteringState()` is the next state.
         */
        public function enter(GameState $state): void
        {
            if (++$this->transitions > 1000) {
                throw new \LogicException('More than 1000 state transitions in one request: a loop?');
            }
            Db::query("REPLACE INTO `global` (`global_id`, `global_value`) VALUES (1, {$state->id})");
            // A new main state ends every player's private state, as BGA's client drops them on gameStateChange
            Db::query('DELETE FROM `global` WHERE `global_id` > 1000000');
            Harness::current()->recordTransition($state->id);

            $args = [];
            if (($state->type !== StateType::GAME || $state instanceof LegacyState) && method_exists($state, 'getArgs')) {
                $args = Harness::current()->invoke($state, 'getArgs', []);
            }
            // Studio's gamelog has one per state entered, its args included.
            if (!($args['_no_notify'] ?? false)) {
                Harness::current()->recordNotification(null, 'gameStateChange', '', [
                    'id'            => $state->id,
                    'active_player' => (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2'),
                    'args'          => $args,
                    'type'          => $state->type->value,
                    // ASSUMPTION: computed on entering, before the state's action runs
                    ...($state->updateGameProgression ? ['updateGameProgression' => $this->table->getGameProgression()] : []),
                ]);
            }
            if (method_exists($state, 'onEnteringState')) {
                $this->applyResult(Harness::current()->invoke($state, 'onEnteringState', $args, $args));
            }
        }

        public function changeActivePlayer(int $playerId): void
        {
            Db::query("REPLACE INTO `global` (`global_id`, `global_value`) VALUES (2, {$playerId})");
        }

        public function isMultiactiveState(): bool
        {
            return $this->getCurrentMainState()?->type === StateType::MULTIPLE_ACTIVE_PLAYER;
        }

        public function isPlayerActive(int $player_id): bool
        {
            if ($this->isMultiactiveState()) {
                return in_array((string) $player_id, $this->getActivePlayerList(), true);
            }

            return (int) $this->table->getActivePlayerId() === $player_id;
        }

        /** @return string[] */
        public function getActivePlayerList(): array
        {
            if (!$this->isMultiactiveState()) {
                return [(string) $this->table->getActivePlayerId()];
            }

            return Db::column('SELECT `player_id` FROM `player` WHERE `player_is_multiactive` = 1');
        }

        public function setAllPlayersMultiactive(): void
        {
            Db::query('UPDATE `player` SET `player_is_multiactive` = 1 WHERE `player_zombie` = 0 AND `player_eliminated` = 0');
            $this->notifyMultiactive();
        }

        /**
         * BGA's own `gameStateMultipleActiveUpdate`, sent when the active set
         * of a multiactive state changes. ASSUMPTION: not when the flags
         * change outside one (before jumping into it).
         */
        private function notifyMultiactive(): void
        {
            if ($this->isMultiactiveState()) {
                Harness::current()->recordNotification(null, 'gameStateMultipleActiveUpdate', '', $this->getActivePlayerList());
            }
        }

        /**
         * Never transitions, even when it leaves nobody active: on BGA an
         * empty list with `$bInactivePlayersNotOnTheList` did not reliably
         * reach `$nextState`, whatever `_ide_helper.php` says. The reliable
         * way is `setAllPlayersMultiactive()` then `setPlayerNonMultiactive()`
         * for each player.
         */
        public function setPlayersMultiactive(array $players, int|string|callable $nextState, bool $bInactivePlayersNotOnTheList = false): bool
        {
            if ($bInactivePlayersNotOnTheList) {
                Db::query('UPDATE `player` SET `player_is_multiactive` = 0');
            }
            if ($players !== []) {
                Db::query('UPDATE `player` SET `player_is_multiactive` = 1 WHERE `player_id` IN (' . implode(',', array_map('intval', $players)) . ')');
            }
            $this->notifyMultiactive();

            return false;
        }

        public function setPlayerNonMultiactive(int $player, int|string|callable $nextState): bool
        {
            Db::query("UPDATE `player` SET `player_is_multiactive` = 0 WHERE `player_id` = {$player}");
            $this->setPrivateState($player, null);

            return $this->transitionIfNoneActive($nextState);
        }

        private function transitionIfNoneActive(int|string|callable $nextState): bool
        {
            if (Db::value('SELECT 1 FROM `player` WHERE `player_is_multiactive` = 1 LIMIT 1') !== null) {
                $this->notifyMultiactive();

                return false;
            }
            $next = is_callable($nextState) && !is_string($nextState) ? $nextState() : $nextState;
            $this->takeTransition($next);

            return true;
        }

        /**
         * Private states (a multiactive state in which each player is at a state of their own):
         * ASSUMPTION: only the player's current private state is kept, in `global` row
         * 1000000 + player id, so it rolls back with the action. Entering one sends that player
         * BGA's private `newPrivateState` notification ({id, args}: the client adds the state's
         * metadata from `gamestates`); a page load sends it as `gamestate.private_state`, and
         * the player's actions go to it ({@see Harness::act()}).
         */
        public function initializePrivateStateForAllActivePlayers(): void
        {
            $initial = $this->getCurrentMainState()?->initialPrivate;
            foreach ($this->getActivePlayerList() as $pid) {
                $this->setPrivateState((int) $pid, $initial);
            }
        }

        public function nextPrivateState(int $playerId, int|string $next): void
        {
            $this->setPrivateState($playerId, $next);
        }

        public function getPrivateState(int $playerId): int|string|null
        {
            $value = Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = ' . (1000000 + $playerId));

            return $value === null ? null : (is_numeric($value) ? (int) $value : $value);
        }

        private function setPrivateState(int $playerId, int|string|null $state): void
        {
            if ($state === null) {
                Db::query('DELETE FROM `global` WHERE `global_id` = ' . (1000000 + $playerId));

                return;
            }
            $state = $this->stateFor($state);
            Db::query('REPLACE INTO `global` (`global_id`, `global_value`) VALUES (' . (1000000 + $playerId) . ', ' . $state->id . ')');
            Harness::current()->recordNotification($playerId, 'newPrivateState', '', [
                'id'   => $state->id,
                'args' => $this->privateArgs($playerId) ?? [],
            ]);
        }

        /** The args of `$playerId`'s private state (its `getArgs(int $playerId)`), null when they have none. */
        public function privateArgs(int $playerId): ?array
        {
            $id = $this->getPrivateState($playerId);
            if ($id === null) {
                return null;
            }
            $state = $this->stateFor($id);

            return method_exists($state, 'getArgs') ? Harness::current()->invoke($state, 'getArgs', ['playerId' => $playerId]) : [];
        }

        /** Throws unless `$action_name` is possible in the current state ({@see Harness::isPossibleAction()}). */
        public function checkPossibleAction(string $action_name): void
        {
            $state = $this->getCurrentMainState();
            if ($state === null || !Harness::isPossibleAction($state, $action_name)) {
                throw new SystemException("Impossible action {$action_name} in state " . ($state?->id ?? 'none'));
            }
        }
    }

    abstract class Table
    {
        public Bga $bga;
        public GamestateMachine $gamestate;
        public $globals, $notify, $tableOptions, $userPreferences, $tableStats, $playerStats, $playerScore, $playerScoreAux;

        /** Not in `_ide_helper.php`; older games set it. Nothing here reads it: requests never overlap. */
        public bool $bSelectGlobalsForUpdate = false;

        /** @var array<string, int> label => `global` id, an option's own id for an option */
        private array $gameStateLabels = [];

        public function __construct()
        {
            $this->bga       = new Bga();
            foreach (['globals', 'notify', 'tableOptions', 'userPreferences', 'tableStats', 'playerStats', 'playerScore', 'playerScoreAux'] as $service) {
                $this->$service = $this->bga->$service;
            }
            $this->gamestate = new GamestateMachine($this);
            $this->gamestate->loadStates();
            $this->loadPlayersBasicInfos();
        }

        abstract protected function setupNewGame($players, $options = []);

        public function getGameProgression()
        {
            return 0;
        }

        /** The args of BGA's own state 99. ASSUMPTION: the keys BGA's client reads are not modelled. */
        final public function argGameEnd(): array
        {
            return [];
        }

        /** @param array<string, int> $labels */
        final protected function initGameStateLabels(array $labels): void
        {
            $this->gameStateLabels = $labels + $this->gameStateLabels;
        }

        /** A string, as the database gives it. */
        final public function getGameStateValue(string $label, ?int $default = null): int|string
        {
            $id = $this->gameStateLabels[$label] ?? throw new SystemException("Unknown game state label {$label}");

            return Db::value("SELECT `global_value` FROM `global` WHERE `global_id` = {$id}")
                ?? $default
                ?? throw new SystemException("No value for game state label {$label}");
        }

        // ── Database ─────────────────────────────────────────────────────────

        final public static function DbQuery(string $sql): null|\mysqli_result|bool
        {
            return Db::query($sql);
        }

        final public static function DbAffectedRow(): int
        {
            return Db::affectedRows();
        }

        final public static function DbGetLastId(): int
        {
            return Db::lastId();
        }

        final public static function escapeStringForDB(string $string): string
        {
            return Db::escape($string);
        }

        final public static function getObjectListFromDB(string $sql, bool $bUniqueValue = false): array
        {
            $rows = Db::rows($sql);

            return $bUniqueValue ? array_map(fn(array $row) => reset($row), $rows) : $rows;
        }

        final public static function getCollectionFromDB(string $sql, bool $bSingleValue = false): array
        {
            $result = [];
            foreach (Db::rows($sql) as $row) {
                $key          = reset($row);
                $result[$key] = $bSingleValue ? next($row) : $row;
            }

            return $result;
        }

        /** BGA returns null for no row, though `_ide_helper.php` says array. */
        final public static function getObjectFromDB(string $sql): ?array
        {
            $rows = Db::rows($sql);
            if (count($rows) > 1) {
                throw new SystemException('Too many rows for getObjectFromDB: ' . $sql);
            }

            return $rows[0] ?? null;
        }

        final public static function getUniqueValueFromDB(string $sql): mixed
        {
            $rows = Db::rows($sql);
            if (count($rows) > 1) {
                throw new SystemException('Too many rows for getUniqueValueFromDB: ' . $sql);
            }

            return $rows === [] ? null : reset($rows[0]);
        }

        final public function applyDbUpgradeToAllDB(string $sql): void
        {
            Db::query(str_replace('DBPREFIX_', '', $sql));
        }

        // ── Players ──────────────────────────────────────────────────────────

        private ?array $playersBasicInfos = null;

        /**
         * Read when the request starts and cached, as on BGA: a raw `UPDATE
         * player` (`player_eliminated`, say) is not seen until
         * {@see reloadPlayersBasicInfos()}. That is also why `setupNewGame()`
         * must reload after inserting the players.
         */
        final public function loadPlayersBasicInfos(): array
        {
            if ($this->playersBasicInfos === null) {
                $this->playersBasicInfos = [];
                foreach (Db::rows('SELECT `player_id`, `player_no`, `player_name`, `player_color`, `player_zombie`, `player_eliminated` FROM `player` ORDER BY `player_no`') as $row) {
                    $this->playersBasicInfos[(int) $row['player_id']] = $row;
                }
            }

            return $this->playersBasicInfos;
        }

        final public function reloadPlayersBasicInfos(): void
        {
            $this->playersBasicInfos = null;
        }

        final public function reattributeColorsBasedOnPreferences(array $players, array $colors): void {}

        /** @return list<int> the players in table order */
        private function playersInOrder(): array
        {
            $infos = $this->loadPlayersBasicInfos();
            uasort($infos, fn(array $a, array $b) => (int) $a['player_no'] <=> (int) $b['player_no']);

            return array_map('intval', array_keys($infos));
        }

        /** @return array<int, int> each player => the next around the table; 0 => the first */
        final public function getNextPlayerTable(): array
        {
            $order = $this->playersInOrder();
            $map   = [0 => $order[0]];
            foreach ($order as $i => $pid) {
                $map[$pid] = $order[($i + 1) % count($order)];
            }

            return $map;
        }

        /** @return array<int, int> each player => the previous one; 0 => the last */
        final public function getPrevPlayerTable(): array
        {
            $order = $this->playersInOrder();
            $map   = [0 => $order[count($order) - 1]];
            foreach ($order as $i => $pid) {
                $map[$pid] = $order[($i + count($order) - 1) % count($order)];
            }

            return $map;
        }

        final public function getPlayerAfter(int $playerId): int
        {
            return $this->getNextPlayerTable()[$playerId];
        }

        final public function getPlayerBefore(int $playerId): int
        {
            return $this->getPrevPlayerTable()[$playerId];
        }

        final public function getPlayerNoById(int $player_id): int
        {
            return (int) $this->loadPlayersBasicInfos()[$player_id]['player_no'];
        }

        final public function getPlayerColorById(int $player_id): string
        {
            return (string) $this->loadPlayersBasicInfos()[$player_id]['player_color'];
        }

        /** Legacy: sends what is pending now instead of at the request's end. */
        public function sendNotifications(): void
        {
            Harness::current()->sendPendingNotifications();
        }

        final public function getPlayersNumber(): int
        {
            return count($this->loadPlayersBasicInfos());
        }

        final public function getPlayerNameById(int $player_id): string
        {
            return (string) Db::value("SELECT `player_name` FROM `player` WHERE `player_id` = {$player_id}");
        }

        /** The player whose request this is ({@see Harness::act()}). A string, as on BGA. */
        final public function getCurrentPlayerId(bool $bReturnNullIfNotLogged = false): ?string
        {
            $id = $bReturnNullIfNotLogged ? Harness::current()->currentPlayerIdOrNull() : Harness::current()->currentPlayerId();

            return $id === null ? null : (string) $id;
        }

        final public function getActivePlayerId(): string
        {
            return (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2');
        }

        /** The player after the active one in table order; the first one when nobody is active yet. */
        final public function activeNextPlayer(): int|string
        {
            $ids    = array_keys($this->loadPlayersBasicInfos());
            $active = (int) $this->getActivePlayerId();
            $index  = array_search($active, $ids, true);
            $next   = $index === false ? $ids[0] : $ids[($index + 1) % count($ids)];
            $this->gamestate->changeActivePlayer($next);

            return $next;
        }

        /**
         * The flag, and the notification BGA's client shows the player out by (`who_quits`).
         * ASSUMPTION: its log. Not modelled: the jump to 99 once everyone is out, and BGA's refusal
         * of a player who is still active when the request ends.
         */
        final public function eliminatePlayer(int $player_id): void
        {
            Db::query("UPDATE `player` SET `player_eliminated` = 1, `player_is_multiactive` = 0 WHERE `player_id` = {$player_id}");
            Harness::current()->recordNotification(null, 'playerEliminated', '${player_name} is eliminated', [
                'who_quits'   => $player_id,
                'player_name' => $this->getPlayerNameById($player_id),
            ]);
        }

        final public function giveExtraTime(int $playerId, ?int $specificTime = null): void {}

        /**
         * Throws (or returns false) unless the current state has the action
         * and the current player is active in it.
         */
        final public function checkAction(string $actionName, bool $bThrowException = true): bool
        {
            $state = $this->gamestate->getCurrentMainState();
            $ok    = $state !== null
                && Harness::isPossibleAction($state, $actionName)
                && $this->gamestate->isPlayerActive((int) $this->getCurrentPlayerId());
            if (!$ok && $bThrowException) {
                throw new SystemException("checkAction failed: {$actionName}");
            }

            return $ok;
        }

        // ── Environment ──────────────────────────────────────────────────────

        final public function getGameinfos(): array
        {
            return Harness::current()->gameinfos();
        }

        final public static function getBgaEnvironment(): string
        {
            return Harness::current()->environment;
        }

        final public function _(string $text): string
        {
            return $text;
        }
    }
}

namespace {
    function clienttranslate(string $text): string
    {
        return $text;
    }

    function totranslate(string $text): string
    {
        return $text;
    }

    /** The harness's queued values first ({@see \BgaTools\Harness\Harness::queueRand()}), then its seeded generator. */
    function bga_rand(int $min, int $max): int
    {
        return \BgaTools\Harness\Harness::current()->rand($min, $max);
    }

    abstract class Table extends \Bga\GameFramework\Table {}
}
