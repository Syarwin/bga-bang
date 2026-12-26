<?php
declare(strict_types=1);

namespace BgaTools\Harness;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\GameFramework\Actions\Types\JsonParam;
use Bga\GameFramework\Actions\Types\StringParam;
use Bga\GameFramework\NotificationMessage;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\SystemException;
use Bga\GameFramework\Table;

/**
 * Runs a game against the fake framework and a real MySQL, one simulated BGA
 * request at a time.
 *
 * A request is what one HTTP call is on BGA: every static in the game's
 * namespace is reset to its default, a new Game is built (its constructor
 * runs, as on every BGA call), the work runs in one transaction, and the
 * notifications go out only if it commits. An exception rolls everything
 * back, notifications included.
 */
final class Harness
{
    private static ?self $current = null;

    /** @var array<string, true> namespaces whose autoloader is registered */
    private static array $autoloaded = [];

    /** @var array<string, array> set-up tables by game, players, options and seed: {@see createTable()} */
    private static array $snapshots = [];

    /** Rows per INSERT when a table is restored. */
    private const RESTORE_ROWS_PER_INSERT = 500;

    /** @var array<string, string> schema => the game whose tables it holds */
    private static array $liveTables = [];

    /** @var array<string, string> prefix => the schema this process holds the lock on: {@see claimSchema()} */
    private static array $claimedSchemas = [];

    /** More slots than any run has workers: running out means locks are leaking. */
    private const MAX_SCHEMA_SLOTS = 100;

    private readonly string $schema;

    /** @var list<string> databases {@see saveTable()} copied the table into, dropped with it */
    private array $savedSchemas = [];

    /** The player whose request is running: `getCurrentPlayerId()`. */
    private ?int $currentPlayerId = null;

    /** @var list<array{player: ?int, type: string, log: string, args: array}> */
    private array $pending = [];

    /**
     * What this request has written so far, by {@see sendPendingNotifications()}
     * and at its end. It counts as sent only once the request commits.
     *
     * @var list<array{player: ?int, type: string, log: string, args: array}>
     */
    private array $flushed = [];

    /** @var list<array{player: ?int, type: string, log: string, args: array}> */
    private array $notifications = [];

    /** What the game ended with, when a state returned a `GameResult` instead of 99. */
    public ?\Bga\GameFramework\GameResult\GameResult $gameResult = null;

    /**
     * Whether {@see notifications()} keeps every committed notification. A
     * long game's run to tens of MB: the bot, which never reads them, turns
     * this off, and a game then stays flat in memory.
     */
    public bool $keepNotifications = true;

    /**
     * Whether {@see createTable()} keeps the set-up table for the next one of
     * the same kind, for the rest of the process. The bot, whose every game
     * is set up once, turns it off: kept, they added ~0.4 MB a game.
     */
    public bool $cacheSetups = true;

    /**
     * What {@see userPreference()} answers, `[playerId => [prefId => value]]`;
     * an unset one is null, as for a player who never chose. The local BGA
     * client (tools/bga-client/) fills it with its players' saved ones.
     *
     * @var array<int, array<int, int>>
     */
    public array $userPreferences = [];

    /** @var list<array{player: ?int, type: string, log: string, args: array}> */
    private array $lastNotifications = [];

    /** @var list<int> */
    private array $transitions = [];

    private ?array $gameinfos = null;

    private ?array $stats = null;

    private ?Table $game = null;

    /**
     * When set, every request after table setup seeds `bga_rand()` afresh
     * from this and the table's move number, instead of going on with the
     * generator where the last request left it. A game then replays the same
     * whether its requests run in one process or each in its own, as the
     * local BGA client's do (tools/bga-client/server.php), and reads in
     * between change nothing.
     */
    public ?int $requestSeed = null;

    /** @var list<int> values {@see rand()} hands out before the generator */
    private array $randQueue = [];

    /**
     * Called after every committed request with its label (`actPlayCard`,
     * `setupNewGame`, …), outside its transaction: a game's test trait runs
     * its own consistency check here, and a failure leaves the table as the
     * request left it, to browse.
     */
    public ?\Closure $afterRequest = null;

    /**
     * Called with what reaches the clients, before {@see $afterRequest}: a
     * committed request's label and its notifications, as `(string, list)`.
     * Apart from {@see $afterRequest}, which tests switch off for speed: a
     * check of the payloads reads no database and costs next to nothing.
     */
    public ?\Closure $afterNotifications = null;

    /**
     * Called inside a request, with the id of every state entered, before
     * that state's `onEnteringState()` runs (99, BGA's end, included): a
     * check reads the table as the step found it, and compares it at the
     * next transition with what the step did. Throwing here fails the request.
     */
    public ?\Closure $onEnterState = null;

    /** Called with every {@see loadPage()}: the player and the page, as `(int, array)`. */
    public ?\Closure $afterPageLoad = null;

    /**
     * Called inside a request's transaction, once the game is done with it
     * and before its notifications are written: `(Table, list $pending)`
     * returns the list to send. The local BGA client (tools/bga-client/)
     * adds what BGA's own framework sends with a move here: the action's
     * `lock_uuid` on each notification, and the multiactive players.
     * Keys beyond `player`, `type`, `log` and `args` go into the
     * notification as they are.
     */
    public ?\Closure $beforeFlush = null;

    /**
     * How many of the last requests' trace blocks {@see recentTrace()} keeps,
     * whatever `HARNESS_TRACE` says: a failure report can then show them.
     */
    public int $traceKept = 0;

