<?php
declare(strict_types=1);

namespace BgaTools\Update;

use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Secrets;
use BgaTools\Tests\Game\Checks\Validate;
use BgaTools\Tests\Game\Checks\Watch;
use BgaTools\Tests\Game\RandomPlayer;
use BgaTools\Tests\Game\RandomPlayTest;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\ExpectationFailedException;

/** A parked table brought to today's code: upgraded, looked at, and played on. */
final class Resume
{
    private const MOVES = 40;

    private const MOVES_OF_A_GAME = 3000;

    private const MOVES_SHOWN = 10;

    /**
     * The only thing wrong with a parked table that is left as it is: the old code queued a draw for a dead Bart Cassidy,
     * and today's code passes over that atom when it comes up.
     */
    private const KNOWN = '/^P5: eliminated player \d+ still has triggerAbility to come$/';

    private Harness $h;

    /** @var list<string> */
    private array $known = [];

    /** @var list<string> what the report says besides passing */
    private array $notes = [];

    /** @var list<string> */
    private array $moves = [];

    private string $step = 'loading';

    private function __construct(private readonly string $root, private readonly string $name, private readonly string $schema)
    {
    }

    /** @return bool false: a check failed */
    public static function one(string $root, string $name, string $schema, bool $toEnd): bool
    {
        $resume = new self($root, $name, $schema);
        // With `exception_on_warning`, which production is due, a warning fails the action: here it fails the table
        $warnings = [];
        set_error_handler(function (int $level, string $message, string $file, int $line) use (&$warnings, $root): bool {
            if ((error_reporting() & $level) !== 0 && ($level & (E_DEPRECATED | E_USER_DEPRECATED)) === 0) {
                $warnings["warning: {$message} at " . str_replace("{$root}/", '', $file) . ":{$line}"] = true;
            }

            return true;
        });
        try {
            $summary = $resume->run($toEnd);
            echo implode("\n    ", [$warnings === [] ? $summary : "FAILED, {$summary}", ...$resume->notes, ...array_keys($warnings)]);

            return $warnings === [];
        } catch (\Throwable $e) {
            echo implode("\n    ", ["FAILED, {$resume->step}", ...explode("\n", self::what($e)), ...$resume->notes, ...array_keys($warnings)]);
            if ($resume->moves !== []) {
                echo "\n    last moves:\n      " . implode("\n      ", array_slice($resume->moves, -self::MOVES_SHOWN));
            }

            return false;
        } finally {
            if (isset($resume->h)) {
                $resume->h->dropTable();
            }
        }
    }

    private function run(bool $toEnd): string
    {
        $side = Park::side($this->name);
        $old = $this->oldPage();
        $expected = $this->columnsOfANewTable($side['players'], $side['options']);

        $this->h = new Harness($this->root, 'Bga\\Games\\Bang', 'prod', $this->schema);
        Dump::load(Park::dump($this->name), $this->schema);
        $this->h->attachTable();
        $this->h->keepNotifications = false;
        $this->h->requestSeed = $side['seed'];

        $this->upgrade();
        $this->step = 'the schema';
        $this->compareColumns($expected, $this->columns());

        $this->step = 'Validate before any move';
        $failures = Validate::failures($this->h);
        $this->known = array_values(preg_grep(self::KNOWN, $failures));
        foreach ($this->known as $line) {
            $this->notes[] = "known: {$line}";
        }
        Assert::assertSame([], array_values(array_diff($failures, $this->known)));

        $this->step = 'the pages';
        $this->loadEveryPage($side['players']);
        $this->step = 'the state';
        $this->compareState($old);

        $saved = $this->h->saveTable();
        $this->hook();
        $this->step = 'the first request, as the old page sends it';
        $this->sendAsTheOldPage($old['move']);
        $this->step = 'playing on';
        $bot = new RandomPlayer($side['seed']);
        $this->play($bot, $toEnd ? self::MOVES_OF_A_GAME : self::MOVES);
        $ended = $this->h->stateId() === \ST_GAME_END;
        $played = count($this->moves);
        if ($toEnd) {
            Assert::assertTrue($ended, 'the game does not end');
        }
        if ($ended) {
            $this->step = 'the end of the game';
            self::checkResult();
        }

        $this->step = 'the active player quits';
        $this->quit($saved, $old['active'][0], $old['state'], $side['seed']);

        return "{$old['name']}, {$played} moves" . ($ended ? ' to the end' : '');
    }

    /** @return array{state: int, name: string, active: list<int>, move: array} from the old code, in a process of its own */
    private function oldPage(): array
    {
        $this->step = 'the old page';
        $into = tempnam(sys_get_temp_dir(), 'bang-update');
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/update.php', '--first-move', $this->name, $this->schema, $into],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
        );
        $output = stream_get_contents($pipes[1]);
        $status = proc_close($process);
        $page = json_decode((string) file_get_contents($into), true);
        unlink($into);
        if ($status !== 0 || $page === null) {
            throw new \RuntimeException("The old code failed: {$output}");
        }

