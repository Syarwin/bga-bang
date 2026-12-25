<?php
declare(strict_types=1);

namespace BgaTools\Tests\Harness;

use Bga\GameFramework\GameResult\GameResult;
use Bga\GameFramework\SystemException;
use Bga\GameFramework\Table;
use Bga\GameFramework\UserException;
use BgaTools\FixtureGame\States\Ask;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The harness against a made-up game (FixtureGame/): every framework behaviour
 * the harness models, each checked on its own, so a change to the fake that
 * drifts from BGA fails here before it misleads a game test. The ones marked
 * "Studio" were checked on the real server.
 */
final class HarnessTest extends TestCase
{
    private const A = 101;
    private const B = 102;

    private Harness $h;

    protected function setUp(): void
    {
        $this->h = new Harness(__DIR__ . '/FixtureGame', 'BgaTools\\FixtureGame');
        $this->h->createTable([self::A, self::B]);
    }

    protected function tearDown(): void
    {
        $this->h->dropTable();
    }

    private function global(string $name): mixed
    {
        return $this->h->read(fn(Table $game) => $game->bga->globals->get($name));
    }

    /** Studio, 2026-11-15: the new state's onEnteringState() runs inside jumpToState(). */
    public function testJumpToStateEntersTheNewStateBeforeTheCallerGoesOn(): void
    {
        $this->assertSame(['before jump', 'args', 'enter Ask n=7', 'after jump'], $this->global('trace'));
    }

    /** Studio (Planning's args, 2026-09-25): a player state's args are built before onEnteringState(). */
    public function testArgsComeBeforeEnteringAndAreHandedToIt(): void
    {
        $trace = $this->global('trace');
        $this->assertLessThan(array_search('enter Ask n=7', $trace, true), array_search('args', $trace, true));
    }

    public function testEveryOptionGetsItsDefault(): void
    {
        $this->assertSame(2, $this->global('option100'));
    }

    /** Studio, 2026-11-15: an option hidden at this player count has no row at all. */
    public function testAnOptionHiddenAtThisPlayerCountIsNotStored(): void
    {
        $this->assertNull($this->global('option101'));
    }

    /**
     * Studio's gamelog, 2026-11-15: a public packet per request, every
     * notification with a `uid`, one `gameStateChange` per state entered.
     */
    public function testTheGamelogPacketIsShapedAsOnStudio(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->h->act(self::B, 'actDone');

        $row = Db::rows('SELECT * FROM `gamelog` ORDER BY `gamelog_packet_id` DESC LIMIT 1')[0];
        $this->assertSame(['0', null, (string) self::B], [$row['gamelog_private'], $row['gamelog_player'], $row['gamelog_current_player']]);
        $packet = json_decode($row['gamelog_notification'], true);
        foreach ($packet as $notification) {
            $this->assertArrayHasKey('uid', $notification);
        }
        $states = array_values(array_filter($packet, fn(array $n) => $n['type'] === 'gameStateChange'));
        // Finish (20), then BGA's own gameEnd (99), which the harness has no state for.
        $this->assertSame([[20, 'game']], array_map(fn(array $n) => [$n['args']['id'], $n['args']['type']], $states));
    }

    public function testThePlayerSetupActivatedIsActive(): void
    {
        $this->assertSame(self::A, $this->h->activePlayerId());
    }

    public function testAPageLoadIsThatPlayersDatasAndTheStateArgs(): void
    {
        $this->assertSame(['gamedatas' => ['me' => self::B], 'args' => ['n' => 7], 'private' => null], $this->h->loadPage(self::B));
    }

    public function testTheLastPlayerToLeaveTransitions(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->assertSame(10, $this->h->stateId());

        $this->h->act(self::B, 'actDone');
        $this->assertSame(99, $this->h->stateId());
        $this->assertSame([20, 99], $this->h->transitions());
    }

    /** setPlayersMultiactive([], …, true) does not reliably transition on BGA: never here. */
    public function testEmptySetPlayersMultiactiveDoesNotTransition(): void
    {
        $this->h->act(self::A, 'actEveryoneOff');

        $this->assertSame(10, $this->h->stateId());
        $this->assertSame([], $this->h->transitions());
    }

