<?php
declare(strict_types=1);

namespace BgaTools\Tests\Harness;

use Bga\GameFramework\SystemException;
use BgaTools\Harness\Harness;
use BgaTools\LegacyFixtureGame\Game;
use PHPUnit\Framework\TestCase;

/**
 * The harness against a made-up game on `states.inc.php` (LegacyFixtureGame/). What does not depend
 * on the kind of state machine is in {@see HarnessTest}.
 */
final class LegacyMachineTest extends TestCase
{
    private const A = 101;
    private const B = 102;

    private Harness $h;

    protected function setUp(): void
    {
        $this->h = new Harness(__DIR__ . '/LegacyFixtureGame', 'BgaTools\\LegacyFixtureGame');
        $this->h->createTable([self::A, self::B]);
    }

    protected function tearDown(): void
    {
        $this->h->dropTable();
        $this->h->release();
        unset($this->h);
    }

    private function value(string $name): mixed
    {
        return $this->h->read(fn(Game $game) => $game->get($name));
    }

    private function toTurn(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->h->act(self::B, 'actDone');
        $this->assertSame([30, self::B], [$this->h->stateId(), $this->h->activePlayerId()]);
    }

    public function testSetupLeavesStateOneByItsTransition(): void
    {
        $this->assertSame([5, 10], $this->h->transitions());
    }

    public function testJumpToStateEntersTheNewStateBeforeTheCallerGoesOn(): void
    {
        $this->assertSame(['before jump', 'args', 'enter ask', 'after jump'], $this->value('trace'));
    }

    public function testAStateWithNoNotifyArgsIsNotSentToTheClients(): void
    {
        $sent = array_filter($this->h->notifications(), fn(array $n) => $n['type'] === 'gameStateChange');

        $this->assertSame([10], array_values(array_map(fn(array $n) => $n['args']['id'], $sent)));
    }

    public function testAPageLoadHasTheStatesArgs(): void
    {
        $this->assertSame(['gamedatas' => ['me' => self::B], 'args' => ['n' => 7], 'private' => null], $this->h->loadPage(self::B));
    }

    /** A state id can be a transition's name; it is the name that counts. */
    public function testTheLastPlayerToLeaveTakesTheTransition(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->assertSame([], $this->h->transitions());

        $this->h->act(self::B, 'actDone');
        $this->assertSame([15, 30], $this->h->transitions());
    }

    public function testAnUnknownTransitionIsImpossible(): void
    {
        $this->toTurn();

        $this->expectExceptionMessage('This transition (nowhere) is impossible');
        $this->h->act(self::B, 'actBadTransition');
    }

    public function testLeavingAMultiactiveStateNeedsATransitionOfThatName(): void
    {
        $this->expectExceptionMessage('This transition (30) is impossible');
        $this->h->arrange(function (Game $game): void {
            $game->gamestate->setPlayerNonMultiactive(self::A, 30);
            $game->gamestate->setPlayerNonMultiactive(self::B, 30);
        });
    }

    public function testWhatALegacyActionReturnsIsNoTransition(): void
    {
        $this->toTurn();
        $this->h->act(self::B, 'actReturnsAState');

        $this->assertSame(30, $this->h->stateId());
    }

    public function testArgumentsAreConvertedByType(): void
    {
        $this->h->act(self::A, 'actTyped', ['n' => 3, 'cards' => '4;5', 'playerId' => self::B]);
        $this->assertSame([3, '4;5', self::B], $this->value('typed'));

        $this->h->act(self::A, 'actTyped', ['n' => 3]);
        $this->assertSame([3, '', null], $this->value('typed'));
    }

    public function testAnActionTheStateDoesNotListIsRefused(): void
    {
        $this->expectException(SystemException::class);
        $this->h->act(self::A, 'actEnd');
    }

    public function testAnInactivePlayerCannotAct(): void
    {
        $this->toTurn();

        $this->expectException(SystemException::class);
        $this->h->act(self::A, 'actEnd');
    }

    public function testAMethodThatIsNoActionCannotBeCalled(): void
    {
        $this->expectExceptionMessage('stAsk is not an action of the game');
        $this->h->act(self::A, 'stAsk');
    }

    public function testAnUncheckedActionIsTakenInAnyStateFromAnyPlayer(): void
    {
        $this->toTurn();
        $this->h->act(self::A, 'actAnytime');

        $this->assertSame(self::A, $this->value('anytime'));
    }

    public function testAZombieTurnIsTheGames(): void
    {
        $this->toTurn();
        $this->h->zombie(self::B);

        $this->assertSame(['turn', self::B, null], $this->value('zombie'));
        $this->assertSame(99, $this->h->stateId());
    }

    public function testAFinishedTableStillLoads(): void
    {
        $this->toTurn();
        $this->h->zombie(self::B);

        $this->assertSame(['me' => self::A], $this->h->loadPage(self::A)['gamedatas']);
    }

    public function testAStateClassRunsBesideTheArrays(): void
    {
        $this->toTurn();
        $this->h->act(self::B, 'actToClass');
        $this->assertSame(40, $this->h->stateId());

        $this->h->act(self::B, 'actBack');
        $this->assertSame(30, $this->h->stateId());
    }

    public function testOnlyAStateThatUpdatesTheProgressionSendsIt(): void
    {
        $this->toTurn();
        $sent = array_filter($this->h->notifications(), fn(array $n) => $n['type'] === 'gameStateChange');

        $this->assertSame(
            [10 => null, 15 => 40, 30 => null],
            array_column(array_map(fn(array $n) => [$n['args']['id'], $n['args']['updateGameProgression'] ?? null], $sent), 1, 0),
        );
    }

    public function testAnEliminatedPlayerIsFlaggedAndAnnounced(): void
    {
        $this->h->arrange(fn(Game $game) => $game->eliminatePlayer(self::B));

        $this->assertSame([(string) self::B], $this->h->read(fn(Game $game) => $game->getObjectListFromDB('SELECT `player_id` FROM `player` WHERE `player_eliminated` = 1', true)));
        $sent = $this->h->notifications();
        $this->assertSame(['playerEliminated', self::B], [end($sent)['type'], end($sent)['args']['who_quits']]);
    }

    public function testGameStateLabels(): void
    {
        $read = fn(string $label, ?int $default = null) => $this->h->read(fn(Game $game) => $game->getGameStateValue($label, $default));

        $this->assertSame('2', $read('fixtureOption'));
        $this->assertSame('7', $read('noDefault'));
        $this->assertSame(4, $read('neverSet', 4));
        $this->expectException(SystemException::class);
        $read('unknown');
    }
}
