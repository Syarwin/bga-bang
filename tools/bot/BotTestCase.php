<?php
declare(strict_types=1);

namespace BgaTools\Bot;

use Bga\GameFramework\StateType;
use Bga\GameFramework\Table;
use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use BgaTools\Harness\Harness;
use Botfarm\Kit\FailureReport;
use Botfarm\Kit\FarmCases;
use Botfarm\Kit\FarmResults;
use Botfarm\Kit\MemoryHygiene;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;

/**
 * Whole games of random moves, one per seed and kind of game. The game's
 * `RandomPlayTest` extends it and says what games there are; this class holds
 * no game code, so it can be copied whole from kw-boilerplate.
 *
 * After every move, besides the harness's own hooks (`Validate`, `Payloads`):
 * - no exception;
 * - the move sent a notification or changed state;
 * - the page it was picked from wrote nothing to the database;
 * - the table does not rest in a GAME state, and somebody is to move;
 * - the progression stays within 0 to 100, and is 100 at the end;
 * and the game ends within {@see maxMoves()}.
 *
 * In some games ({@see Share}):
 * - `BOT_QUIT`: a player quits at some move, and the state's `zombie()` plays for them from then on;
 * - `BOT_CANT_LOSE`: nobody can lose early, where the game has a seam for it ({@see cantLoseSeam()});
 * - `BOT_BRANCH`: the bot climbs to {@see branchRound()} without losing, then plays
 *   the rest {@see BRANCHES} times from there: one climb pays for several late games.
 *
 * Not in `composer test` (group `bot`). `BOT_SEEDS` picks the seeds (`7`, `1-20`,
 * `3,9`; default `1`). A seed replays the same game on the same code.
 */
abstract class BotTestCase extends TestCase
{
    use FarmCases;

    public const BRANCHES = 3;

    /** What a failure shows: the last ones. Its file has every move. */
    private const MOVES_SHOWN     = 20;
    private const REQUESTS_TRACED = 10;

    /** Half the quits fall in the first moves, so that the setup states see some. */
    private const QUIT_EARLY_BEFORE = 10;

    protected Harness $h;

    private string $name = '';
    /** @var array<string, mixed> {@see fields()} => this game's values */
    protected array $game = [];
    /** The game's seed, for what {@see options()} picks by it. */
    protected int $seed = 0;
    /** @var list<int> */
    private array $seats = [];

    /** @var list<string> every move so far, the failing one included; a branch's begin with its climb's */
    private array $moves = [];
    /** The args the last move was picked from, as its player got them. */
    private ?array $lastArgs = null;
    private bool $stuck = false;

    /** @var ?array{player: int, after: int} who quits this game, and after how many moves */
    private ?array $quit = null;
    /** The player who quit, once they have. */
    private ?int $zombie = null;
    private bool $cantLose = false;
    /** @var ?array{round: int, index: ?int} the branch now played, a null index while climbing; null in a game not branched */
    private ?array $branch = null;
    /** How many of {@see $moves} are the climb's, once the branches begin. */
    private ?int $branchedAt = null;
    /** What {@see arrangeTable()} did. */
    private ?string $arranged = null;

    /** @var list<array<string, mixed>> on the farm, this game's lines so far: the kit takes one result per game */
    private array $farmEntries = [];
    private int $startedAt = 0;

    // ── The game's part ──────────────────────────────────────────────────────

    /** @return list<string> what tells one kind of game from another, the seed aside; the log's keys: `['players', 'variant']` */
    abstract protected static function fields(): array;

    /**
     * The games of one seed. `botfarm-kit list` calls this without the test
     * bootstrap: `require_once` a constants file it needs.
     *
     * @return iterable<string, list<scalar|null>> name, unique and the same on every computer => its {@see fields()}
     */
    abstract protected static function gamesOf(int $seed): iterable;

    /** With the game's checks hooked in; `PlaysTheGame` has it. */
    abstract protected function newHarness(): Harness;

    /**
     * @param array<string, mixed> $game
     * @return list<int> player ids in table order
     */
    abstract protected function seats(array $game): array;

    abstract protected function newBot(int $seed): Bot;

    /**
     * A safety stop, far beyond the longest real game.
     *
     * @param array<string, mixed> $game
     */
    abstract protected function maxMoves(array $game): int;