    public function testAnInactivePlayerCannotAct(): void
    {
        $this->h->act(self::A, 'actDone');

        $this->expectException(SystemException::class);
        $this->h->act(self::A, 'actDone');
    }

    public function testOnlyPossibleActionsCanBeCalled(): void
    {
        $this->expectException(SystemException::class);
        $this->h->act(self::A, 'actHidden');
    }

    public function testAFailedActionLeavesNoTrace(): void
    {
        $before = count($this->h->notifications());
        try {
            $this->h->act(self::A, 'actFail');
            $this->fail('actFail did not throw');
        } catch (UserException) {
        }

        $this->assertNull($this->global('failed'));
        $this->assertCount($before, $this->h->notifications());
    }

    /** An undo log sends mid-request so that it can delete the packets: what it sent is still the request's. */
    public function testWhatIsSentMidRequestCountsAsTheRequests(): void
    {
        $hooked = [];
        $this->h->afterNotifications = function (string $request, array $sent) use (&$hooked): void {
            $hooked[] = array_column($sent, 'type');
        };
        $before = count($this->h->notifications());

        $this->h->arrange(function (Table $game): void {
            $game->bga->notify->all('early', '');
            $game->sendNotifications();
            $game->bga->notify->all('late', '');
        });

        $this->assertSame([['early', 'late']], $hooked);
        $this->assertSame(['early', 'late'], array_column(array_slice($this->h->notifications(), $before), 'type'));
    }

    public function testWhatARolledBackRequestSentMidRequestIsDropped(): void
    {
        $before = $this->h->notifications();
        $send   = function (Table $game): void {
            $game->bga->notify->all('early', '');
            $game->sendNotifications();
        };

        $this->h->read($send);
        try {
            $this->h->arrange(function (Table $game) use ($send): void {
                $send($game);
                throw new UserException('Refused after sending');
            });
            $this->fail('The request was committed');
        } catch (UserException) {
        }

        $this->assertSame($before, $this->h->notifications());
    }

    /** On BGA statics die with the request, and every request builds a new Game. */
    public function testEveryRequestStartsFromFreshStatics(): void
    {
        $this->h->act(self::A, 'actStatic');
        $this->h->act(self::B, 'actStatic');

        $this->assertSame(1, $this->global('counter'));
        $this->assertSame(1, $this->global('constructed'));
    }

    /** A test seam: a pinned static starts every request at its pinned value, until unpinned. */
    public function testAPinnedStaticKeepsItsValueAcrossRequests(): void
    {
        $this->h->pinStatic(Ask::class, 'counter', 5);
        $this->h->act(self::A, 'actStatic');
        $this->h->act(self::B, 'actStatic');
        $this->assertSame(6, $this->global('counter'));

        $this->h->pinStatic(Ask::class, 'counter', null);
        $this->h->act(self::A, 'actStatic');
        $this->assertSame(1, $this->global('counter'));
    }

    /** Player info is cached for the request: a raw UPDATE shows only after reloadPlayersBasicInfos(). */
    public function testPlayerInfoIsCachedUntilReloaded(): void
    {
        $this->h->act(self::A, 'actEliminate');

        $this->assertSame(['0', '1'], $this->global('eliminated'));
    }

    public function testArgumentsArriveAsStringsAndAreConvertedByType(): void
    {
        $this->h->act(self::A, 'actTyped', ['n' => 3, 'flag' => true, 'ids' => [4, 5], 'letter' => 'b']);

        $this->assertSame(['n' => 3, 'flag' => true, 'ids' => [4, 5], 'letter' => 'b', 'optional' => null], $this->global('typed'));
    }

    public function testAStringOutsideItsEnumIsRefused(): void
    {
        $this->expectException(SystemException::class);
        $this->h->act(self::A, 'actTyped', ['n' => 3, 'flag' => true, 'ids' => [], 'letter' => 'z']);
    }

    public function testQueuedRandValuesComeFirst(): void
    {
        $this->h->queueRand(6, 2);
        $this->h->act(self::A, 'actRoll');

        $this->assertSame([6, 2], $this->global('rolls'));
        $this->assertSame([], $this->h->unusedRand());
    }