        return $page;
    }

    private function upgrade(): void
    {
        $upgrade = fn($game) => $game->upgradeTableDb(OldTree::VERSION);
        $this->step = 'upgradeTableDb';
        $this->h->arrange($upgrade);
        DbState::forgetSchema();

        $this->step = 'upgradeTableDb a second time';
        $columns = $this->columns();
        $rows = DbState::capture();
        $this->h->arrange($upgrade);
        DbState::forgetSchema();
        Assert::assertSame($columns, $this->columns());
        Assert::assertSame([], DbState::diff($rows, DbState::capture()));
    }

    /** @return array<string, array{type: string, default: ?string}> `table.column` => what it is, of the current schema */
    private function columns(): array
    {
        $columns = [];
        foreach (Db::rows('SELECT `TABLE_NAME` AS `t`, `COLUMN_NAME` AS `c`, `COLUMN_TYPE` AS `type`, `IS_NULLABLE` AS `nullable`,
            `COLUMN_KEY` AS `key`, `EXTRA` AS `extra`, `COLUMN_DEFAULT` AS `default`
            FROM information_schema.`COLUMNS` WHERE `TABLE_SCHEMA` = DATABASE() ORDER BY `TABLE_NAME`, `COLUMN_NAME`') as $row) {
            $columns["{$row['t']}.{$row['c']}"] = [
                'type' => trim("{$row['type']} nullable={$row['nullable']} {$row['key']} {$row['extra']}"),
                'default' => $row['default'],
            ];
        }

        return $columns;
    }

    private function columnsOfANewTable(array $players, array $options): array
    {
        $this->step = 'a table of today';
        $h = new Harness($this->root, 'Bga\\Games\\Bang', 'prod', "{$this->schema}_new");
        $h->createTable($players, $options);
        $columns = $this->columns();
        $h->dropTable();
        $h->release();

        return $columns;
    }

    private function compareColumns(array $expected, array $actual): void
    {
        $wrong = [];
        foreach ($expected + $actual as $column => $either) {
            if (!isset($actual[$column])) {
                $wrong[] = "{$column} is missing from the upgraded table";
            } elseif (!isset($expected[$column])) {
                $this->notes[] = "{$column} is in the old table only";
            } elseif ($actual[$column]['type'] !== $either['type']) {
                $wrong[] = "{$column} is {$actual[$column]['type']}, not {$either['type']}";
            }
        }
        // Different defaults are how it is: five `player` columns got one, and no code relies on it for an old row
        Assert::assertSame([], $wrong);
    }

    private function loadEveryPage(array $players): void
    {
        foreach ([Secrets::SPECTATOR, ...$players] as $viewer) {
            $page = $this->loadPageWritingNothing($viewer);
            Assert::assertSame([], Secrets::of($this->h)->inPage($viewer, $page), "Secrets in the page of {$viewer}");
        }
    }

    private function loadPageWritingNothing(int $playerId): array
    {
        $writes = [];
        $page = $this->h->loadPage($playerId, function (\Closure $load) use (&$writes): array {
            $before = DbState::capture(['gamelog']);
            $page = $load();
            $writes = DbState::diff($before, DbState::capture(['gamelog']));

            return $page;
        });
        Assert::assertSame([], $writes, 'a page load wrote to the database');

        return $page;
    }

    private function compareState(array $old): void
    {
        [$name, $active] = $this->h->read(fn($game) => [
            $game->gamestate->getCurrentMainState()->name,
            array_map('intval', $game->gamestate->getActivePlayerList()),
        ]);
        Assert::assertSame([$old['state'], $old['name'], $old['active']], [$this->h->stateId(), $name, $active]);
    }

    /** The checks of every request. Set anew after a restore: the secrets' watch remembers the table. */
    private function hook(): void
    {
        Watch::over($this->h);
        $this->h->afterRequest = function (string $label): void {
            Assert::assertSame([], array_values(array_diff(Validate::failures($this->h), $this->known)), "Validate after {$label}");
        };
        // The bot's own watch for secrets told, borrowed as it is
        (new \ReflectionMethod(RandomPlayTest::class, 'watchSecrets'))->invoke(new RandomPlayTest('update'), $this->h);
    }

    private function sendAsTheOldPage(array $move): void
    {
        $this->moves[] = $line = self::line($this->h->stateId(), $move);
        try {
            $this->h->act($move['player'], $move['action'], $move['args']);
        } catch (\BgaVisibleSystemException $e) {
            // What the Stack throws is a broken table, not a refusal
            if (str_contains($e->getMessage(), 'Stack')) {
                throw $e;
            }
            $this->notes[] = "refused: {$line}: {$e->getMessage()}";
        }
    }

    private function play(RandomPlayer $bot, int $limit): void
    {
        for ($i = 0; $i < $limit && $this->h->stateId() !== \ST_GAME_END; $i++) {
            $this->playOneMove($bot);
        }
    }

    private function playOneMove(RandomPlayer $bot): void
    {
        $stateId = $this->h->stateId();
        $active = $this->h->read(fn($game) => array_map('intval', $game->gamestate->getActivePlayerList()));
        $quitters = array_map('intval', Db::column('SELECT `player_id` FROM `player` WHERE `player_zombie` = 1'));
        $quitter = array_values(array_intersect($active, $quitters))[0] ?? null;

        if ($quitter !== null && !in_array($stateId, self::statesNobodyCanQuit(), true)) {
            $this->moves[] = $line = "{$quitter} [{$stateId}] zombie";
            $this->h->zombie($quitter);
        } else {
            $move = $bot->next($stateId, $active, $this->loadPageWritingNothing(...));
            $this->moves[] = $line = self::line($stateId, $move);
            $sent = $this->h->act($move['player'], $move['action'], $move['args']);
            Assert::assertTrue(
                $sent !== [] || $this->h->transitions() !== [] || $move['action'] === 'actAgreedToDisclaimer',
                "{$line}: no notification and no state change",
            );
        }
        $this->checkAfter($line);
    }

    private function checkAfter(string $line): void
    {
        if ($this->h->stateId() === \ST_GAME_END) {
            return;
        }
        [$progression, $isGameState, $active] = $this->h->read(fn($game) => [
            $game->getGameProgression(),
            $game->gamestate->getCurrentMainState()->type->value === 'game',
            $game->gamestate->getActivePlayerList(),
        ]);
        Assert::assertTrue($progression >= 0 && $progression <= 100, "{$line}: game progression is {$progression}");
        Assert::assertFalse($isGameState, "{$line}: the table rests in a GAME state");
        Assert::assertNotSame([], $active, "{$line}: nobody is to move");
    }

    /** BGA ranks by score, and the role statistic of an old table has its row from setup. */
    private static function checkResult(): void
    {
        $players = Db::rows('SELECT * FROM `player` ORDER BY `player_id`');
        $living = array_values(array_map(
            fn(array $p) => (int) $p['player_role'],
            array_filter($players, fn(array $p) => (int) $p['player_eliminated'] === 0 && (int) $p['player_hp'] > 0),
        ));
        $winners = match (true) {
            in_array(\SHERIFF, $living, true) => [\SHERIFF, \DEPUTY],
            $living === [\RENEGADE] => [\RENEGADE],
            default => [\OUTLAW],
        };
        $roleStat = Harness::current()->statId('player', 'role');
        foreach ($players as $player) {
            $id = (int) $player['player_id'];
            $role = (int) $player['player_role'];
            Assert::assertSame((int) in_array($role, $winners, true), (int) $player['player_score'], "score of player {$id}, role {$role}");
            $stats = Db::column("SELECT `stats_value` FROM `stats` WHERE `stats_type` = {$roleStat} AND `stats_player_id` = {$id}");
            Assert::assertSame([$role], array_map('intval', $stats), "role statistic of player {$id}");
        }
    }

    private function quit(array $saved, int $playerId, int $stateId, int $seed): void
    {
        if (in_array($stateId, self::statesNobodyCanQuit(), true)) {
            $this->notes[] = 'quitting not tried: a known bug in this state (RandomPlayTest::NO_ZOMBIE)';

            return;
        }
        $this->h->restoreTable($saved, $seed);
        $this->hook();
        $this->moves = ["{$playerId} [{$stateId}] quits"];
        $this->h->zombie($playerId);
        $this->checkAfter($this->moves[0]);
        $this->play(new RandomPlayer($seed), self::MOVES);
    }

    /** The bot's list of known bugs: once it is gone, quitting is tried everywhere. @return list<int> */
    private static function statesNobodyCanQuit(): array
    {
        return (new \ReflectionClass(RandomPlayTest::class))->getConstant('NO_ZOMBIE') ?: [];
    }

    private static function line(int $stateId, array $move): string
    {
        return sprintf('%d [%d] %s %s', $move['player'], $stateId, $move['action'], json_encode($move['args']));
    }

    private static function what(\Throwable $e): string
    {
        return match (true) {
            $e instanceof ExpectationFailedException => trim($e->getMessage() . "\n" . $e->getComparisonFailure()?->getDiff()),
            default => $e::class . ": {$e->getMessage()} ({$e->getFile()}:{$e->getLine()})",
        };
    }
}