    /**
     * How far the game got (its round, or whatever else only grows; null before
     * the first), and once it has ended, why. Runs inside `Harness::read()`.
     *
     * @return array{round: ?int, end: ?string}
     */
    abstract protected function reached(Table $game, bool $ended): array;

    /**
     * @param array<string, mixed> $game
     * @return array<int, int> table option => value, over the defaults
     */
    protected function options(array $game): array
    {
        return [];
    }

    /**
     * A rare situation worth forcing, right after setup and through `$this->h->arrange()`:
     * a pattern that random deals seldom give (bga-bombbusters' `StackedHands`). Not
     * single cards: a random card put on a shuffled deck leaves it a shuffled deck.
     *
     * @param array<string, mixed> $game
     * @return ?string what was forced, for the log; null when nothing was
     */
    protected function arrangeTable(array $game, Randomizer $random): ?string
    {
        return null;
    }

    /**
     * The static of the game's that, when true, keeps players from losing early
     * (`[Player::class, 'cannotDie']`). Null: this game has none, and `BOT_CANT_LOSE` does nothing.
     *
     * @return ?array{class-string, string}
     */
    protected function cantLoseSeam(): ?array
    {
        return null;
    }

    /**
     * Where to branch, on {@see reached()}'s scale: about the middle. Null: never.
     *
     * @param array<string, mixed> $game
     */
    protected function branchRound(array $game): ?int
    {
        return null;
    }

    /**
     * The latest move a player quits after: about a game's length. Null: nobody quits.
     *
     * @param array<string, mixed> $game
     */
    protected function quitLatest(array $game): ?int
    {
        return null;
    }

    /**
     * More of the game for its log line; `cards` (card => 1 when it was used, else 0) feeds the coverage report.
     *
     * @return array<string, mixed>
     */
    protected function logged(): array
    {
        return [];
    }

    /** Whether this action may send nothing and change no state. */
    protected function isSilent(string $action): bool
    {
        return false;
    }

    /** What the game's progression reads once it has ended; null when the game leaves that to BGA. */
    protected function finalProgression(): ?int
    {
        return 100;
    }

    /** Whether a player who quit still moves like the others in this state: for one whose `zombie()` is known to fail. */
    protected function quitterStillPlays(int $stateId): bool
    {
        return false;
    }

    // ── The games ────────────────────────────────────────────────────────────

    /** @return iterable<string, list<mixed>> the seed, then the game's fields */
    public static function games(): iterable
    {
        // On the farm, the batch it was handed; otherwise every seed of BOT_SEEDS
        return self::farmCases(static fn() => self::gamesFromSeeds());
    }

    /** @return \Generator<string, list<mixed>> */
    private static function gamesFromSeeds(): \Generator
    {
        Share::checkAll();
        foreach (BotRuns::parseSeeds(getenv('BOT_SEEDS') ?: '1') as $seed) {
            foreach (static::gamesOf($seed) as $name => $values) {
                yield "{$name}, seed {$seed}" => [$seed, ...$values];
            }
        }
    }

    #[Group('bot')]
    #[DataProvider('games')]
    public function testARandomGameEndsClean(int $seed, mixed ...$values): void
    {
        MemoryHygiene::startGame();
        $this->startedAt = hrtime(true);
        $this->name      = (string) $this->dataName();
        $this->game      = array_combine(static::fields(), $values);
        $this->seed      = $seed;
        $this->seats     = $this->seats($this->game);

        $shown = $failure = null;
        try {
            $this->play();
        } catch (SkippedTest $e) {
            $this->letGo();
            throw $e;
        } catch (\Throwable $e) {
            $text    = $this->failureText($e);
            $failure = $this->structuredFailure($e, $text);
            $file    = $this->record($text);
            $shown   = sprintf("%s\n\nLast moves:\n%s\n\nDetails: %s", $this->what($e), implode("\n", array_slice($this->moves, -self::MOVES_SHOWN)), $file);
            unset($e);
        }
        $this->letGo();
        $this->sendToFarm($failure);
        if ($shown !== null) {
            $this->fail($shown);
        }
    }