    public function testAQueuedValueOutsideTheRangeThrows(): void
    {
        $this->h->queueRand(7);

        $this->expectException(\LogicException::class);
        $this->h->act(self::A, 'actRoll');
    }

    public function testTheSameSeedRollsTheSame(): void
    {
        $this->h->act(self::A, 'actRoll');
        $first = $this->global('rolls');

        $this->h->createTable([self::A, self::B]);
        $this->h->act(self::A, 'actRoll');

        $this->assertSame($first, $this->global('rolls'));
    }

    public function testADebugFunctionRunsAsARequest(): void
    {
        $this->h->debug(self::A, 'debug_setFlag', ['colour', '3']);

        $this->assertSame(3, $this->global('colour'));
    }

    public function testArrangeCommits(): void
    {
        $this->h->arrange(fn(Table $game) => $game->bga->globals->set('arranged', true));

        $this->assertTrue($this->global('arranged'));
    }

    public function testReadNeverCommits(): void
    {
        $this->h->read(fn(Table $game) => $game->bga->globals->set('leaked', true));

        $this->assertNull($this->global('leaked'));
    }

    /** Every row of every table, and the auto-increment counters. */
    private function dump(): array
    {
        Db::query('SET SESSION information_schema_stats_expiry = 0');
        $dump = [];
        foreach (Db::rows("SELECT `TABLE_NAME` AS `name`, `AUTO_INCREMENT` AS `counter` FROM information_schema.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE() ORDER BY `TABLE_NAME`") as $table) {
            $dump[$table['name']] = [$table['counter'], Db::rows("SELECT * FROM `{$table['name']}` ORDER BY 1")];
        }

        return $dump;
    }

    /**
     * The second table of a kind is restored from the first one's snapshot:
     * it must be the table setup builds, and play on it must roll the same.
     */
    public function testARestoredTableIsTheTableSetupBuilds(): void
    {
        putenv('HARNESS_SNAPSHOTS=0');
        try {
            $this->h->createTable([self::A, self::B]);
        } finally {
            putenv('HARNESS_SNAPSHOTS');
        }
        $built = [$this->dump(), $this->h->notifications(), $this->h->transitions()];
        $this->h->act(self::A, 'actRoll');
        $rolled = $this->global('rolls');
        $this->h->act(self::A, 'actDone');
        // A gamelog row, so an auto-increment counter moves on too.
        $this->h->arrange(fn(Table $game) => $game->bga->notify->all('dirty', '', []));

        $this->h->createTable([self::A, self::B]);

        $this->assertEquals($built, [$this->dump(), $this->h->notifications(), $this->h->transitions()]);
        $this->h->act(self::A, 'actRoll');
        $this->assertSame($rolled, $this->global('rolls'));
    }

    /**
     * A table saved mid-game comes back as it was saved, however far play
     * went on after it, and each restore rolls by its own seed.
     */
    public function testASavedTableComesBackWithItsOwnSeed(): void
    {
        $this->h->act(self::A, 'actRoll');
        $saved = $this->h->saveTable();
        $dump  = $this->dump();

        $this->h->act(self::A, 'actRoll');
        $this->h->act(self::A, 'actDone');
        $this->h->arrange(fn(Table $game) => $game->bga->notify->all('dirty', '', []));

        $this->h->restoreTable($saved, 5);
        $this->assertEquals($dump, $this->dump());
        $this->h->act(self::A, 'actRoll');
        $fromFive = $this->global('rolls');

        $this->h->restoreTable($saved, 5);
        $this->h->act(self::A, 'actRoll');
        $this->assertSame($fromFive, $this->global('rolls'));
    }

    /** The game tests' consistency check runs after each committed request, never after a rolled-back one or a read. */
    public function testAfterRequestRunsOnlyAfterACommit(): void
    {
        $seen = [];
        $this->h->afterRequest = function (string $request) use (&$seen): void {
            $seen[] = $request;
        };

        $this->h->act(self::A, 'actDone');
        try {
            $this->h->act(self::B, 'actFail');
        } catch (UserException) {
        }
        $this->h->read(fn() => null);

        $this->assertSame(['actDone'], $seen);
    }

