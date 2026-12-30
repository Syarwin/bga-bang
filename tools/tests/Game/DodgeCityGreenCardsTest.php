<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use BgaTools\Harness\Db;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Green cards are put in front of their player and used from the next turn on (DC p.2): Sombrero, Ten Gallon Hat and
 * Iron Plate, each a Missed! (DC p.3), Canteen and Pony Express in their owner's turn. Seat 1 is the Sheriff.
 */
final class DodgeCityGreenCardsTest extends TestCase
{
    use PlaysTheGame;

    // ── Putting one in play ──────────────────────────────────────────────────

    #[DataProvider('greenMissed')]
    public function testAGreenCardIsPutInFrontOfItsPlayer(int $card): void
    {
        $this->table();
        [$id] = $this->give(1, $card);

        $this->play(1, $id);

        $this->assertSame([$id], $this->cardsInPlay(1));
        $this->assertNotContains($id, $this->hand(1));
        $played = array_values(array_filter($this->sent, fn(array $n) => $n['type'] === 'cardPlayed'))[0]['args'];
        $this->assertSame([LOCATION_INPLAY, true], [$played['target'], $played['isWaiting']]);
        $this->assertState('playCard', seat: 1);
    }

    public static function greenMissed(): array
    {
        return ['Sombrero' => [CARD_SOMBRERO], 'Ten Gallon Hat' => [CARD_TEN_GALLON_HAT], 'Iron Plate' => [CARD_IRON_PLATE]];
    }

    public function testNobodyHasTwoIronPlatesInPlay(): void
    {
        $this->table();
        $this->inPlay(1, CARD_IRON_PLATE);
        [$second] = $this->give(1, CARD_IRON_PLATE);

        $this->assertNotOffered(1, $second);
    }

    public function testTheJudgeLetsNoGreenCardIntoPlayButThoseThereWork(): void
    {
        $this->table(CARD_JUDGE);
        [$held, $bang] = $this->give(1, CARD_IRON_PLATE, CARD_BANG);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        $this->assertNotOffered(1, $held);

        $this->play(1, $bang, target: 2);
        $this->react(2, $sombrero);

        $this->assertHp(2, 4);
    }

    // ── Waiting for the next turn ────────────────────────────────────────────

    /** DC p.2, Example 1 */
    public function testAGreenCardIsReadyInTheNextPlayersTurn(): void
    {
        $this->table();
        [$sombrero] = $this->give(1, CARD_SOMBRERO);
        [$bang] = $this->stackDeck([CARD_BANG, CARD_JAIL]);

        $this->play(1, $sombrero);
        $this->assertSame([], $this->usable(1));
        $this->assertSame([$sombrero], $this->shownAsWaiting());
        $this->endTurn(1);
        $this->assertSame([$sombrero], $this->usable(1));
        $this->assertSame([], $this->shownAsWaiting());
        $this->assertContains('greenCardsReady', array_column($this->sent, 'type'));
        $this->play(2, $bang, target: 1);
        $this->react(1, $sombrero);

        $this->assertHp(1, 5);
        $this->assertSame([], $this->cardsInPlay(1));
        $this->assertContains($sombrero, $this->discardPile());
        $this->assertLog('uses Sombrero');
        $this->assertState('playCard', seat: 2);
    }

    public function testATurnWithoutAGreenCardBeforeItSaysNothingAboutThem(): void
    {
        $this->table();

        $this->endTurn(1);

        $this->assertNotContains('greenCardsReady', array_column($this->sent, 'type'));
    }

    public function testATakenGreenCardIsPlayedAgainAndWaits(): void
    {
        $this->table();
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        [$panic] = $this->give(1, CARD_PANIC);
        $this->assertSame([$sombrero], $this->usable(2));

        $this->play(1, $panic, targetCard: $sombrero);
        $this->assertContains($sombrero, $this->hand(1));
        $this->play(1, $sombrero);

        $this->assertSame([$sombrero], $this->cardsInPlay(1));
        $this->assertSame([], $this->usable(1));
    }

    /** Once it has left the table, its id could give away a card of the deck or of a hand. */
    public function testAGreenCardThatLeftTheTableIsNoLongerNamedAsWaiting(): void
    {
        $this->table();
        [$sombrero, $catBalou] = $this->give(1, CARD_SOMBRERO, CARD_CAT_BALOU);

        $this->play(1, $sombrero);
        $this->play(1, $catBalou, targetCard: $sombrero);

        $this->assertContains($sombrero, $this->discardPile());
        $this->assertSame([], $this->shownAsWaiting());
    }