    private function play(): void
    {
        $this->h            = $this->newHarness();
        $this->h->traceKept = self::REQUESTS_TRACED;
        // Tens of MB in a long game, and every game here is set up once
        $this->h->keepNotifications = false;
        $this->h->cacheSetups       = false;

        $this->h->createTable($this->seats, $this->options($this->game), $this->seed);
        $this->arranged = $this->arrangeTable($this->game, Share::random('arrange', $this->seed, $this->game));
        $this->quit     = $this->quitPlan();

        $round = $this->branchRound($this->game);
        if ($round !== null && Share::picks('BOT_BRANCH', $this->seed, $this->game)) {
            $this->climbAndBranch($round);

            return;
        }
        $this->cantLose($this->cantLoseSeam() !== null && Share::picks('BOT_CANT_LOSE', $this->seed, $this->game));
        $this->playOn($this->newBot($this->seed));
        $this->record(null);
    }

    /** A climb that ends the game early is logged as it ended. */
    private function climbAndBranch(int $round): void
    {
        $this->branch = ['round' => $round, 'index' => null];
        $this->cantLose($this->cantLoseSeam() !== null);
        $this->playOn($this->newBot($this->seed), $round);
        if ($this->ended()) {
            $this->record(null);

            return;
        }

        $saved            = $this->h->saveTable();
        $climb            = $this->moves;
        $zombie           = $this->zombie;
        $this->branchedAt = count($climb);
        $this->cantLose(false);
        for ($index = 1; $index <= self::BRANCHES; $index++) {
            $seed = crc32("branch {$index} of " . json_encode([$this->seed, array_values($this->game)], JSON_THROW_ON_ERROR));
            $this->h->restoreTable($saved, $seed);
            $this->moves  = $climb;
            $this->zombie = $zombie;
            $this->branch = ['round' => $round, 'index' => $index];
            $this->playOn($this->newBot($seed));
            $this->record(null);
        }
    }

    private function cantLose(bool $on): void
    {
        $this->cantLose = $on;
        $seam           = $this->cantLoseSeam();
        if ($seam !== null) {
            $this->h->pinStatic($seam[0], $seam[1], $on ?: null);
        }
    }

    /** Moves until the game ends, or until it reaches `$untilRound`. */
    private function playOn(Bot $bot, ?int $untilRound = null): void
    {
        $max = $this->maxMoves($this->game);
        while (!$this->ended()) {
            if ($untilRound !== null && ($this->reachedNow()['round'] ?? 0) >= $untilRound) {
                return;
            }
            if (BotRuns::stopRequested()) {
                $this->markTestSkipped('the run was stopped');
            }
            $this->stuck = count($this->moves) >= $max;
            $this->assertFalse($this->stuck, "the game never ends: {$max} moves played");
            if ($this->quit !== null && $this->zombie === null && count($this->moves) >= $this->quit['after']) {
                $this->quitGame($this->quit['player']);
            }
            $this->playOneMove($bot);
            // Not left to PHP: MemoryHygiene::GC_EVERY has the reason
            MemoryHygiene::afterMove(count($this->moves));
        }
    }

    private function playOneMove(Bot $bot): void
    {
        $stateId = $this->h->stateId();
        $active  = $this->h->read(fn(Table $game) => array_map('intval', $game->gamestate->getActivePlayerList()));

        if ($this->zombie !== null && in_array($this->zombie, $active, true) && !$this->quitterStillPlays($stateId)) {
            $line          = "{$this->zombie} [{$stateId}] zombie";
            $this->moves[] = $line;
            $this->h->zombie($this->zombie);
        } else {
            $move          = $bot->next($stateId, $active, $this->loadPageWritingNothing(...));
            $line          = sprintf('%d [%d] %s %s', $move['player'], $stateId, $move['action'], json_encode($move['args']));
            $this->moves[] = $line;
            $sent          = $this->h->act($move['player'], $move['action'], $move['args']);
            $this->assertTrue(
                $sent !== [] || $this->h->transitions() !== [] || $this->isSilent($move['action']),
                "{$line}: no notification and no state change",
            );
        }
        $this->checkAfter($line);
    }

    private function checkAfter(string $line): void
    {
        $progression = $this->h->read(fn(Table $game) => $game->getGameProgression());
        if ($this->ended()) {
            if ($this->finalProgression() !== null) {
                $this->assertEquals($this->finalProgression(), $progression, "{$line}: progression of a finished game");
            }

            return;
        }
        $stateId         = $this->h->stateId();
        [$type, $active] = $this->h->read(fn(Table $game) => [
            $game->gamestate->getCurrentMainState()?->type,
            array_map('intval', $game->gamestate->getActivePlayerList()),
        ]);
        $this->assertTrue($progression >= 0 && $progression <= 100, "{$line}: game progression is {$progression}");
        $this->assertNotSame(StateType::GAME, $type, "{$line}: the table rests in GAME state {$stateId}");
        $this->assertNotSame([], array_intersect($active, $this->seats), "{$line}: nobody is to move in state {$stateId}");
    }

