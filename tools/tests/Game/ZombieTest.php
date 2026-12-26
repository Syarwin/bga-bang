<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A player quits in every state where a player acts, sitting first, sitting last and as the Sheriff. They leave the
 * game with nothing, and it goes on without them; without its Sheriff it is over, and the Outlaws win.
 */
final class ZombieTest extends TestCase
{
    use PlaysWholeGames;

    private int $quitter;

    private int $sheriff;

    /** @return array<string, array{int, int}> the seat that quits, the Sheriff's seat */
    public static function quitters(): array
    {
        return ['in the first seat' => [1, 4], 'in the last seat' => [4, 3], 'the Sheriff' => [1, 1]];
    }

    #[DataProvider('seatsThatChoose')]
    public function testQuitWhileChoosingACharacter(?int $seat): void
    {
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang');
        Watch::over($this->h);
        $this->h->createTable(array_map($this->playerId(...), range(1, 4)), [OPTION_CHOOSE_CHARACTERS => CHARACTERS_CHOOSE]);
        $sheriff = current(array_filter(range(1, 4), fn(int $s) => $this->player($s, fn($p) => $p->getRole()) === SHERIFF));
        $seat ??= $sheriff;

        $this->h->zombie($this->playerId($seat));
        if ($seat === $sheriff) {
            $this->assertState('gameEnd');

            return;
        }
        foreach (array_diff(range(1, 4), [$seat]) as $other) {
            $character = $this->player($other, fn($player) => $player->getCharacter());
            $this->actAs($other, 'actChooseCharacter', ['character' => $character]);
        }

        $this->assertNotSame(ST_CHOOSE_CHARACTER, $this->h->stateId());
        for ($moves = 0; $moves < 20 && !$this->player($seat, fn($player) => $player->isEliminated()); $moves++) {
            $this->rest();
        }
        $this->assertTrue($this->player($seat, fn($player) => $player->isEliminated()));
    }

    public static function seatsThatChoose(): array
    {
        return ['in the first seat' => [1], 'in the last seat' => [4], 'the Sheriff' => [null]];
    }

    #[DataProvider('quitters')]
    public function testQuitAtPlayCard(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff);
        $this->give($quitter, CARD_BEER);
        $this->beginTheQuittersTurn();
        $this->assertState('playCard', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('playCard', $this->after($quitter));
    }

    #[DataProvider('quitters')]
    public function testQuitWhileChoosingWhereToDrawFrom(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff, character: JESSE_JONES);
        $this->give($this->after($quitter), CARD_BEER);
        $this->beginTheQuittersTurn();
        if ($quitter === $sheriff) {
            foreach (range(1, 4) as $seat) {
                if ($this->state() === 'drawCard') {
                    $this->actAs($seat, 'actDraw', ['selected' => LOCATION_DECK]);
                }
                $this->endTurn($seat);
            }
        }
        $this->assertState('drawCard', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('playCard', $this->after($quitter));
    }

    #[DataProvider('quitters')]
    public function testQuitWhileDiscardingExcessCards(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff);
        $this->beginTheQuittersTurn();
        $this->give($quitter, ...array_fill(0, 6, CARD_BANG));
        $this->endTurn($quitter);
        $this->assertState('discardExcess', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('playCard', $this->after($quitter));
    }

    #[DataProvider('quitters')]
    public function testQuitWhileReactingToABang(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff);
        $attacker = $this->beginTheAttackersTurn();
        $this->give($quitter, CARD_MISSED);
        $this->shoot($attacker);
        $this->assertState('react', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('playCard', $attacker);
    }

    #[DataProvider('quitters')]
    public function testQuitWhileABeerCanStillSaveThem(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff);
        $attacker = $this->beginTheAttackersTurn();
        $this->give($quitter, CARD_BEER);
        $this->hp($quitter, 1);
        $this->shoot($attacker);
        $this->pass($quitter);
        $this->assertState('reactBeer', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('playCard', $attacker);
    }