    /** BGA's own exception classes sit under the framework's: a game catching either gets both. */
    public function testFrameworkExceptionsAreBgaExceptions(): void
    {
        $this->assertInstanceOf(\BgaUserException::class, new UserException('x'));
        $this->assertInstanceOf(\BgaSystemException::class, new SystemException('x'));
        $this->assertInstanceOf(\BgaVisibleSystemException::class, new \Bga\GameFramework\VisibleSystemException('x'));
    }

    /** A multiactive pass that does not transition still tells the clients who is left. */
    public function testAMultiactivePassSendsWhoIsStillActive(): void
    {
        $sent = $this->h->act(self::A, 'actDone');

        $updates = array_values(array_filter($sent, fn(array $n) => $n['type'] === 'gameStateMultipleActiveUpdate'));
        $this->assertSame([[(string) self::B]], array_map(fn(array $n) => $n['args'], $updates));
    }

    public function testAJsonParamArrivesAsJsonAndIsDecoded(): void
    {
        $this->h->act(self::A, 'actJson', ['data' => ['a' => 1, 'b' => [2, 3]]]);

        $this->assertSame(['a' => 1, 'b' => [2, 3]], $this->global('json'));
    }

    /**
     * Studio, 2026-12-08 ([T1]): in an ACTIVE_PLAYER state a #[CheckAction(false)] action is taken
     * from a player who is not active, who is its current player, and the state it returns is
     * entered with the same player active.
     */
    public function testAnInactivePlayersUncheckedActionReentersTheState(): void
    {
        $this->h->act(self::A, 'actHandOver');
        $this->h->act(self::A, 'actAnytime');

        $this->assertSame(self::A, $this->global('anytime'));
        $this->assertSame([30], $this->h->transitions());
        $this->assertSame(self::B, $this->h->activePlayerId());
    }

    /** #[CheckAction(false)] in a multiactive state, with the caller autowired as $currentPlayerId. */
    public function testAnUncheckedActionIsTakenFromAnInactivePlayer(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->h->act(self::A, 'actAnytime');

        $this->assertSame(self::A, $this->global('anytime'));
    }

    /** A GAME state changes the active player, then enters a player state for them. Not yet checked on Studio ([T2]). */
    public function testAGameStateHandsTheTurnToAnotherPlayer(): void
    {
        $this->h->act(self::A, 'actHandOver');

        $this->assertSame([15, 30], $this->h->transitions());
        $this->assertSame(self::B, $this->h->activePlayerId());
        try {
            $this->h->act(self::A, 'actEnd');
            $this->fail('An inactive player ended the turn');
        } catch (SystemException) {
        }
        $this->h->act(self::B, 'actEnd');
        $this->assertSame(99, $this->h->stateId());
    }

    /** An action's `$args` is what the state's getArgs() returns, whatever the client sent. */
    public function testAnActionsArgsAreTheStates(): void
    {
        $this->h->act(self::A, 'actWithArgs', ['n' => 3]);

        $this->assertSame([3, ['n' => 7]], $this->global('withArgs'));
    }

    /** A player who has quit: nobody is logged in, and what zombie() returns is the next state. */
    public function testAZombieTurn(): void
    {
        $this->h->act(self::A, 'actHandOver');
        $this->h->zombie(self::B);

        $this->assertSame([self::B, true], $this->global('zombie'));
        $this->assertSame([20, 99], $this->h->transitions());
    }

    public function testPlayUntilStopsWhenToldOrWhenTheGameEnds(): void
    {
        $counts = [];
        $this->h->arrange(function (Table $game) use (&$counts): void {
            $game->bga->debug->playUntil(function (int $count) use (&$counts): bool {
                $counts[] = $count;

                return $count >= 1;
            });
        });
        $this->assertSame([0, 1], $counts);
        $this->assertSame(10, $this->h->stateId());

        $this->h->arrange(fn(Table $game) => $game->bga->debug->playUntil(fn() => false));
        $this->assertSame(99, $this->h->stateId());
    }