    /** @var list<string> */
    private array $recentTrace = [];

    /** @var array<class-string, array<string, mixed>> statics set again after every reset: {@see pinStatic()} */
    private array $pinnedStatics = [];

    /**
     * @param string $gameDir       the repository root
     * @param string $gameNamespace `Bga\Games\<Game>`
     * @param string $environment   what `getBgaEnvironment()` answers: 'prod' or 'studio'
     * @param string|null $schema   the database the tables go in; null: the first free
     *                              slot of `HARNESS_DB_SCHEMA` or `bga_harness_<game>` ({@see claimSchema()})
     */
    public function __construct(
        public readonly string $gameDir,
        public readonly string $gameNamespace,
        public readonly string $environment = 'prod',
        ?string $schema = null,
    ) {
        self::$current = $this;
        // The last test's harness is garbage now, but a cycle (its hooks hold
        // the test, the test holds it), which PHP frees only when the cycle
        // collector happens to run. After a long game that is tens of MB: the
        // bot ran out of 128 MB with two 4-player games' worth in one worker.
        gc_collect_cycles();
        $this->schema  = $schema ?? self::claimSchema(getenv('HARNESS_DB_SCHEMA') ?: self::defaultPrefix($gameNamespace));

        // On BGA the framework maps the game's namespace to modules/php/.
        $prefix = $gameNamespace . '\\';
        if (isset(self::$autoloaded[$prefix])) {
            return;
        }
        self::$autoloaded[$prefix] = true;
        spl_autoload_register(function (string $class) use ($prefix, $gameDir): void {
            if (str_starts_with($class, $prefix)) {
                $file = $gameDir . '/modules/php/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require $file;
                }
            }
        });
    }

    /** Every project shares one MySQL server, so its schemas carry the game's name. */
    public static function defaultPrefix(string $gameNamespace): string
    {
        return 'bga_harness_' . strtolower(substr((string) strrchr('\\' . $gameNamespace, '\\'), 1));
    }

    /**
     * `{$prefix}_1`, `{$prefix}_2`, …: the first one no other process holds.
     * Every table drops and rebuilds its schema, so two processes on one
     * would break each other's games: two bot runs at once, a run beside a
     * Claude session's tests. The MySQL lock lives as long as this process's
     * connection, so a crashed worker frees its slot too.
     */
    private static function claimSchema(string $prefix): string
    {
        if (isset(self::$claimedSchemas[$prefix])) {
            return self::$claimedSchemas[$prefix];
        }
        for ($slot = 1; $slot <= self::MAX_SCHEMA_SLOTS; $slot++) {
            $schema = "{$prefix}_{$slot}";
            if (Db::value('SELECT GET_LOCK(' . Db::quote("bga-harness-schema:{$schema}") . ', 0)') === '1') {
                return self::$claimedSchemas[$prefix] = $schema;
            }
        }
        throw new \RuntimeException("No free schema among {$prefix}_1 to {$prefix}_" . self::MAX_SCHEMA_SLOTS);
    }

    public static function current(): self
    {
        return self::$current ?? throw new \LogicException('No Harness');
    }

    // ── Table life cycle ─────────────────────────────────────────────────────

    /**
     * A fresh schema with BGA's tables and the game's `dbmodel.sql`, then
     * `setupNewGame()` and the first state, in one request.
     *
     * The table it leaves is snapshotted, per game, players, options and
     * seed, for the rest of the PHP process: the next table of the same kind
     * is restored from it instead (no DDL, no setup), with the same rows,
     * auto-increment counters and setup notifications. `HARNESS_SNAPSHOTS=0`
     * builds every table from scratch; {@see $cacheSetups} off keeps none.
     *
     * @param int[]            $playerIds in table order
     * @param array<int, int>  $options   option id => value
     */
    public function createTable(array $playerIds, array $options = [], int $seed = 1): void
    {
        $this->randQueue     = [];
        $this->notifications = [];
        $this->gameResult    = null;

        // BGA stores every option shown at this player count, its default
        // unless the table chose another. An option hidden at this count has no
        // row at all (Studio, 2026-11-15).
        $allOptions = Jsonc::game($this->gameDir, 'gameoptions');
        $chosen     = $options;
        foreach ($allOptions as $id => $option) {
            if (self::optionShown($option, count($playerIds), $chosen, $allOptions)) {
                $options[(int) $id] ??= self::defaultValue($option);
            }
        }
        ksort($options);
        if (($refusal = self::startRefusal($allOptions, count($playerIds), $options)) !== null) {
            throw new \Bga\GameFramework\UserException("BGA would not start this table: {$refusal}");
        }

        $key = json_encode([$this->gameDir, array_values($playerIds), $options, $seed, $this->userPreferences]);
        if (getenv('HARNESS_SNAPSHOTS') !== '0' && isset(self::$snapshots[$key])) {
            $this->restore(self::$snapshots[$key]);
        } else {
            mt_srand($seed);
            $this->buildSchema();
            $this->setUpTable($playerIds, $options);
            if ($this->cacheSetups) {
                self::$snapshots[$key] = $this->snapshot();
            }
        }

        // Seeded again, so play rolls the same whether the table was built or
        // restored.
        mt_srand($seed);
    }

    private function buildSchema(): void
    {
        Db::query("DROP DATABASE IF EXISTS `{$this->schema}`");
        Db::query("CREATE DATABASE `{$this->schema}` CHARACTER SET utf8mb4");
        Db::query("USE `{$this->schema}`");
        DbState::forgetSchema();
        Db::multiQuery(file_get_contents(__DIR__ . '/bga_tables.sql'));
        // BGA runs MariaDB, where JSON is an alias of LONGTEXT and nothing is validated; MySQL's JSON
        // type rejects what such a game stores (a game that addslashes() its JSON, for one)
        $dbmodel = preg_replace('/^(\s*`\w+`\s+)JSON\b/mi', '$1LONGTEXT', file_get_contents($this->gameDir . '/dbmodel.sql'));
        Db::multiQuery($dbmodel);
        self::$liveTables[$this->schema] = $this->gameDir;
    }

    /** @param array<int, int> $options */
    private function setUpTable(array $playerIds, array $options): void
    {
        Db::query('INSERT INTO `global` (`global_id`, `global_value`) VALUES (3, 1)');
        foreach ($options as $id => $value) {
            Db::query('INSERT INTO `global` (`global_id`, `global_value`) VALUES (' . (int) $id . ', ' . (int) $value . ')');
        }

        $players = [];
        foreach (array_values($playerIds) as $i => $id) {
            $players[$id] = [
                'player_name'        => 'Player' . ($i + 1),
                'player_canal'       => md5((string) $id),
                'player_avatar'      => '000000',
                'player_table_order' => $i + 1,
            ];
        }

        $this->request('setupNewGame', null, function (Table $game) use ($players, $options): void {
            $setup = new \ReflectionMethod($game, 'setupNewGame');
            // A legacy setupNewGame() returns nothing: state 1 (gameSetup) then leads on by its transition
            $game->gamestate->goTo($setup->invoke($game, $players, $options) ?? $game->gamestate->stateFor(1)->transitions['']);
        });
    }

    /** @return array<string, ?int> every table of the schema, with its auto-increment counter if it has one */
    private function tablesAndCounters(): array
    {
        Db::query('SET SESSION information_schema_stats_expiry = 0');
        $tables = [];
        foreach (Db::rows("SELECT `TABLE_NAME` AS `name`, `AUTO_INCREMENT` AS `counter` FROM information_schema.`TABLES` WHERE `TABLE_SCHEMA` = " . Db::quote($this->schema)) as $table) {
            $tables[$table['name']] = $table['counter'] === null ? null : (int) $table['counter'];
        }

        return $tables;
    }

    /** Every row and auto-increment counter of the schema, and what setup sent. */
    private function snapshot(): array
    {
        $tables = [];
        $tablesAndCounters = $this->tablesAndCounters();
        foreach (array_keys($tablesAndCounters) as $table) {
            $tables[$table] = Db::rows("SELECT * FROM `{$table}`");
        }

        return [
            'tables'        => $tables,
            'counters'      => array_filter($tablesAndCounters, fn(?int $counter) => $counter !== null),
            'notifications' => $this->lastNotifications,
            'transitions'   => $this->transitions,
        ];
    }

    /**
     * The table as it stands, mid-game too: every row, the auto-increment
     * counters and the last request's notifications. {@see restoreTable()}
     * puts it back, as often as wanted.
     *
     * The rows are copied into a database of their own, not read into PHP:
     * a late game's gamelog runs to megabytes, and the bot ran
     * out of 128 MB holding them and rebuilding them as INSERTs.
     */
    public function saveTable(): array
    {
        $copy = $this->schema . '_saved' . (count($this->savedSchemas) + 1);
        Db::query("DROP DATABASE IF EXISTS `{$copy}`");
        Db::query("CREATE DATABASE `{$copy}` CHARACTER SET utf8mb4");
        $this->savedSchemas[] = $copy;

        $tablesAndCounters = $this->tablesAndCounters();
        foreach (array_keys($tablesAndCounters) as $table) {
            Db::query("CREATE TABLE `{$copy}`.`{$table}` LIKE `{$this->schema}`.`{$table}`");
            Db::query("INSERT INTO `{$copy}`.`{$table}` SELECT * FROM `{$this->schema}`.`{$table}`");
        }

        return [
            'copiedTo'      => $copy,
            'tables'        => array_keys($tablesAndCounters),
            'counters'      => array_filter($tablesAndCounters, fn(?int $counter) => $counter !== null),
            'notifications' => $this->lastNotifications,
            'transitions'   => $this->transitions,
        ];
    }

    /**
     * Back to a {@see saveTable()}, with `bga_rand()` seeded again by `$seed`
     * and nothing queued: play from there is a game of its own. Pinned
     * statics ({@see pinStatic()}) stay as they are.
     */
    public function restoreTable(array $snapshot, int $seed): void
    {
        $this->restore($snapshot, 'restored from a saved table');
        $this->randQueue = [];
        mt_srand($seed);
    }

    private function restore(array $snapshot, string $traced = "setupNewGame: restored from this run's snapshot"): void
    {
        if ((self::$liveTables[$this->schema] ?? null) === $this->gameDir) {
            Db::query("USE `{$this->schema}`");
        } else {
            $this->buildSchema();
        }

        Db::query('SET FOREIGN_KEY_CHECKS = 0');
        Db::conn()->begin_transaction();
        // A saveTable(): the rows wait in a database of their own
        foreach (isset($snapshot['copiedTo']) ? $snapshot['tables'] : [] as $table) {
            Db::query("DELETE FROM `{$table}`");
            Db::query("INSERT INTO `{$table}` SELECT * FROM `{$snapshot['copiedTo']}`.`{$table}`");
        }
        foreach (isset($snapshot['copiedTo']) ? [] : $snapshot['tables'] as $table => $rows) {
            Db::query("DELETE FROM `{$table}`");
            if ($rows === []) {
                continue;
            }
            $columns = '`' . implode('`, `', array_keys($rows[0])) . '`';
            $values  = array_map(
                fn(array $row) => '(' . implode(', ', array_map(fn(?string $v) => $v === null ? 'NULL' : Db::quote($v), $row)) . ')',
                $rows,
            );
            // A late game's gamelog runs to megabytes: kept under max_allowed_packet
            foreach (array_chunk($values, self::RESTORE_ROWS_PER_INSERT) as $chunk) {
                Db::query("INSERT INTO `{$table}` ({$columns}) VALUES " . implode(', ', $chunk));
            }
        }
        Db::conn()->commit();
        Db::query('SET FOREIGN_KEY_CHECKS = 1');
        // As left by setup, not as left by the last test: ids come out the same.
        foreach ($snapshot['counters'] as $table => $counter) {
            Db::query("ALTER TABLE `{$table}` AUTO_INCREMENT = {$counter}");
        }

        $this->notifications     = $snapshot['notifications'];
        $this->lastNotifications = $snapshot['notifications'];
        $this->transitions       = $snapshot['transitions'];
        if (getenv('HARNESS_TRACE') !== '0') {
            fwrite(STDERR, "\n── {$traced}\n");
        }
    }

    /** ASSUMPTION: without a `default`, the first value listed (BGA's docs do not say). */
    private static function defaultValue(array $option): int
    {
        return (int) ($option['default'] ?? array_key_first($option['values']));
    }

    /**
     * By the option's display conditions, joined by `displayconditionoperand`
     * (`and` unless `or`). ASSUMPTION: a list value on `minplayers`/
     * `maxplayers` counts by its lowest/highest entry; on `otheroption`, any
     * listed value matches. An `otheroption` reads the other option's value
     * from `$chosen`, else its default in `$allOptions`.
     *
     * @param array<int, int>   $chosen     option id => value the table chose
     * @param array<int, array> $allOptions gameoptions.jsonc, decoded
     */
    public static function optionShown(array $option, int $playerCount, array $chosen = [], array $allOptions = []): bool
    {
        $conditions = $option['displaycondition'] ?? [];
        if ($conditions === []) {
            return true;
        }
        $results = array_map(fn(array $condition) => self::conditionMet($condition, $playerCount, $chosen, $allOptions), $conditions);

        return ($option['displayconditionoperand'] ?? 'and') === 'or'
            ? in_array(true, $results, true)
            : !in_array(false, $results, true);
    }

    /**
     * Why BGA's lobby would refuse to start this table (gameoptions.jsonc `startcondition`), or null.
     *
     * @param array<int, array> $allOptions gameoptions.jsonc, decoded
     * @param array<int, int>   $options    every option shown => its value
     */
    public static function startRefusal(array $allOptions, int $playerCount, array $options): ?string
    {
        foreach ($options as $id => $value) {
            foreach ($allOptions[$id]['startcondition'][$value] ?? [] as $condition) {
                if (!self::conditionMet($condition, $playerCount, $options, $allOptions)) {
                    return "option {$id} = {$value}: " . ($condition['message'] ?? $condition['type']);
                }
            }
        }

        return null;
    }

    private static function conditionMet(array $condition, int $playerCount, array $chosen, array $allOptions): bool
    {
        $isOther = fn(): bool => in_array(
            $chosen[(int) $condition['id']] ?? self::defaultValue($allOptions[$condition['id']]),
            array_map('intval', (array) $condition['value']),
            true,
        );

        return match ($condition['type']) {
            'minplayers'       => $playerCount >= min((array) $condition['value']),
            'maxplayers'       => $playerCount <= max((array) $condition['value']),
            'otheroption'      => $isOther(),
            'otheroptionisnot' => !$isOther(),
            default            => throw new \LogicException("Option condition '{$condition['type']}' is not modelled"),
        };
    }

    /**
     * Picks up the table an earlier process left in this schema, for a caller
     * that lives one HTTP request at a time (tools/bga-client/server.php):
     * the rows are all in the database, nothing else is needed.
     */
    public function attachTable(): void
    {
        Db::query("USE `{$this->schema}`");
        self::$liveTables[$this->schema] = $this->gameDir;
    }

    /**
     * Dropped by default, so no test schema outlives its run.
     * `HARNESS_KEEP_DB=1` keeps the last test's table to browse afterwards.
     */
    public function dropTable(): void
    {
        foreach ($this->savedSchemas as $copy) {
            Db::query("DROP DATABASE IF EXISTS `{$copy}`");
        }
        $this->savedSchemas = [];
        if (getenv('HARNESS_KEEP_DB') === '1') {
            return;
        }
        Db::query("DROP DATABASE IF EXISTS `{$this->schema}`");
        unset(self::$liveTables[$this->schema]);
    }

    /**
     * Lets go of this harness, so it can be freed now: after a long game it
     * holds tens of MB. ParaTest builds the next test's whole data-provider
     * suite before that test's setUp, on top of whatever is left.
     */
    public function release(): void
    {
        if (self::$current === $this) {
            self::$current = null;
        }
    }

    /**
     * A player action: what the client's `bgaPerformAction('actFoo', args)`
     * becomes on BGA. Arguments are sent as strings and converted by the
     * method's declared types, as the framework does.
     *
     * @param array<string, mixed> $args
     * @return list<array{player: ?int, type: string, log: string, args: array}> the notifications it sent
     */
    public function act(int $playerId, string $action, array $args = []): array
    {
        $this->request($action, $playerId, function (Table $game) use ($playerId, $action, $args): void {
            Db::query('UPDATE `global` SET `global_value` = `global_value` + 1 WHERE `global_id` = 3');

            $state = $game->gamestate->getCurrentMainState()
                ?? throw new SystemException('No current state');
            // A player in a private state acts in it (BGA dispatches to the private state's class)
            $private = $game->gamestate->getPrivateState($playerId);
            if ($private !== null && $game->gamestate->isPlayerActive($playerId)) {
                $privateState = $game->gamestate->stateFor($private);
                if (self::isPossibleAction($privateState, $action)) {
                    $state = $privateState;
                }
            }
            // A legacy state's actions are the game's own, and so is one a state class lacks. One with
            // #[CheckAction(false)] may be in no state's list
            $target = $state instanceof LegacyState || !method_exists($state, $action) ? $game : $state;
            if ($target === $game && !(str_starts_with($action, 'act') && is_callable([$game, $action]))) {
                throw new SystemException("{$action} is not an action of the game");
            }
            if ($target === $state && !self::isPossibleAction($state, $action)) {
                throw new SystemException("{$action} is not a possible action in " . $state::class);
            }
            $check = (new \ReflectionMethod($target, $action))->getAttributes(CheckAction::class);
            $checked = $check === [] || $check[0]->newInstance()->enabled;
            if ($checked && !self::isPossibleAction($state, $action)) {
                throw new SystemException("{$action} is not a possible action in {$state->name} ({$state->id})");
            }
            if ($checked && !$game->gamestate->isPlayerActive($playerId)) {
                throw new SystemException("Player {$playerId} is not active for {$action}");
            }

            $next = $this->invoke($target, $action, $this->requestArgs($target, $action, $args));
            if ($target === $state) {
                $game->gamestate->applyResult($next);
            }
        });

        return $this->lastNotifications;
    }

    /**
     * Arguments as the client sends them: strings. An array becomes JSON
     * for a `#[JsonParam]` parameter, a comma list otherwise.
     *
     * @param array<string, mixed> $args
     * @return array<string, string>
     */
    private function requestArgs(object $target, string $method, array $args): array
    {
        $params = [];
        foreach ((new \ReflectionMethod($target, $method))->getParameters() as $param) {
            $params[$param->getName()] = $param;
        }
        $out = [];
        foreach ($args as $name => $v) {
            $json       = isset($params[$name]) && $params[$name]->getAttributes(JsonParam::class) !== [];
            $out[$name] = match (true) {
                is_array($v) => $json ? json_encode($v, JSON_THROW_ON_ERROR) : implode(',', $v),
                is_bool($v)  => $v ? 'true' : 'false',
                default      => (string) $v,
            };
        }

        return $out;
    }

    /**
     * A Studio debug function (`debug_playMoves 3`, say),
     * run as Studio runs it: one request by `$playerId`, string arguments
     * converted by the method's declared types. The way to arrange a table
     * for a test: the game's own setters, not a copy of their logic.
     *
     * @param list<string> $args in the order the Studio debug box takes them
     */
    public function debug(int $playerId, string $function, array $args = []): array
    {
        $this->request($function, $playerId, function (Table $game) use ($function, $args): void {
            $params = (new \ReflectionMethod($game, $function))->getParameters();
            $named  = [];
            foreach (array_values($args) as $i => $value) {
                $named[$params[$i]->getName()] = (string) $value;
            }
            $this->invoke($game, $function, $named);
        });

        return $this->lastNotifications;
    }

    /**
     * Game code run as a committed request, for set-ups no debug function
     * covers. `$fn` gets the Game.
     */
    public function arrange(callable $fn, ?int $playerId = null): void
    {
        $this->request('arrange', $playerId, $fn);
    }

    /**
     * BGA's zombie turn for a player who has quit: the current state's `zombie()`
     * with no player logged in, then the state it returns.
     *
     * @return list<array{player: ?int, type: string, log: string, args: array}> the notifications it sent
     */
    public function zombie(int $playerId): array
    {
        $this->request('zombie', null, function (Table $game) use ($playerId): void {
            Db::query('UPDATE `global` SET `global_value` = `global_value` + 1 WHERE `global_id` = 3');
            Db::query("UPDATE `player` SET `player_zombie` = 1 WHERE `player_id` = {$playerId}");
            $state = $game->gamestate->getCurrentMainState() ?? throw new SystemException('No current state');
            $game->gamestate->runStateClassZombie($state, $playerId);
        });

        return $this->lastNotifications;
    }

    /**
     * A static of the game's that keeps `$value` in every request from now
     * on, instead of going back to its default: a test seam the game reads
     * and never sets. `null` unpins it.
     *
     * @param class-string $class
     */
    public function pinStatic(string $class, string $property, mixed $value): void
    {
        if ($value === null) {
            unset($this->pinnedStatics[$class][$property]);

            return;
        }
        $this->pinnedStatics[$class][$property] = $value;
    }

    /**
     * The next `bga_rand()` calls return these, in order, before the seeded
     * generator takes over again. Each must fall in the range that call
     * asks for, or it throws: a test that scripts a die roll learns at once
     * when the game stops rolling that die.
     */
    public function queueRand(int ...$values): void
    {
        array_push($this->randQueue, ...$values);
    }

    public function rand(int $min, int $max): int
    {
        if ($this->randQueue === []) {
            return mt_rand($min, $max);
        }
        $value = array_shift($this->randQueue);
        if ($value < $min || $value > $max) {
            throw new \LogicException("Queued rand value {$value} is outside bga_rand({$min}, {$max})");
        }

        return $value;
    }

    /** @return list<int> queued values not used yet */
    public function unusedRand(): array
    {
        return $this->randQueue;
    }

    /**
     * One simulated BGA request. `$playerId` null: no player is logged in
     * (table creation).
     */
    private function request(string $label, ?int $playerId, callable $work): void
    {
        $this->resetStatics();
        $this->currentPlayerId = $playerId;
        $this->pending         = [];
        $this->flushed         = [];
        $this->transitions     = [];

        Db::conn()->begin_transaction();
        try {
            if ($this->requestSeed !== null) {
                $move = (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 3');
                mt_srand(crc32("{$this->requestSeed}/{$move}/{$label}"));
            }
            $class      = $this->gameNamespace . '\\Game';
            $this->game = new $class();
            $work($this->game);
            if ($this->beforeFlush !== null) {
                $this->pending = ($this->beforeFlush)($this->game, $this->pending);
            }
            $this->trace($label, $playerId, null);
            $this->flushNotifications();
            Db::conn()->commit();
            $this->lastNotifications = $this->flushed;
            if ($this->keepNotifications) {
                array_push($this->notifications, ...$this->flushed);
            }
        } catch (\Throwable $e) {
            Db::conn()->rollback();
            $this->trace($label, $playerId, $e);
            $this->pending = [];
            throw $e;
        } finally {
            $this->currentPlayerId = null;
        }

        if ($this->afterNotifications !== null) {
            ($this->afterNotifications)($label, $this->lastNotifications);
        }
        if ($this->afterRequest !== null) {
            ($this->afterRequest)($label);
        }
    }

    /**
     * One block per request, on STDERR. `HARNESS_TRACE=0` turns it off; the
     * last {@see $traceKept} blocks are kept either way.
     */
    private function trace(string $label, ?int $playerId, ?\Throwable $error): void
    {
        $print = getenv('HARNESS_TRACE') !== '0';
        if (!$print && $this->traceKept === 0) {
            return;
        }
        $out = sprintf("\n── %s%s\n", $label, $playerId === null ? '' : " (player {$playerId})");
        $out .= '   states: ' . ($this->transitions === [] ? '(none)' : implode(' → ', array_map([$this, 'stateName'], $this->transitions))) . "\n";
        foreach ([...$this->flushed, ...$this->pending] as $n) {
            $to   = $n['player'] === null ? '' : " → {$n['player']}";
            $out .= sprintf("   notif %s%s: %s\n", $n['type'], $to, mb_strimwidth(str_replace("\n", ' ', $n['log']), 0, 90, '…'));
        }
        if ($error !== null) {
            $out .= '   ROLLED BACK: ' . $error::class . ': ' . $error->getMessage() . "\n";
        }
        if ($this->traceKept > 0) {
            $this->recentTrace[] = $out;
            $this->recentTrace   = array_slice($this->recentTrace, -$this->traceKept);
        }
        if ($print) {
            fwrite(STDERR, $out);
        }
    }

    private function stateName(int $id): string
    {
        if ($id === 99) {
            return 'gameEnd (99)';
        }
        $state = $this->game?->gamestate->stateFor($id);

        return match (true) {
            $state === null               => (string) $id,
            $state instanceof LegacyState => "{$state->name} ({$id})",
            default                       => (new \ReflectionClass($state))->getShortName() . " ({$id})",
        };
    }

    /**
     * Every static property declared in the game's namespace back to its
     * default: on BGA they die with the request. A typed static without a
     * default (the Game instance) is left for the constructor to set. A
     * pinned one ({@see pinStatic()}) gets its pinned value instead.
     */
    private function resetStatics(): void
    {
        $prefix = $this->gameNamespace . '\\';
        foreach (get_declared_classes() as $class) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }
            $ref = new \ReflectionClass($class);
            foreach ($ref->getProperties(\ReflectionProperty::IS_STATIC) as $prop) {
                if ($prop->getDeclaringClass()->getName() === $class && $prop->hasDefaultValue()) {
                    $prop->setValue(null, $prop->getDefaultValue());
                }
            }
        }
        foreach ($this->pinnedStatics as $class => $values) {
            foreach ($values as $property => $value) {
                (new \ReflectionProperty($class, $property))->setValue(null, $value);
            }
        }
    }

    // ── What the fake framework calls back ───────────────────────────────────

    public function currentPlayerId(): int
    {
        return $this->currentPlayerId ?? throw new SystemException('Not logged: no player is logged in for this request');
    }

    public function currentPlayerIdOrNull(): ?int
    {
        return $this->currentPlayerId;
    }

    /** The Game of the request that is running. */
    public function game(): Table
    {
        return $this->game ?? throw new \LogicException('No request is running');
    }

    public function recordNotification(?int $playerId, string $type, string|NotificationMessage $message, array $args): void
    {
        if ($message instanceof NotificationMessage) {
            $args    = $message->args + $args;
            $message = $message->message;
        }
        $this->pending[] = ['player' => $playerId, 'type' => $type, 'log' => $message, 'args' => $args];
    }

    public function recordTransition(int $stateId): void
    {
        $this->transitions[] = $stateId;
        if ($this->onEnterState !== null) {
            ($this->onEnterState)($stateId);
        }
    }

    /**
     * One `gamelog` packet per recipient, as on Studio. Each notification
     * carries a `uid`, as on Studio. A private one also carries `synchro`,
     * how many public ones were sent before it: BGA's client slots it back
     * among them by that.
     */
    private function flushNotifications(): void
    {
        $moveId = (int) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 3');
        $byRecipient = [];
        $public      = 0;
        foreach ($this->pending as $n) {
            $notif = ['uid' => uniqid(), 'type' => $n['type'], 'log' => $n['log'], 'args' => $n['args']]
                + array_diff_key($n, ['player' => true, 'type' => true, 'log' => true, 'args' => true]);
            if ($n['player'] === null) {
                $public++;
            } else {
                $notif['synchro'] = $public;
            }
            $byRecipient[$n['player'] ?? 0][] = $notif;
        }
        foreach ($byRecipient as $player => $packet) {
            Db::query(sprintf(
                'INSERT INTO `gamelog` (`gamelog_move_id`, `gamelog_private`, `gamelog_time`, `gamelog_player`, `gamelog_current_player`, `gamelog_notification`) VALUES (%d, %d, NOW(), %s, %s, %s)',
                $moveId,
                $player === 0 ? 0 : 1,
                $player === 0 ? 'NULL' : (string) $player,
                $this->currentPlayerId === null ? 'NULL' : (string) $this->currentPlayerId,
                Db::quote(json_encode($packet)),
            ));
            Db::query(sprintf(
                'INSERT INTO `harness_sent` (`gamelog_packet_id`, `gamelog_move_id`, `gamelog_private`, `gamelog_time`, `gamelog_player`, `gamelog_notification`)
                 SELECT `gamelog_packet_id`, `gamelog_move_id`, `gamelog_private`, `gamelog_time`, `gamelog_player`, `gamelog_notification` FROM `gamelog` WHERE `gamelog_packet_id` = %d',
                Db::lastId(),
            ));
        }
        array_push($this->flushed, ...$this->pending);
        $this->pending = [];
    }

    /**
     * Writes the pending notifications now, mid-request: the game's `sendNotifications()`
     * (an undo log uses it so it can delete the packets it just sent). They
     * still count among the request's notifications.
     */
    public function sendPendingNotifications(): void
    {
        if ($this->beforeFlush !== null && $this->game !== null) {
            $this->pending = ($this->beforeFlush)($this->game, $this->pending);
        }
        $this->flushNotifications();
    }

    public function gameinfos(): array
    {
        return $this->gameinfos ??= Jsonc::game($this->gameDir, 'gameinfos');
    }

    public function statId(string $kind, string $name): int
    {
        $this->stats ??= Jsonc::game($this->gameDir, 'stats');

        return (int) ($this->stats[$kind][$name]['id'] ?? throw new SystemException("Unknown {$kind} stat {$name}"));
    }

    public function userPreference(int $playerId, int $prefId): ?int
    {
        // ASSUMPTION: a player who never chose has the preference's default (gamepreferences), as the page shows it
        $default = Jsonc::game($this->gameDir, 'gamepreferences')[(string) $prefId]['default'] ?? null;

        return $this->userPreferences[$playerId][$prefId] ?? ($default === null ? null : (int) $default);
    }

    /** @return list<string> a state's actions, as BGA sends them to the client */
    public static function possibleActions(GameState $state): array
    {
        if ($state instanceof LegacyState) {
            return $state->possibleActions;
        }
        $methods = array_map(fn(\ReflectionMethod $method) => $method->name, (new \ReflectionClass($state))->getMethods());

        return array_values(array_filter($methods, fn(string $method) => self::isPossibleAction($state, $method)));
    }

    /** A `#[PossibleAction]` of a state class, or in a legacy state's `possibleactions`. */
    public static function isPossibleAction(GameState $state, string $method): bool
    {
        if ($state instanceof LegacyState) {
            return in_array($method, $state->possibleActions, true);
        }

        return method_exists($state, $method)
            && (new \ReflectionMethod($state, $method))->getAttributes(PossibleAction::class) !== [];
    }

    /**
     * Calls `$method` with its parameters filled by name: `activePlayerId`
     * and `currentPlayerId` from the table, the rest from `$provided`
     * (converted to the declared type), then defaults. A state's `$args` is
     * what its `getArgs()` returns, never the request's parameters, as on BGA.
     *
     * @param array<string, mixed> $provided
     * @param ?array               $stateArgs that result, when the caller has it already
     */
    public function invoke(object $target, string $method, array $provided, ?array $stateArgs = null): mixed
    {
        $ref  = new \ReflectionMethod($target, $method);
        $args = [];
        foreach ($ref->getParameters() as $param) {
            $name = $param->getName();
            if ($name !== 'args' && array_key_exists($name, $provided)) {
                $args[] = $this->convert($param, $provided[$name]);
            } elseif ($name === 'activePlayerId') {
                $args[] = (int) $this->game->getActivePlayerId();
            } elseif ($name === 'currentPlayerId') {
                $args[] = $this->currentPlayerId();
            } elseif ($name === 'args') {
                // A private state's getArgs() takes the acting player as `$playerId`
                $args[] = $stateArgs ?? ($method !== 'getArgs' && method_exists($target, 'getArgs')
                    ? $this->invoke($target, 'getArgs', $this->currentPlayerId === null ? [] : ['playerId' => $this->currentPlayerId])
                    : $provided);
            } elseif ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
            } elseif ($param->allowsNull()) {
                $args[] = null;
            } else {
                throw new SystemException("Missing argument {$name} for {$method}");
            }
        }

        return $ref->invokeArgs($target, $args);
    }

    /** A request argument, arriving as a string, to the parameter's declared type. */
    private function convert(\ReflectionParameter $param, mixed $value): mixed
    {
        $type = $param->getType();
        if (!$type instanceof \ReflectionNamedType || !is_string($value)) {
            return $value;
        }
        if ($value === '' && $type->allowsNull()) {
            return null;
        }

        return match ($type->getName()) {
            'int'    => preg_match('/^-?\d+$/', $value) === 1
                ? (int) $value
                : throw new SystemException("{$param->getName()}: not an int: {$value}"),
            'bool'   => in_array($value, ['true', '1'], true),
            'string' => $this->checkString($param, $value),
            'array'  => $this->convertArray($param, $value),
            default  => $value,
        };
    }

    private function checkString(\ReflectionParameter $param, string $value): string
    {
        $attr = $param->getAttributes(StringParam::class)[0] ?? null;
        $enum = $attr?->newInstance()->enum;
        if ($enum !== null && !in_array($value, $enum, true)) {
            throw new SystemException("{$param->getName()}: {$value} is not one of " . implode(', ', $enum));
        }

        return $value;
    }

    private function convertArray(\ReflectionParameter $param, string $value): array
    {
        if ($param->getAttributes(IntArrayParam::class) !== []) {
            return $value === '' ? [] : array_map('intval', explode(',', $value));
        }
        if ($param->getAttributes(JsonParam::class) !== []) {
            return json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        }
        throw new SystemException("{$param->getName()}: an array parameter needs #[IntArrayParam] or #[JsonParam]");
    }

    // ── What tests read ──────────────────────────────────────────────────────

    /** @return list<array{player: ?int, type: string, log: string, args: array}> every committed notification */
    public function notifications(): array
    {
        if (!$this->keepNotifications) {
            throw new \LogicException('notifications() with $keepNotifications off');
        }

        return $this->notifications;
    }

    /** @return list<string> the last {@see $traceKept} requests' trace blocks, oldest first */
    public function recentTrace(): array
    {
        return $this->recentTrace;
    }

    /** @return list<int> the state ids entered by the last request, in order */
    public function transitions(): array
    {
        return $this->transitions;
    }

    public function stateId(): int
    {
        return (int) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 1');
    }

    public function activePlayerId(): int
    {
        return (int) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2');
    }

    /**
     * What a player's browser gets on (re)loading the table: the game's
     * `getAllDatas()` for them and the current state's args ({@see argsFor()}),
     * both through JSON as BGA sends them, so a value JSON cannot carry fails here.
     *
     * `private`: the player's private state ({id, args}) while they are active in one, else null.
     *
     * `$around` runs the page's computation inside the same rolled-back read, to watch what it does.
     *
     * @param ?\Closure(\Closure(): array): array $around
     * @return array{gamedatas: array, args: ?array, private: ?array}
     */
    public function loadPage(int $playerId, ?\Closure $around = null): array
    {
        $load = function (Table $game) use ($playerId): array {
            $state = $game->gamestate->getCurrentMainState();

            $args = $state !== null && ($state->type !== StateType::GAME || $state instanceof LegacyState) && method_exists($state, 'getArgs') ? $this->invoke($state, 'getArgs', []) : null;

            return [
                // Protected on the game, as the framework allows: BGA calls it from inside.
                'gamedatas' => (new \ReflectionMethod($game, 'getAllDatas'))->invoke($game, $playerId),
                'args'      => self::argsFor($args, $playerId, $game->gamestate->isPlayerActive($playerId)),
                'private'   => $game->gamestate->isMultiactiveState() && $game->gamestate->isPlayerActive($playerId) && $game->gamestate->getPrivateState($playerId) !== null
                    ? ['id' => (int) $game->gamestate->getPrivateState($playerId), 'args' => $game->gamestate->privateArgs($playerId)]
                    : null,
            ];
        };
        $page = $this->read(fn(Table $game) => $around === null ? $load($game) : $around(fn() => $load($game)), $playerId);

        $page = json_decode(json_encode($page, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        if ($this->afterPageLoad !== null) {
            ($this->afterPageLoad)($playerId, $page);
        }

        return $page;
    }

    /**
     * State args as one player's client gets them: `_private` holds only
     * that player's part, by their id or, when they are active, `active`.
     */
    public static function argsFor(?array $args, int $playerId, bool $isActive): ?array
    {
        if ($args !== null && isset($args['_private'])) {
            $args['_private'] = $args['_private'][$playerId] ?? ($isActive ? $args['_private']['active'] ?? null : null);
            if ($args['_private'] === null) {
                unset($args['_private']);
            }
        }

        return $args;
    }

    /**
     * Reads game state through the game's own code, inside a request of its
     * own that is rolled back afterwards: nothing it does can leak into the
     * next action.
     */
    public function read(callable $fn, ?int $playerId = null): mixed
    {
        $result = null;
        $this->resetStatics();
        $this->currentPlayerId = $playerId;
        Db::conn()->begin_transaction();
        try {
            $class      = $this->gameNamespace . '\\Game';
            $this->game = new $class();
            $result     = $fn($this->game);
        } finally {
            Db::conn()->rollback();
            $this->pending         = [];
            $this->currentPlayerId = null;
        }

        return $result;
    }
}