    public function testTheShooterIsStillRewardedWhenADyingOutlawQuitsInsteadOfDrinking(): void
    {
        $this->table(1, 4);
        $this->give(1, CARD_BEER);
        $this->hp(1, 1);
        $this->shoot(4);
        $this->pass(1);
        $this->assertState('reactBeer', seat: 1);
        $held = count($this->hand(4));

        $this->quit();

        $this->assertCount($held + 3, $this->hand(4));
    }

    public function testTheSheriffStillPaysForADyingDeputyWhoQuits(): void
    {
        $this->quitter = 2;
        $this->newGame(5, roles: [1 => SHERIFF, 2 => DEPUTY]);
        foreach (range(1, 5) as $each) {
            $this->emptyHand($each);
        }
        [$bang] = $this->give(1, CARD_BANG, CARD_SALOON);
        $this->give(2, CARD_BEER);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->pass(2);
        $this->assertState('reactBeer', seat: 2);

        $this->quit();

        $this->assertState('vicePenalty', seat: 1);
    }

    #[DataProvider('quitters')]
    public function testQuitWhileChoosingTheOrderOfTheLastDiscard(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff, character: VULTURE_SAM, next: PEDRO_RAMIREZ);
        $attacker = $this->beginTheAttackersTurn();
        $this->give($quitter, CARD_SALOON, CARD_STAGECOACH);
        $this->hp($quitter, 1);
        $this->shoot($attacker);
        $this->pass($quitter);
        if ($quitter === $sheriff) {
            // The game is over, so no order is asked and there is nothing to quit
            $this->assertState('gameEnd');

            return;
        }
        $this->assertState('preEliminate', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('playCard', $attacker);
    }

    public function testTheShooterIsStillRewardedWhenADyingOutlawQuitsBeforeDiscarding(): void
    {
        $this->table(1, 4, character: VULTURE_SAM, next: PEDRO_RAMIREZ);
        $this->give(1, CARD_SALOON, CARD_STAGECOACH);
        $this->hp(1, 1);
        $this->shoot(4);
        $this->pass(1);
        $this->assertState('preEliminate', seat: 1);
        $held = count($this->hand(4));

        $this->quit();

        $this->assertCount($held + 3, $this->hand(4));
    }

    #[DataProvider('seatsOfAKillingSheriff')]
    public function testQuitDuringTheVicePenalty(int $seat): void
    {
        [$this->quitter, $this->sheriff] = [$seat, $seat];
        $deputy = $seat % 5 + 1;
        $this->newGame(5, roles: [$seat => SHERIFF, $deputy => DEPUTY]);
        foreach (range(1, 5) as $each) {
            $this->emptyHand($each);
        }
        [$bang] = $this->give($seat, CARD_BANG, CARD_BEER);
        $this->hp($deputy, 1);
        $this->play($seat, $bang, target: $deputy);
        $this->assertState('vicePenalty', seat: $seat);

        $this->quit();

        $this->assertHand($seat);
        $this->assertSame([], $this->cardsInPlay($seat));
        // BGA cannot take out the player who is paying the penalty (af8032d)
        $this->assertFalse($this->player($seat, fn($player) => $player->isEliminated()));
        $this->assertState('gameEnd');
    }

    public static function seatsOfAKillingSheriff(): array
    {
        return ['in the first seat' => [1], 'in the last seat' => [5]];
    }

    #[DataProvider('quitters')]
    public function testQuitWhilePickingFromTheGeneralStore(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff);
        [$store] = $this->give($sheriff, CARD_GENERAL_STORE, CARD_BEER);
        $this->play($sheriff, $store);
        if ($quitter !== $sheriff) {
            $this->select($sheriff, $this->selection()[0]);
        }
        $this->assertState('selectCard', seat: $quitter);

        $this->quit();
        while ($quitter !== $sheriff && $this->state() === 'selectCard') {
            $this->select($this->seatToAct(), $this->selection()[0]);
        }