    public function testZombieChoices(): void
    {
        $best = $this->h->read(fn(Table $game) => [
            $game->gamestate->getCurrentMainState()->getBestZombieChoice(['a' => 1, 'b' => 5, 'c' => 2]),
            $game->gamestate->getCurrentMainState()->getBestZombieChoice(['a' => 1, 'b' => 5, 'c' => 2], true),
        ]);
        $this->assertSame(['b', 'a'], $best);

        $this->h->queueRand(2);
        $this->assertSame(30, $this->h->read(fn(Table $game) => $game->gamestate->getCurrentMainState()->getRandomZombieChoice([10, 20, 30])));
    }

    /** The panel's counter follows `setPlayerCounter`; null sends nothing, nor does a step of 0. */
    public function testAScoreChangeIsSentToTheClients(): void
    {
        $this->h->arrange(function (Table $game): void {
            $game->bga->playerScore->inc(self::A, 3);
            $game->bga->playerScore->inc(self::A, 0);
            $game->bga->playerScore->set(self::A, 5, null);
        });

        $sent = array_values(array_filter($this->h->notifications(), fn(array $n) => $n['type'] === 'setPlayerCounter'));
        $this->assertCount(1, $sent);
        $this->assertSame(['name' => 'player_score', 'value' => 3, 'oldValue' => 0, 'inc' => 3, 'absInc' => 3, 'playerId' => self::A, 'player_name' => 'Player1'], $sent[0]['args']);
        $this->assertSame([self::A => 5, self::B => 0], $this->h->read(fn(Table $game) => $game->bga->playerScore->getAll()));
    }

    /** Each player in a state of their own, from a class in a subfolder of States/. */
    public function testPrivateStates(): void
    {
        $this->h->arrange(fn(Table $game) => $game->gamestate->jumpToState(40));
        $this->assertSame(['id' => 41, 'args' => ['for' => self::A]], $this->h->loadPage(self::A)['private']);

        $this->h->act(self::A, 'actOwn');
        $this->assertNull($this->h->loadPage(self::A)['private']);
        $this->assertSame(41, $this->h->loadPage(self::B)['private']['id']);

        $this->h->act(self::B, 'actOwn');
        $this->assertSame(99, $this->h->stateId());
    }

    // ── bga->db ──────────────────────────────────────────────────────────────

    private function db(string $method, string $sql, array $params = []): mixed
    {
        return $this->h->read(function (Table $game) use ($method, $sql, $params): mixed {
            $game->bga->db->execute('INSERT INTO `fixture_marker` (`id`, `label`) VALUES (?, ?), (?, ?)', [1, "it's ? \\ :id", 2, null]);

            return $game->bga->db->$method($sql, $params);
        });
    }

    public function testDbBindsValues(): void
    {
        $this->assertSame("it's ? \\ :id", $this->db('getValue', 'SELECT `label` FROM `fixture_marker` WHERE `id` = ?', [1]));
        $this->assertSame('1', $this->db('getValue', 'SELECT `id` FROM `fixture_marker` WHERE `label` = :label', ['label' => "it's ? \\ :id"]));
        $this->assertNull($this->db('getValue', 'SELECT `label` FROM `fixture_marker` WHERE `id` = ?', [9]));
    }

    public function testDbReads(): void
    {
        $sql = 'SELECT `id`, `label` FROM `fixture_marker` WHERE `id` > ? ORDER BY `id`';
        $two = ['id' => '2', 'label' => null];

        $this->assertSame([$two], $this->db('getObjectList', $sql, [1]));
        $this->assertSame($two, $this->db('getObject', $sql, [1]));
        $this->assertNull($this->db('getObject', $sql, [2]));
        $this->assertSame([2 => $two], $this->db('getCollection', $sql, [1]));
        $this->assertSame([2 => null], $this->db('getSingleValueCollection', $sql, [1]));
        $this->assertSame(['1', '2'], $this->db('getSingleValueList', 'SELECT `id` FROM `fixture_marker` ORDER BY `id`'));
    }