    /**
     * One player's page load. It runs in a rolled-back read, so a write only
     * shows from inside it. MySQL's checksums stand in for copies of the rows:
     * `BOT_FULL_DIFF=1` replays a failure with the rows.
     *
     * @return array{gamedatas: array, args: ?array, private: ?array}
     */
    private function loadPageWritingNothing(int $playerId): array
    {
        $writes = [];
        $page   = $this->h->loadPage($playerId, function (\Closure $load) use (&$writes): array {
            if (getenv('BOT_FULL_DIFF') === '1') {
                $before = DbState::capture(['gamelog']);
                $page   = $load();
                $writes = DbState::diff($before, DbState::capture(['gamelog']));

                return $page;
            }
            $before = DbState::checksums(['gamelog']);
            $page   = $load();
            $writes = array_map(
                fn(string $table) => "{$table}: changed (BOT_FULL_DIFF=1 shows the rows)",
                array_keys(array_diff_assoc(DbState::checksums(['gamelog']), $before)),
            );

            return $page;
        });
        $this->lastArgs = $page['private']['args'] ?? $page['args'];
        $this->assertSame([], $writes, 'a page load wrote to the database');

        return $page;
    }

    /** @return ?array{player: int, after: int} */
    private function quitPlan(): ?array
    {
        $latest = $this->quitLatest($this->game);
        // Somebody has to be left to finish the game
        if ($latest === null || count($this->seats) < 2) {
            return null;
        }
        $random = Share::random('BOT_QUIT', $this->seed, $this->game);
        if ($random->nextFloat() >= Share::of('BOT_QUIT')) {
            return null;
        }

        return [
            'player' => $this->seats[$random->getInt(0, count($this->seats) - 1)],
            'after'  => $random->getInt(0, $random->getInt(0, 1) === 0 ? min(self::QUIT_EARLY_BEFORE - 1, $latest) : $latest),
        ];
    }

    private function quitGame(int $playerId): void
    {
        $this->zombie  = $playerId;
        $this->moves[] = "{$playerId} quits";
        $this->h->arrange(function (Table $game) use ($playerId): void {
            Db::query("UPDATE `player` SET `player_zombie` = 1 WHERE `player_id` = {$playerId}");
            $game->reloadPlayersBasicInfos();
        });
    }

    private function ended(): bool
    {
        return $this->h->stateId() === 99;
    }

    /** @return array{round: ?int, end: ?string} both null when a failure left the table unreadable */
    private function reachedNow(): array
    {
        try {
            $ended = $this->ended();

            return $this->h->read(fn(Table $game) => $this->reached($game, $ended));
        } catch (\Throwable) {
            return ['round' => null, 'end' => null];
        }
    }

    // ── The results ──────────────────────────────────────────────────────────

    /**
     * The game, or the branch, into the bot's log; on the farm, kept for {@see sendToFarm()}.
     *
     * @return ?string the failure's file
     */
    private function record(?string $failure): ?string
    {
        $entry = BotRuns::entry($this->name, $this->game, $this->seed, [
            'moves'    => count($this->moves),
            ...$this->reachedNow(),
            'cantLose' => $this->cantLose,
            'branch'   => $this->branch,
            'quit'     => $this->zombie !== null,
            'arranged' => $this->arranged,
            ...$this->logged(),
        ], $failure);
        if (FarmResults::enabled()) {
            $this->farmEntries[] = $entry;
        } else {
            BotRuns::record($this->name, $entry, $failure);
        }

        return $entry['file'];
    }