    public function testATableFromBeforeGreenCardsGoesOn(): void
    {
        $this->newGame();
        Db::query("DELETE FROM `global_variables` WHERE `name` = 'greenPlayedThisTurn'");

        $this->emptyHand(1);
        $this->give(1, CARD_MISSED);
        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertArrayNotHasKey('greenNotReady', $this->h->loadPage($this->playerId(1))['gamedatas']);
    }

    // ── As a Missed! ─────────────────────────────────────────────────────────

    #[DataProvider('greenMissed')]
    public function testAGreenMissedCancelsABangWithAnEmptyHand(int $card): void
    {
        $this->table();
        [$id] = $this->inPlay(2, $card);
        $this->shoot();

        $this->react(2, $id);

        $this->assertHp(2, 4);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($id, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    public function testAGreenMissedCanBeKept(): void
    {
        $this->table();
        [$id] = $this->inPlay(2, CARD_SOMBRERO);
        $this->shoot();

        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertSame([$id], $this->cardsInPlay(2));
    }

    public function testAGreenMissedAnswersGatling(): void
    {
        $this->table();
        [$sombrero] = $this->inPlay(3, CARD_SOMBRERO);
        [$gatling] = $this->give(1, CARD_GATLING);
        $this->play(1, $gatling);

        $this->react(3, $sombrero);

        $this->assertHp(2, 3);
        $this->assertHp(3, 4);
        $this->assertHp(4, 3);
    }

    #[DataProvider('attacksAMissedDoesNotAnswer')]
    public function testAGreenMissedDoesNotAnswer(int $attack, ?int $target): void
    {
        $this->table();
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        $this->give(2, CARD_BANG);
        [$id] = $this->give(1, $attack);
        $this->play(1, $id, target: $target);

        $this->assertRefused(fn() => $this->react(2, $sombrero));

        $this->assertSame([$sombrero], $this->cardsInPlay(2));
    }

    public static function attacksAMissedDoesNotAnswer(): array
    {
        return ['a Duel' => [CARD_DUEL, 2], 'Indians!' => [CARD_INDIANS, null]];
    }

    public function testAnothersGreenMissedIsRefused(): void
    {
        $this->table();
        $this->inPlay(2, CARD_SOMBRERO);
        [$foreign] = $this->inPlay(3, CARD_IRON_PLATE);
        $this->shoot();

        $this->assertRefused(fn() => $this->react(2, $foreign));
    }

    public function testSlabTheKillerIsAnsweredWithAGreenMissedAndOneFromTheHand(): void
    {
        $this->table(first: SLAB_THE_KILLER);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->shoot();

        $this->react(2, $sombrero, $missed);

        $this->assertHp(2, 4);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertSame([], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public function testOneGreenMissedIsNotEnoughForSlabTheKiller(): void
    {
        $this->table(first: SLAB_THE_KILLER);
        [$sombrero, $plate] = $this->inPlay(2, CARD_SOMBRERO, CARD_IRON_PLATE);
        $this->shoot();

        $this->react(2, $sombrero);
        $this->assertState('react', seat: 2);
        $this->assertSame([$plate], $this->cardsInPlay(2));
        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertSame([$plate], $this->cardsInPlay(2));
    }

    public function testSuzyLafayetteWithAnotherCardInHandCanUseTwoGreenMissedAtOnce(): void
    {
        $this->table(first: SLAB_THE_KILLER, second: SUZY_LAFAYETTE);
        $green = $this->inPlay(2, CARD_SOMBRERO, CARD_IRON_PLATE);
        [$beer] = $this->give(2, CARD_BEER);
        $this->shoot();

        $offered = $this->h->loadPage($this->playerId(2))['args']['_private']['cards'];
        $this->assertSame([2, 2], array_column($offered, 'amount'));
        $this->react(2, ...$green);

        $this->assertHp(2, 4);
        $this->assertSame([$beer], $this->hand(2));
    }

    // ── In their owner's turn ────────────────────────────────────────────────

    public function testCanteenGivesALifePoint(): void
    {
        $this->table();
        [$canteen] = $this->inPlay(1, CARD_CANTEEN);
        $this->hp(1, 3);

        $this->play(1, $canteen);

        $this->assertHp(1, 4);
        $this->assertSame([], $this->cardsInPlay(1));
        $this->assertContains($canteen, $this->discardPile());
        $this->assertLog('uses Canteen');
        $played = array_values(array_filter($this->sent, fn(array $n) => $n['type'] === 'cardPlayed'))[0]['args'];
        $this->assertSame(LOCATION_DISCARD, $played['target']);
        $this->assertArrayNotHasKey('isWaiting', $played);
        $this->assertState('playCard', seat: 1);
    }

    public function testPonyExpressDrawsThreeCards(): void
    {
        $this->table();
        [$ponyExpress] = $this->inPlay(1, CARD_PONY_EXPRESS);
        $held = $this->hand(1);
        $next = $this->stackDeck([CARD_BANG, CARD_BEER, CARD_JAIL]);

        $this->play(1, $ponyExpress);

        $this->assertEqualsCanonicalizing([...$held, ...$next], $this->hand(1));
        $this->assertContains($ponyExpress, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('greenForTheOwnTurn')]
    public function testAGreenCardIsNotUsedInTheTurnItWasPlayed(int $card): void
    {
        $this->table();
        [$id] = $this->give(1, $card);
        $this->play(1, $id);

        $this->assertNotOffered(1, $id);
        $this->assertRefused(fn() => $this->play(1, $id));
        foreach (range(1, 4) as $seat) {
            $this->give($seat, CARD_MISSED);
            $this->endTurn($seat);
        }

        $this->assertState('playCard', seat: 1);
        $this->play(1, $id);
        $this->assertContains($id, $this->discardPile());
    }

    public static function greenForTheOwnTurn(): array
    {
        return ['Canteen' => [CARD_CANTEEN], 'Pony Express' => [CARD_PONY_EXPRESS]];
    }

    public function testAnothersCanteenIsRefused(): void
    {
        $this->table();
        [$canteen] = $this->inPlay(2, CARD_CANTEEN);

        $this->assertRefused(fn() => $this->play(1, $canteen));
    }

    public function testAGreenMissedIsNotUsedInItsOwnersTurn(): void
    {
        $this->table();
        [$sombrero] = $this->inPlay(1, CARD_SOMBRERO);

        $this->assertNotOffered(1, $sombrero);
        $this->assertRefused(fn() => $this->play(1, $sombrero));
    }

    public function testCanteenAtFullLifeAsksFirstAndIsLost(): void
    {
        $this->table();
        [$canteen] = $this->inPlay(1, CARD_CANTEEN);
        $this->assertArrayHasKey('confirmationMsg', $this->options(1)[$canteen]);

        $this->play(1, $canteen);

        $this->assertHp(1, 5);
        $this->assertContains($canteen, $this->discardPile());
        $this->assertLog('Canteen had no effect');
    }

    /** DC FAQ Q08 */
    public function testCanteenWorksWithTwoPlayersLeft(): void
    {
        $this->table();
        [$canteen] = $this->inPlay(1, CARD_CANTEEN);
        $this->hp(1, 3);
        $this->eliminate(3);
        $this->eliminate(4);

        $this->play(1, $canteen);

        $this->assertHp(1, 4);
    }

    /** DC p.3, FAQ Q01 */
    public function testCanteenDoesNotSaveTheDying(): void
    {
        $this->table();
        [$canteen] = $this->inPlay(2, CARD_CANTEEN);
        [$beer] = $this->give(2, CARD_BEER);
        $this->hp(2, 1);
        $this->shoot();
        $this->assertRefused(fn() => $this->react(2, $canteen));
        $this->pass(2);

        $this->assertState('reactBeer', seat: 2);
        $this->assertRefused(fn() => $this->react(2, $canteen));
        $this->react(2, $beer);

        $this->assertHp(2, 1);
        $this->assertSame([$canteen], $this->cardsInPlay(2));
    }

    // ── When a turn ends by itself ───────────────────────────────────────────

    public function testATurnGoesOnWithAnEmptyHandWhileAGreenCardCanBeUsed(): void
    {
        $this->table();
        [$canteen] = $this->inPlay(1, CARD_CANTEEN);
        $this->hp(1, 2);

        $this->playTheLastCard();
        $this->assertState('playCard', seat: 1);
        $this->assertSame([], $this->hand(1));
        $this->play(1, $canteen);

        $this->assertHp(1, 4);
        $this->assertLog('does not have any cards in hand');
        $this->assertState('playCard', seat: 2);
    }

    public function testATurnCanBeEndedWithAnEmptyHandAndAGreenCardLeft(): void
    {
        $this->table();
        [$canteen] = $this->inPlay(1, CARD_CANTEEN);
        $this->playTheLastCard();

        $this->endTurn(1);

        $this->assertSame([$canteen], $this->cardsInPlay(1));
        $this->assertState('playCard', seat: 2);
    }

    public function testPonyExpressRefillsAnEmptyHand(): void
    {
        $this->table();
        [$ponyExpress] = $this->inPlay(1, CARD_PONY_EXPRESS);
        $this->playTheLastCard();

        $this->play(1, $ponyExpress);

        $this->assertCount(3, $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('greenThatCannotBeUsedNow')]
    public function testATurnEndsWithAnEmptyHandWhenNoGreenCardCanBeUsed(int $card, bool $isPlayedNow, ?int $event = null): void
    {
        $this->table($event);
        if ($isPlayedNow) {
            [$id] = $this->give(1, $card);
            $this->play(1, $id);
        } else {
            [$id] = $this->inPlay(1, $card);
        }

        $this->playTheLastCard();

        $this->assertSame([$id], $this->cardsInPlay(1));
        $this->assertState('playCard', seat: 2);
    }

    public static function greenThatCannotBeUsedNow(): array
    {
        return [
            'a Sombrero' => [CARD_SOMBRERO, false],
            'a Canteen played this turn' => [CARD_CANTEEN, true],
            'a Canteen under Lasso' => [CARD_CANTEEN, false, CARD_LASSO],
        ];
    }

    // ── Other cards and events ───────────────────────────────────────────────

    public function testCatBalouDiscardsAGreenCard(): void
    {
        $this->table();
        [$plate] = $this->inPlay(2, CARD_IRON_PLATE);
        [$catBalou] = $this->give(1, CARD_CAT_BALOU);

        $this->play(1, $catBalou, targetCard: $plate);

        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($plate, $this->discardPile());
    }

    public function testUnderLassoAGreenMissedDoesNothing(): void
    {
        $this->table(CARD_LASSO);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);

        $this->shoot();

        $this->assertHp(2, 3);
        $this->assertSame([$sombrero], $this->cardsInPlay(2));
        $this->assertState('playCard', seat: 1);
    }

    /** Their text: "a blue card" */
    public function testTheDaltonsTakeNoGreenCard(): void
    {
        $this->table(CARD_DALTONS);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        [$plate, $barrel] = $this->inPlay(3, CARD_IRON_PLATE, CARD_BARREL);

        $this->reveal(CARD_DALTONS);

        $this->assertSame([$sombrero], $this->cardsInPlay(2));
        $this->assertSame([$plate], $this->cardsInPlay(3));
        $this->assertContains($barrel, $this->discardPile());
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(?int $event = null, int $first = VULTURE_SAM, int $second = WILLY_THE_KID): void
    {
        $events = match ($event) {
            null => [],
            CARD_DALTONS => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY],
            default => [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY],
        };
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $events, characters: [
            1 => $first, 2 => $second, 3 => ROSE_DOOLAN, 4 => CALAMITY_JANET,
        ]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
        if ($event !== null && $event !== CARD_DALTONS) {
            $this->event($event);
        }
    }

    /** Seat 1 drinks a Beer, the only card in their hand. */
    private function playTheLastCard(): void
    {
        $this->emptyHand(1);
        [$beer] = $this->give(1, CARD_BEER);
        $this->play(1, $beer);
    }

    /** Seat 1 plays a BANG! at seat 2. */
    private function shoot(): void
    {
        [$bang] = $this->give(1, CARD_BANG);
        $this->play(1, $bang, target: 2);
    }

    /** @return list<int> */
    private function usable(int $seat): array
    {
        return $this->player($seat, fn($player) => array_values($player->getUsableGreenCards()->getIds()));
    }

    /** @return list<int> what a reloaded page dims */
    private function shownAsWaiting(): array
    {
        return $this->h->loadPage($this->playerId(3))['gamedatas']['greenNotReady'];
    }
}