    /** @return iterable<string, array{string, string, 2?: array}> */
    public static function refusedQueries(): iterable
    {
        yield "a framework table" => ['getObjectList', 'SELECT * FROM `player`'];
        yield "a framework table, joined" => ['getObjectList', 'SELECT * FROM `fixture_marker` `m` JOIN `Global` ON TRUE'];
        yield "a framework table, second of a list" => ['getObjectList', 'SELECT * FROM fixture_marker m, bga_globals g'];
        yield "a write through a read" => ['getObjectList', 'DELETE FROM `fixture_marker`'];
        yield "a read through execute()" => ['execute', 'SELECT * FROM `fixture_marker`'];
        yield "FOR UPDATE" => ['getObjectList', 'SELECT * FROM `fixture_marker` FOR UPDATE'];
        yield "two rows for one" => ['getObject', 'SELECT * FROM `fixture_marker`'];
        yield "two columns for a value" => ['getValue', 'SELECT `id`, `label` FROM `fixture_marker` WHERE `id` = 1'];
        yield "a value missing" => ['getObject', 'SELECT * FROM `fixture_marker` WHERE `id` = ?'];
        yield "a value too many" => ['getObject', 'SELECT * FROM `fixture_marker` WHERE `id` = ?', [1, 2]];
    }

    #[DataProvider('refusedQueries')]
    public function testDbRefuses(string $method, string $sql, array $params = []): void
    {
        $this->expectException(SystemException::class);
        $this->db($method, $sql, $params);
    }

    public function testAPlayerSeesOnlyTheirOwnPrivateArgs(): void
    {
        $args = ['n' => 1, '_private' => [self::A => ['mine' => 'a'], 'active' => ['mine' => 'active']]];

        $this->assertSame(['mine' => 'a'], Harness::argsFor($args, self::A, true)['_private']);
        $this->assertSame(['mine' => 'active'], Harness::argsFor($args, self::B, true)['_private']);
        $this->assertNull(Harness::argsFor($args, self::B, false)['_private']);
    }

    public function testOptionDisplayConditions(): void
    {
        $min    = ['type' => 'minplayers', 'value' => [3, 4]];
        $max    = ['type' => 'maxplayers', 'value' => 2];
        $other  = ['type' => 'otheroption', 'id' => 100, 'value' => [2]];
        $all    = [100 => ['default' => 2]];

        $this->assertTrue(Harness::optionShown(['displaycondition' => [$min]], 3));
        $this->assertFalse(Harness::optionShown(['displaycondition' => [$min]], 2));
        $this->assertFalse(Harness::optionShown(['displaycondition' => [$min, $max]], 3));
        $this->assertTrue(Harness::optionShown(['displaycondition' => [$min, $max], 'displayconditionoperand' => 'or'], 2));
        $this->assertTrue(Harness::optionShown(['displaycondition' => [$other]], 2, [], $all));
        $this->assertFalse(Harness::optionShown(['displaycondition' => [$other]], 2, [100 => 1], $all));
    }

    public function testAStartConditionRefusesTheTableAsTheLobbyDoes(): void
    {
        $all = [100 => ['default' => 1], 101 => ['default' => 1, 'startcondition' => [2 => [
            ['type' => 'minplayers', 'value' => 3, 'message' => 'Three or more'],
            ['type' => 'otheroptionisnot', 'id' => 100, 'value' => 2],
        ]]]];

        $this->assertNull(Harness::startRefusal($all, 2, [100 => 1, 101 => 1]));
        $this->assertNull(Harness::startRefusal($all, 3, [100 => 1, 101 => 2]));
        $this->assertSame('option 101 = 2: Three or more', Harness::startRefusal($all, 2, [100 => 1, 101 => 2]));
        $this->assertSame('option 101 = 2: otheroptionisnot', Harness::startRefusal($all, 3, [100 => 2, 101 => 2]));
    }

    public function testAGameResultEndsTheGame(): void
    {
        $this->h->arrange(fn(Table $game) => $game->gamestate->applyResult(GameResult::coop(score: 12, win: false)));

        $this->assertSame(99, $this->h->stateId());
        $this->assertSame([12, false], [$this->h->gameResult->score, $this->h->gameResult->win]);
    }

    /** BGA loads every file in States/ at table load, and fails on an interface there; a trait is skipped. */
    public function testAnInterfaceInStatesBreaksSetup(): void
    {
        $broken = new Harness(__DIR__ . '/BrokenFixtureGame', 'BgaTools\\BrokenFixtureGame');

        $this->expectExceptionMessage('States/ holds an interface');
        try {
            $broken->createTable([self::A]);
        } finally {
            $broken->dropTable();
        }
    }
}