    /**
     * One result per game: a branched game's earlier lines go inside the last
     * one. A failure is always the last line, as it ends the game.
     *
     * @param ?array<string, mixed> $failure
     */
    private function sendToFarm(?array $failure): void
    {
        if (!FarmResults::enabled()) {
            return;
        }
        $entry = array_pop($this->farmEntries);
        if ($this->farmEntries !== []) {
            $entry['branches'] = $this->farmEntries;
        }
        FarmResults::record(
            FarmResults::jobFor($this->name) ?? throw new \LogicException("BOTFARM_JOBS has no job named \"{$this->name}\""),
            $failure === null ? 'pass' : 'fail',
            $entry,
            $failure,
            MemoryHygiene::peakMb(),
            (int) round((hrtime(true) - $this->startedAt) / 1e6),
        );
        $this->farmEntries = [];
    }

    /** A finished game is let go of now, not when PHP gets to it: after a long one it holds tens of MB. */
    private function letGo(): void
    {
        if (isset($this->h)) {
            $this->h->dropTable();
            $this->h->release();
            unset($this->h);
        }
        gc_collect_cycles();
    }

    /**
     * What the farm groups failures by. What `Validate` or `Payloads` found is in
     * the assertion's diff, not in its message: the first find is added to it.
     *
     * @return array<string, mixed>
     */
    private function structuredFailure(\Throwable $e, string $text): array
    {
        $message = $e->getMessage();
        $seen    = $e;
        if ($e instanceof ExpectationFailedException && preg_match("/^\\+\\s+\\d+ => '(.*)',?$/m", (string) $e->getComparisonFailure()?->getDiff(), $found) === 1) {
            $seen = new ExpectationFailedException(strtok($message, "\n") . ": {$found[1]}", null, $e);
        }

        return FailureReport::fromThrowable($seen, [
            'kind'          => match (true) {
                $this->stuck                           => 'stuck',
                str_starts_with($message, 'Payloads ') => 'payload',
                str_starts_with($message, 'Validate ') => 'validate',
                $e instanceof AssertionFailedError     => 'assertion',
                default                                => 'exception',
            },
            'moves'         => $this->moves,
            'args'          => $this->lastArgs ?? [],
            'trace'         => isset($this->h) ? $this->h->recentTrace() : [],
            'text'          => $text,
            'check_pattern' => '/^(?:Validate|Payloads) .*?: ([A-Z]+\d[\d.]*):/',
        ]);
    }

    private function what(\Throwable $e): string
    {
        return sprintf('%s, move %d: %s', $this->name, count($this->moves), match (true) {
            $e instanceof ExpectationFailedException => trim($e->getMessage() . "\n" . $e->getComparisonFailure()?->getDiff()),
            $e instanceof AssertionFailedError       => $e->getMessage(),
            default                                  => (string) $e,
        });
    }

    private function failureText(\Throwable $e): string
    {
        $moves = [];
        foreach ($this->moves as $i => $move) {
            if ($i === $this->branchedAt) {
                $moves[] = "── branch {$this->branch['index']} of " . self::BRANCHES . ", from round {$this->branch['round']}";
            }
            $moves[] = sprintf('%4d. %s', $i + 1, $move);
        }
        $knobs = [
            ...($this->branchRound($this->game) === null ? [] : ['BOT_BRANCH' => (int) ($this->branch !== null)]),
            ...($this->cantLoseSeam() === null ? [] : ['BOT_CANT_LOSE' => (int) ($this->cantLose && $this->branch === null)]),
            ...($this->quitLatest($this->game) === null ? [] : ['BOT_QUIT' => (int) ($this->quit !== null)]),
        ];

        return implode("\n", [
            $this->what($e),
            '',
            'Replay: ' . BotRuns::replayCommand($this->name, $this->seed, $knobs),
            'Code:   ' . BotRuns::code(),
            'Run:    ' . (getenv('BOT_RUN') ?: '-'),
            "Can't lose: " . ($this->cantLose ? 'yes' : 'no'),
            'Branch: ' . match (true) {
                $this->branch === null          => 'no',
                $this->branch['index'] === null => "climbing to round {$this->branch['round']}",
                default                         => "{$this->branch['index']} of " . self::BRANCHES . ", from round {$this->branch['round']}",
            },
            'Arranged: ' . ($this->arranged ?? 'no'),
            '',
            '── Moves (player, [state], action, args)',
            ...$moves,
            '',
            '── The args the last move was picked from',
            json_encode($this->lastArgs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            '',
            '── The last ' . self::REQUESTS_TRACED . ' requests',
            ...(isset($this->h) ? $this->h->recentTrace() : []),
        ]) . "\n";
    }
}
