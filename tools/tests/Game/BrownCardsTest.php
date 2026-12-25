<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Bang\Managers\Cards;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The brown cards of the base game, as the rulebook describes them. Seat 1 is the Sheriff with 5 life points, the others
 * have 4. The distance from seat 1 to seat 3 is 2, to seats 2 and 4 it is 1. Nobody's ability touches these rules.
 */
final class BrownCardsTest extends TestCase
{
    use PlaysTheGame;

    // ── BANG! and Missed! ────────────────────────────────────────────────────

    public function testABangThatIsNotAnsweredTakesOneLifePoint(): void
    {
        $this->table();
        [$bang] = $this->give(1, CARD_BANG);
        $this->give(2, CARD_BEER);
        $this->play(1, $bang, target: 2);
        $this->assertState('react', seat: 2);

        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertHand(2, CARD_BEER);
        $this->assertContains($bang, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    public function testMissedCancelsABang(): void
    {
        $this->table();
        [$bang] = $this->give(1, CARD_BANG);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->play(1, $bang, target: 2);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
        $this->assertHand(2);
        $this->assertContains($missed, $this->discardPile());
        $this->assertContains($bang, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    public function testMissedIsNotPlayedInItsOwnersTurn(): void
    {
        $this->table();
        [$missed] = $this->give(1, CARD_MISSED);

        $this->assertNotOffered(1, $missed);
        $this->assertRefused(fn() => $this->play(1, $missed), VisibleSystemException::class);
    }

    public function testOnlyOneBangIsPlayedInATurn(): void
    {
        $this->table();
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG);
        $this->play(1, $first, target: 2);

        $this->assertNotOffered(1, $second);
        $this->assertRefused(fn() => $this->play(1, $second, target: 4), VisibleSystemException::class);
        $this->assertHp(4, 4);
    }

    // ── Gatling ──────────────────────────────────────────────────────────────

    public function testGatlingShootsEveryOtherPlayerAtAnyDistance(): void
    {
        $this->table();
        [$gatling] = $this->give(1, CARD_GATLING);
        [$missed] = $this->give(3, CARD_MISSED);
        $this->give(2, CARD_BEER);
        $this->give(4, CARD_BEER);

        $this->play(1, $gatling);
        $this->assertState('react', seat: 2);
        $this->pass(2);
        $this->assertState('react', seat: 3);
        $this->react(3, $missed);
        $this->assertState('react', seat: 4);
        $this->pass(4);

        $this->assertHp(1, 5);
        $this->assertHp(2, 3);
        $this->assertHp(3, 4);
        $this->assertHp(4, 3);
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('ordersOfBangAndGatling')]
    public function testGatlingIsNotTheBangOfTheTurn(array $order): void
    {
        $this->table();
        $ids = array_combine($order, $this->give(1, ...$order));

        foreach ($order as $card) {
            $this->play(1, $ids[$card], target: $card === CARD_BANG ? 2 : null);
        }

        $this->assertHp(2, 2);
        $this->assertHp(3, 3);
    }

    public static function ordersOfBangAndGatling(): array
    {
        return ['BANG! first' => [[CARD_BANG, CARD_GATLING]], 'Gatling first' => [[CARD_GATLING, CARD_BANG]]];
    }

    // ── Indians! ─────────────────────────────────────────────────────────────

    public function testIndiansAreAnsweredWithABangOrTakeALifePoint(): void
    {
        $this->table();
        [$indians] = $this->give(1, CARD_INDIANS);
        [$bang] = $this->give(2, CARD_BANG);
        $this->give(3, CARD_MISSED);

        $this->play(1, $indians);
        $this->assertState('react', seat: 2);
        $this->react(2, $bang);
        $this->assertState('react', seat: 3);
        $this->pass(3);

        $this->assertHp(1, 5);
        $this->assertHp(2, 4);
        $this->assertHp(3, 3);
        $this->assertHp(4, 3);
        $this->assertHand(2);
        $this->assertHand(3, CARD_MISSED);
        $this->assertContains($bang, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    // ── Duel ─────────────────────────────────────────────────────────────────

    public function testTheChallengedPlayerWhoDiscardsNoBangLosesTheDuel(): void
    {
        $this->table();
        [$duel] = $this->give(1, CARD_DUEL);
        $this->give(3, CARD_BEER);

        $this->play(1, $duel, target: 3);
        $this->assertState('react', seat: 3);
        $this->pass(3);

        $this->assertHp(1, 5);
        $this->assertHp(3, 3);
        $this->assertState('playCard', seat: 1);
    }

    public function testTheChallengerWhoDiscardsNoBangLosesTheDuel(): void
    {
        $this->table();
        [$duel] = $this->give(1, CARD_DUEL);
        [$bang] = $this->give(3, CARD_BANG);

        $this->play(1, $duel, target: 3);
        $this->react(3, $bang);
        $this->assertState('react', seat: 1);
        $this->pass(1);

        $this->assertHp(1, 4);
        $this->assertHp(3, 4);
        $this->assertState('playCard', seat: 1);
    }

    public function testADuelGoesOnUntilSomebodyDiscardsNoBang(): void
    {
        $this->table();
        [$duel, $first, $second, $unused] = $this->give(1, CARD_DUEL, CARD_BANG, CARD_BANG, CARD_BANG);
        $answers = $this->give(3, CARD_BANG, CARD_BANG, CARD_BANG);
        $this->play(1, $duel, target: 3);

        $this->react(3, $answers[0]);
        $this->react(1, $first);
        $this->react(3, $answers[1]);
        $this->react(1, $second);
        $this->react(3, $answers[2]);
        $this->assertState('react', seat: 1);
        $this->pass(1);

        $this->assertHp(1, 4);
        $this->assertHp(3, 4);
        $this->assertContains($unused, $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    public function testABangDiscardedInADuelIsNotTheBangOfTheTurn(): void
    {
        $this->table();
        [$duel, $inDuel, $after] = $this->give(1, CARD_DUEL, CARD_BANG, CARD_BANG);
        [$answer] = $this->give(3, CARD_BANG);
        $this->play(1, $duel, target: 3);
        $this->react(3, $answer);
        $this->react(1, $inDuel);

        $this->play(1, $after, target: 2);

        $this->assertHp(3, 3);
        $this->assertHp(2, 3);
    }

    // ── Beer and Saloon ──────────────────────────────────────────────────────

    public function testBeerGivesBackOneLifePoint(): void
    {
        $this->table();
        [$beer] = $this->give(1, CARD_BEER);
        $this->hp(1, 2);
        $this->hp(2, 2);

        $this->play(1, $beer);

        $this->assertHp(1, 3);
        $this->assertHp(2, 2);
        $this->assertContains($beer, $this->discardPile());
    }

    public function testBeerGivesNothingAtTheStartingLifePoints(): void
    {
        $this->table();
        [$beer] = $this->give(1, CARD_BEER);

        $this->play(1, $beer);

        $this->assertHp(1, 5);
        $this->assertContains($beer, $this->discardPile());
    }

    public function testBeerGivesNothingWhenTwoPlayersAreLeft(): void
    {
        $this->table();
        $this->eliminate(3);
        $this->eliminate(4);
        [$beer] = $this->give(1, CARD_BEER);
        $this->hp(1, 2);

        $this->play(1, $beer);

        $this->assertHp(1, 2);
        $this->assertContains($beer, $this->discardPile());
    }

    public function testBeerSavesFromTheLastHit(): void
    {
        $this->table();
        $this->eliminate(4);
        [$bang] = $this->give(1, CARD_BANG);
        [$beer] = $this->give(2, CARD_BEER);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->pass(2);
        $this->assertState('reactBeer', seat: 2);

        $this->react(2, $beer);

        $this->assertHp(2, 1);
        $this->assertHand(2);
        $this->assertState('playCard', seat: 1);
    }

    public function testBeerDoesNotSaveWhenTwoPlayersAreLeft(): void
    {
        $this->table();
        $this->eliminate(3);
        $this->eliminate(4);
        [$bang] = $this->give(1, CARD_BANG);
        $this->give(2, CARD_BEER);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);

        $this->pass(2);

        $this->assertSame(ST_GAME_END, $this->h->stateId());
    }

    public function testSaloonGivesEverybodyOneLifePointUpToTheirStartingOnes(): void
    {
        $this->table();
        [$saloon] = $this->give(1, CARD_SALOON);
        $this->hp(1, 3);
        $this->hp(2, 1);
        $this->hp(4, 3);

        $this->play(1, $saloon);

        $this->assertHp(1, 4);
        $this->assertHp(2, 2);
        $this->assertHp(3, 4);
        $this->assertHp(4, 4);
    }

    public function testSaloonDoesNotSaveFromTheLastHit(): void
    {
        $this->table();
        [$bang] = $this->give(1, CARD_BANG);
        $this->give(2, CARD_SALOON);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);

        $this->pass(2);

        $this->assertTrue($this->player(2, fn($player) => $player->isEliminated()));
        $this->assertState('playCard', seat: 1);
    }

    // ── Panic! and Cat Balou ─────────────────────────────────────────────────

    public function testPanicReachesOnlyDistanceOneWhateverTheWeapon(): void
    {
        $this->table();
        $this->inPlay(1, CARD_WINCHESTER);
        [$panic] = $this->give(1, CARD_PANIC);
        $this->give(2, CARD_BEER);
        $this->give(3, CARD_BEER);
        $this->give(4, CARD_BEER);

        $others = array_values(array_diff($this->offeredTargets(1, $panic), [$this->playerId(1)]));
        $this->assertEqualsCanonicalizing([$this->playerId(2), $this->playerId(4)], $others);
        $this->assertRefused(fn() => $this->play(1, $panic, target: 3), VisibleSystemException::class);
    }

    public function testPanicTakesACardFromAHand(): void
    {
        $this->table();
        [$panic] = $this->give(1, CARD_PANIC);
        [$beer] = $this->give(2, CARD_BEER);

        $this->play(1, $panic, target: 2);

        $this->assertHand(2);
        $this->assertContains($beer, $this->hand(1));
    }

    public function testPanicTakesACardInPlayIntoTheHand(): void
    {
        $this->table();
        [$panic] = $this->give(1, CARD_PANIC);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_BEER);

        $this->play(1, $panic, targetCard: $barrel);

        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($barrel, $this->hand(1));
        $this->assertHand(2, CARD_BEER);
    }

    public function testCatBalouDiscardsACardFromAHandAtAnyDistance(): void
    {
        $this->table();
        [$catBalou] = $this->give(1, CARD_CAT_BALOU);
        [$beer] = $this->give(3, CARD_BEER);

        $this->play(1, $catBalou, target: 3);

        $this->assertHand(3);
        $this->assertHand(1, CARD_MISSED);
        $this->assertContains($beer, $this->discardPile());
    }

    public function testCatBalouDiscardsACardInPlayAtAnyDistance(): void
    {
        $this->table();
        [$catBalou] = $this->give(1, CARD_CAT_BALOU);
        [$barrel] = $this->inPlay(3, CARD_BARREL);
        $this->give(3, CARD_BEER);

        $this->play(1, $catBalou, targetCard: $barrel);

        $this->assertSame([], $this->cardsInPlay(3));
        $this->assertHand(3, CARD_BEER);
        $this->assertContains($barrel, $this->discardPile());
    }

    // ── Stagecoach and Wells Fargo ───────────────────────────────────────────

    #[DataProvider('cardsThatDraw')]
    public function testTheTopCardsOfTheDeckAreDrawn(int $card, int $amount): void
    {
        $this->table();
        [$id] = $this->give(1, $card);
        $spare = array_diff($this->hand(1), [$id]);
        $top = $this->stackDeck(array_slice([CARD_BANG, CARD_BEER, CARD_JAIL], 0, $amount));

        $this->play(1, $id);

        $this->assertEqualsCanonicalizing([...$spare, ...$top], $this->hand(1));
        $this->assertContains($id, $this->discardPile());
    }

    public static function cardsThatDraw(): array
    {
        return ['Stagecoach' => [CARD_STAGECOACH, 2], 'Wells Fargo' => [CARD_WELLS_FARGO, 3]];
    }

    // ── General Store ────────────────────────────────────────────────────────

    public function testEverybodyPicksFromTheGeneralStoreClockwiseFromWhoPlayedIt(): void
    {
        $this->table();
        $this->endTurn(1);
        [$store] = $this->give(2, CARD_GENERAL_STORE, CARD_MISSED);
        $cards = $this->stackDeck([CARD_BANG, CARD_BEER, CARD_JAIL, CARD_DUEL]);

        $this->play(2, $store);

        $this->assertEqualsCanonicalizing($cards, $this->selection());
        foreach ([2, 3, 4, 1] as $i => $seat) {
            $this->assertState('selectCard', seat: $seat);
            $this->select($seat, $cards[$i]);
            $this->assertContains($cards[$i], $this->hand($seat));
        }
        $this->assertSame([], $this->selection());
        $this->assertState('playCard', seat: 2);
    }

    public function testTheGeneralStoreRevealsNoCardForAPlayerWhoIsOut(): void
    {
        $this->table();
        $this->eliminate(3);
        [$store] = $this->give(1, CARD_GENERAL_STORE);
        $cards = $this->stackDeck([CARD_BANG, CARD_BEER, CARD_JAIL]);

        $this->play(1, $store);

        $this->assertEqualsCanonicalizing($cards, $this->selection());
        foreach ([1, 2, 4] as $i => $seat) {
            $this->assertState('selectCard', seat: $seat);
            $this->select($seat, $cards[$i]);
        }
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('preferences')]
    public function testTheLastCardOfTheGeneralStoreFollowsThePreference(int $preference, bool $isAsked): void
    {
        $this->table();
        $this->preferGeneralStore(4, $preference);
        [$store] = $this->give(1, CARD_GENERAL_STORE);
        $cards = $this->stackDeck([CARD_BANG, CARD_BEER, CARD_JAIL, CARD_DUEL]);
        $this->play(1, $store);

        foreach ([1, 2, 3] as $i => $seat) {
            $this->select($seat, $cards[$i]);
        }

        if ($isAsked) {
            $this->assertState('selectCard', seat: 4);
            $this->select(4, $cards[3]);
        }
        $this->assertContains($cards[3], $this->hand(4));
        $this->assertState('playCard', seat: 1);
    }

    public static function preferences(): array
    {
        return ['automatically' => [GENERAL_STORE_AUTO_PICK, false], 'manually' => [GENERAL_STORE_MANUAL_CHOOSE, true]];
    }

    public function testCardsOfOneKindAreTakenAutomatically(): void
    {
        $this->table();
        $this->preferGeneralStore(1, GENERAL_STORE_AUTO_PICK);
        $this->preferGeneralStore(2, GENERAL_STORE_MANUAL_CHOOSE);
        [$store] = $this->give(1, CARD_GENERAL_STORE);
        $this->stackDeck([CARD_BEER, CARD_BEER, CARD_BEER, CARD_BEER]);

        $this->play(1, $store);

        $this->assertHand(1, CARD_MISSED, CARD_BEER);
        $this->assertState('selectCard', seat: 2);
    }

    public function testCardsOfDifferentKindsAreChosenDespiteThePreference(): void
    {
        $this->table();
        $this->preferGeneralStore(1, GENERAL_STORE_AUTO_PICK);
        [$store] = $this->give(1, CARD_GENERAL_STORE);
        $this->stackDeck([CARD_BEER, CARD_BEER, CARD_BEER, CARD_JAIL]);

        $this->play(1, $store);

        $this->assertState('selectCard', seat: 1);
        $this->assertHand(1, CARD_MISSED);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(): void
    {
        $this->newGame(characters: [1 => VULTURE_SAM, 2 => WILLY_THE_KID, 3 => SLAB_THE_KILLER, 4 => CALAMITY_JANET]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    private function preferGeneralStore(int $seat, int $value): void
    {
        $this->actAs($seat, 'actChangePref', ['pref' => OPTION_GENERAL_STORE_LAST_CARD, 'value' => $value, 'silent' => true]);
    }

    /** @return array<int, ?array> card id => what the client is offered for it */
    private function options(int $seat): array
    {
        return array_column($this->player($seat, fn($player) => $player->getHandOptions())['cards'], 'options', 'id');
    }

    private function assertNotOffered(int $seat, int $id): void
    {
        $this->assertArrayNotHasKey($id, $this->options($seat));
    }

    /** @return list<int> player ids */
    private function offeredTargets(int $seat, int $id): array
    {
        return array_values($this->options($seat)[$id]['targets']);
    }

    /** @return list<int> */
    private function discardPile(): array
    {
        return $this->h->read(fn() => array_values(Cards::getInLocation(LOCATION_DISCARD)->getIds()));
    }

    /** @return list<int> */
    private function selection(): array
    {
        return $this->h->read(fn() => array_values(Cards::getSelection()->getIds()));
    }
}