        $this->assertGoneAndThen('playCard', $sheriff);
        if ($quitter !== $sheriff) {
            $this->assertSame([], $this->selection());
        }
    }

    public function testTheCardsKitCarlsonWasChoosingFromDoNotStayBehind(): void
    {
        $this->table(2, 1, character: KIT_CARLSON);
        $this->beginTheQuittersTurn();
        $this->assertState('selectCard', seat: 2);

        $this->quit();

        $this->assertGoneAndThen('playCard', 3);
        $this->assertSame([], $this->selection());
    }

    #[DataProvider('quitters')]
    public function testQuitWhileDiscardingForTheDaltons(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff, expansion: OPTION_HIGH_NOON_ONLY);
        $this->revealToTheSheriff(CARD_DALTONS, fn() => $this->inPlay($quitter, CARD_SCOPE, CARD_BARREL));
        $this->assertState('chooseAndDiscardBlueCard', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('playCard', $sheriff);
    }

    #[DataProvider('quitters')]
    public function testQuitAtHardLiquor(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff, expansion: OPTION_FISTFUL_OF_CARDS_ONLY);
        $this->beginTheQuittersTurnUnder(CARD_HARD_LIQUOR, fn() => $this->hp($quitter, 2));
        $this->assertState('hardLiquor', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('hardLiquor', $this->after($quitter));
    }

    #[DataProvider('quitters')]
    public function testQuitAtTheRanch(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff, expansion: OPTION_FISTFUL_OF_CARDS_ONLY);
        $this->beginTheQuittersTurnUnder(CARD_RANCH);
        $this->assertState('ranch', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('ranch', $this->after($quitter));
    }

    #[DataProvider('quitters')]
    public function testQuitAtPeyote(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff, expansion: OPTION_FISTFUL_OF_CARDS_ONLY);
        $this->beginTheQuittersTurnUnder(CARD_PEYOTE);
        $this->assertState('peyote', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('peyote', $this->after($quitter));
    }

    #[DataProvider('quitters')]
    public function testQuitAtBloodBrothers(int $quitter, int $sheriff): void
    {
        $this->table($quitter, $sheriff, expansion: OPTION_FISTFUL_OF_CARDS_ONLY);
        $this->beginTheQuittersTurnUnder(CARD_BLOOD_BROTHERS, fn() => $this->hp($this->after($quitter), 2));
        $this->assertState('bloodBrothers', seat: $quitter);

        $this->quit();

        $this->assertGoneAndThen('playCard', $this->after($quitter));
    }

    /** The framework doesn't call a player who quits while another one is to act */
    public function testTheGameEndsAtTheNextMoveAfterAWaitingSheriffQuits(): void
    {
        $this->table(1, 1);
        $attacker = $this->beginTheAttackersTurn();
        [$stagecoach] = $this->give($attacker, CARD_STAGECOACH);
        $this->h->arrange(fn() => Players::DB()->update(['player_zombie' => 1], $this->playerId(1)));

        $this->play($attacker, $stagecoach);

        $this->assertState('gameEnd');
        foreach (range(1, 4) as $seat) {
            [$role, $score] = $this->player($seat, fn($player) => [$player->getRole(), $player->getUiData()['score']]);
            $this->assertSame($role === OUTLAW ? 1 : 0, $score, "Score of seat {$seat}");
        }
    }

    public function testTheOtherPlayersOfAGatlingAreStillShotAt(): void
    {
        $this->table(2, 1);
        $this->give(2, CARD_MISSED);
        [$gatling] = $this->give(1, CARD_GATLING);
        $this->give(3, CARD_MISSED);
        $this->play(1, $gatling);
        $this->assertState('react', seat: 2);

        $this->quit();

        $this->assertGoneAndThen('react', 3);
    }

    public function testQuitWhileAnsweringADuelInTheirOwnTurn(): void
    {
        $this->table(2, 1);
        $this->beginTheQuittersTurn();
        [$duel] = $this->give(2, CARD_DUEL, CARD_BANG);
        [$bang] = $this->give(3, CARD_BANG);
        $this->play(2, $duel, target: 3);
        $this->react(3, $bang);
        $this->assertState('react', seat: 2);

        $this->quit();

        $this->assertGoneAndThen('playCard', 3);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Nobody holds a card; the quitter, unless they are the Sheriff, is an Outlaw. */
    private function table(int $quitter, int $sheriff, ?int $character = null, ?int $next = null, ?int $expansion = null): void
    {
        [$this->quitter, $this->sheriff] = [$quitter, $sheriff];
        $characters = [];
        if ($character !== null) {
            $characters[$quitter] = $character;
        }
        if ($next !== null) {
            $characters[$this->after($quitter)] = $next;
        }
        foreach ([SID_KETCHUM, WILLY_THE_KID, ROSE_DOOLAN, SLAB_THE_KILLER] as $i => $plain) {
            $characters[$i + 1] ??= $plain;
        }
        $this->newGame(
            options: $expansion === null ? [] : [OPTION_EXPANSIONS => $expansion],
            characters: $characters,
            roles: $quitter === $sheriff ? [$sheriff => SHERIFF] : [$sheriff => SHERIFF, $quitter => OUTLAW],
        );
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
    }

    private function after(int $seat, int $by = 1): int
    {
        return ($seat - 1 + $by) % 4 + 1;
    }

    private function beginTheQuittersTurn(): void
    {
        if ($this->quitter !== $this->sheriff) {
            $this->endTurn($this->sheriff);
        }
    }

    /** @param ?callable(): void $before */
    private function beginTheQuittersTurnUnder(int $event, ?callable $before = null): void
    {
        if ($this->quitter === $this->sheriff) {
            $this->revealToTheSheriff($event, $before);

            return;
        }
        $this->event($event);
        if ($before !== null) {
            $before();
        }
        $this->endTurn($this->sheriff);
    }

    /**
     * Once round the table, to have the card revealed as the next event.
     *
     * @param ?callable(): void $before arranges the table just before the reveal
     */
    private function revealToTheSheriff(int $event, ?callable $before = null): void
    {
        $this->event($event);
        $this->h->arrange(fn() => EventCards::insertOnTop(EventCards::getActive()->getId(), LOCATION_EVENTS_DECK));
        foreach (range(0, 3) as $by) {
            if ($by === 3 && $before !== null) {
                $before();
            }
            $this->endTurn($this->after($this->sheriff, $by));
        }
    }

    /** @return int the seat next to the quitter's whose turn it now is: the Sheriff, or else the one after them */
    private function beginTheAttackersTurn(): int
    {
        if ($this->quitter !== $this->sheriff) {
            return $this->sheriff;
        }
        $attacker = $this->after($this->sheriff);
        $this->endTurn($this->sheriff);
        if ($this->state() === 'drawCard') {
            $this->actAs($attacker, 'actDraw', ['selected' => LOCATION_DECK]);
        }

        return $attacker;
    }

    private function shoot(int $attacker): void
    {
        [$bang] = $this->give($attacker, CARD_BANG, CARD_MISSED);
        $this->play($attacker, $bang, target: $this->quitter);
    }

    private function seatToAct(): int
    {
        return $this->h->activePlayerId() - self::FIRST_PLAYER + 1;
    }

    private function quit(): void
    {
        $this->h->zombie($this->playerId($this->quitter));
    }

    private function assertGoneAndThen(string $state, int $seat): void
    {
        $this->assertTrue($this->player($this->quitter, fn($player) => $player->isEliminated()));
        $this->assertHand($this->quitter);
        $this->assertSame([], $this->cardsInPlay($this->quitter));
        if ($this->quitter !== $this->sheriff) {
            $this->assertState($state, seat: $seat);

            return;
        }
        $this->assertState('gameEnd');
        foreach (range(1, 4) as $s) {
            [$role, $score] = $this->player($s, fn($player) => [$player->getRole(), $player->getUiData()['score']]);
            $this->assertSame($role === OUTLAW ? 1 : 0, $score, "Score of seat {$s}");
        }
    }
}
