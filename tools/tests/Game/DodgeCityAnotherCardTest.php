<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\UserException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * Cards with the "discard another card" symbol: Whisky, Tequila and Springfield (DC p.2, Example 4). Seat 1 is the Sheriff,
 * with 5 life points; the others have 4.
 */
final class DodgeCityAnotherCardTest extends TestCase
{
    use PlaysTheGame;

    // ── The other card ───────────────────────────────────────────────────────

    #[DataProvider('cards')]
    public function testBothCardsAreDiscarded(int $card, ?int $target): void
    {
        $this->table();
        [$id, $other, $kept] = $this->give(1, $card, CARD_MISSED, CARD_BEER);

        $this->play(1, $id, target: $target, another: $other);

        $this->assertSame([$kept], $this->hand(1));
        $this->assertContains($id, $this->discardPile());
        $this->assertContains($other, $this->discardPile());
        $this->assertLog("plays {$this->dataName()}");
        $this->assertLog('discards Missed!');
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('cards')]
    public function testEveryOtherCardOfTheHandIsOffered(int $card, ?int $target): void
    {
        $this->table();
        [$id] = $this->give(1, $card);
        $others = $this->give(1, CARD_MISSED, CARD_BEER, CARD_BARREL);
        $this->inPlay(1, CARD_SCOPE, CARD_SOMBRERO);

        $this->assertEqualsCanonicalizing($others, $this->options(1)[$id]['additional_cards']);
        $this->assertSame([is_null($target) ? TARGET_NONE : TARGET_PLAYER], $this->options(1)[$id]['target_types']);
    }

    #[DataProvider('cards')]
    public function testItIsNotPlayedAlone(int $card, ?int $target): void
    {
        $this->table();
        [$id] = $this->give(1, $card);
        $this->inPlay(1, CARD_SCOPE);

        $this->assertNotOffered(1, $id);
        $this->assertRefused(fn() => $this->play(1, $id, target: $target));
        $this->assertRefused(fn() => $this->play(1, $id, target: $target, another: $id));
    }

    #[DataProvider('cards')]
    public function testAWrongOtherCardIsRefused(int $card, ?int $target): void
    {
        $this->table();
        [$id, $other] = $this->give(1, $card, CARD_MISSED);
        [$scope] = $this->inPlay(1, CARD_SCOPE);
        [$anothers] = $this->give(2, CARD_BEER);

        foreach ([null, $id, $scope, $anothers] as $wrong) {
            $this->assertRefused(fn() => $this->play(1, $id, target: $target, another: $wrong));
        }

        $this->assertEqualsCanonicalizing([$id, $other], $this->hand(1));
        $this->assertSame([$anothers], $this->hand(2));
        $this->assertSame([$scope], $this->cardsInPlay(1));
    }

    public static function cards(): array
    {
        return ['Whisky' => [CARD_WHISKY, null], 'Tequila' => [CARD_TEQUILA, 1], 'Springfield' => [CARD_SPRINGFIELD, 3]];
    }

    public function testACardWithoutTheSymbolIgnoresIt(): void
    {
        $this->table();
        $this->hp(1, 3);
        [$beer, $other] = $this->give(1, CARD_BEER, CARD_MISSED);

        $this->play(1, $beer, another: $other);

        $this->assertHp(1, 4);
        $this->assertSame([$other], $this->hand(1));
    }

    #[DataProvider('cards')]
    public function testSuzyLafayetteDrawsOnceForBothCards(int $card, ?int $target): void
    {
        $this->table(first: SUZY_LAFAYETTE);
        [$id, $other] = $this->give(1, $card, CARD_MISSED);
        [$next] = $this->stackDeck([CARD_BEER, CARD_JAIL]);

        $this->play(1, $id, target: $target, another: $other);

        $this->assertSame([$next], $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    // ── Whisky ───────────────────────────────────────────────────────────────

    #[DataProvider('drinkers')]
    public function testWhiskyGivesTwoLifePointsUpToTheMaximum(int $before, int $after, string $log): void
    {
        $this->table();
        $this->hp(1, $before);
        [$whisky, $other] = $this->give(1, CARD_WHISKY, CARD_MISSED, CARD_BEER);
        $this->assertSame($before === 5, isset($this->options(1)[$whisky]['confirmationMsg']));

        $this->play(1, $whisky, another: $other);

        $this->assertHp(1, $after);
        $this->assertLog($log);
    }

    public static function drinkers(): array
    {
        return [
            'two missing' => [3, 5, 'gains 2 life points'],
            'one missing' => [4, 5, 'gains a life point'],
            'none missing' => [5, 5, 'Whisky had no effect'],
        ];
    }

    // ── Tequila ──────────────────────────────────────────────────────────────

    #[DataProvider('seats')]
    public function testTequilaGivesALifePointToAnyPlayer(int $seat): void
    {
        $this->table();
        $this->hp($seat, 2);
        [$tequila, $other] = $this->give(1, CARD_TEQUILA, CARD_MISSED, CARD_BEER);
        $this->assertEqualsCanonicalizing(array_map($this->playerId(...), [1, 2, 3, 4]), $this->offeredTargets(1, $tequila));

        $this->play(1, $tequila, target: $seat, another: $other);

        foreach ([1 => 5, 2 => 4, 3 => 4, 4 => 4] as $each => $full) {
            $this->assertHp($each, $each === $seat ? 3 : $full);
        }
    }

    public static function seats(): array
    {
        return ['oneself' => [1], 'a neighbour' => [2], 'at distance 2' => [3]];
    }

    public function testTequilaForSomebodyAtFullLifeIsLost(): void
    {
        $this->table();
        [$tequila, $other] = $this->give(1, CARD_TEQUILA, CARD_MISSED, CARD_BEER);

        $this->play(1, $tequila, target: 2, another: $other);

        $this->assertHp(2, 4);
        $this->assertLog('Tequila had no effect');
    }

    public function testTequilaNeedsALivingTarget(): void
    {
        $this->table();
        $this->eliminate(3);
        [$tequila, $other] = $this->give(1, CARD_TEQUILA, CARD_MISSED);

        $this->assertRefused(fn() => $this->play(1, $tequila, another: $other));
        $this->assertRefused(fn() => $this->play(1, $tequila, target: 3, another: $other));
    }

    // ── Neither is a Beer ────────────────────────────────────────────────────

    /** DC FAQ Q08 */
    #[DataProvider('drinks')]
    public function testItWorksWithTwoPlayersLeft(int $card, ?int $target, int $hp): void
    {
        $this->table();
        $this->hp(1, 2);
        $this->eliminate(3);
        $this->eliminate(4);
        [$id, $other] = $this->give(1, $card, CARD_MISSED, CARD_BEER);

        $this->play(1, $id, target: $target, another: $other);

        $this->assertHp(1, $hp);
    }

    /** DC p.3, FAQ Q01 */
    #[TestWith([CARD_WHISKY], 'Whisky')]
    #[TestWith([CARD_TEQUILA], 'Tequila')]
    public function testItDoesNotSaveTheDying(int $card): void
    {
        $this->table();
        $this->hp(2, 1);
        $this->give(2, $card, CARD_JAIL);
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);

        $this->play(1, $bang, target: 2);
        $this->pass(2);

        $this->assertHp(2, 0);
    }

    public static function drinks(): array
    {
        return ['Whisky' => [CARD_WHISKY, null, 4], 'Tequila' => [CARD_TEQUILA, 1, 3]];
    }

    // ── Springfield ──────────────────────────────────────────────────────────

    public function testSpringfieldReachesAnybodyElse(): void
    {
        $this->table();
        $this->inPlay(3, CARD_MUSTANG, CARD_HIDEOUT);
        [$springfield, $other] = $this->give(1, CARD_SPRINGFIELD, CARD_MISSED, CARD_BEER);
        $this->assertEqualsCanonicalizing(array_map($this->playerId(...), [2, 3, 4]), $this->offeredTargets(1, $springfield));
        $this->assertRefused(fn() => $this->play(1, $springfield, target: 1, another: $other));

        $this->play(1, $springfield, target: 3, another: $other);

        $this->assertHp(3, 3);
    }

    public function testSpringfieldGoesWithTheBangOfTheTurn(): void
    {
        $this->table();
        [$springfield, $other, $bang] = $this->give(1, CARD_SPRINGFIELD, CARD_MISSED, CARD_BANG, CARD_BEER);

        $this->play(1, $springfield, target: 2, another: $other);
        $this->play(1, $bang, target: 2);

        $this->assertHp(2, 2);
    }

    public function testABangDiscardedWithItIsNotTheBangOfTheTurn(): void
    {
        $this->table();
        [$springfield, $discarded, $bang] = $this->give(1, CARD_SPRINGFIELD, CARD_BANG, CARD_BANG, CARD_BEER);

        $this->play(1, $springfield, target: 2, another: $discarded);
        $this->assertHp(2, 3);
        $this->play(1, $bang, target: 2);

        $this->assertHp(2, 2);
    }

    /** DC FAQ Q04 */
    public function testOneMissedAnswersSpringfieldOfSlabTheKiller(): void
    {
        $this->table(first: SLAB_THE_KILLER);
        [$springfield, $other] = $this->give(1, CARD_SPRINGFIELD, CARD_JAIL, CARD_BEER);
        [$missed, $kept] = $this->give(2, CARD_MISSED, CARD_MISSED);
        $this->play(1, $springfield, target: 2, another: $other);
        $this->assertState('react', seat: 2);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
        $this->assertSame([$kept], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    /** DC FAQ Q02 */
    public function testABarrelWorksAgainstSpringfield(): void
    {
        $this->table();
        [$springfield, $other] = $this->give(1, CARD_SPRINGFIELD, CARD_MISSED, CARD_BEER);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->stackDeck(['9H']);
        $this->play(1, $springfield, target: 2, another: $other);

        $this->react(2, $barrel);

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    // ── Law Of The West ──────────────────────────────────────────────────────

    public function testTheHighlightedCardMayBeTheOtherCard(): void
    {
        [$saloon, $forced] = $this->lawOfTheWest(CARD_BARREL);
        [$whisky] = $this->give(2, CARD_WHISKY);
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);

        $this->play(2, $whisky, another: $forced);

        $this->assertSame([$saloon], $this->hand(2));
        $this->endTurn(2);
        $this->assertState('playCard', seat: 3);
    }

    public function testAHighlightedWhiskyMustBePlayed(): void
    {
        [$saloon, $whisky] = $this->lawOfTheWest(CARD_WHISKY);
        $this->give(2, CARD_MISSED);
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);

        $this->play(2, $whisky, another: $saloon);

        $this->endTurn(2);
        $this->assertState('playCard', seat: 3);
    }

    public function testAHighlightedWhiskyLeftAloneNoLongerHoldsTheTurn(): void
    {
        [$saloon, $whisky] = $this->lawOfTheWest(CARD_WHISKY);

        $this->play(2, $saloon);
        $this->assertSame([$whisky], $this->hand(2));
        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
    }

    public function testSidKetchumDiscardsAllThatCouldGoWithAHighlightedWhisky(): void
    {
        [$saloon, $whisky] = $this->lawOfTheWest(CARD_WHISKY, SID_KETCHUM);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);

        $this->useAbility(2, $saloon, $missed);
        $this->assertSame([$whisky], $this->hand(2));
        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** @param array<int, int> $options */
    private function table(int $first = VULTURE_SAM, int $second = WILLY_THE_KID, array $options = []): void
    {
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options, characters: [
            1 => $first, 2 => $second, 3 => LUCKY_DUKE, 4 => CALAMITY_JANET,
        ]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
    }

    /** @return list<int> the two cards seat 2 has in their turn: a Saloon and the highlighted one */
    private function lawOfTheWest(int $highlighted, int $second = WILLY_THE_KID): array
    {
        $this->table(second: $second, options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY]);
        $this->event(CARD_LAW_OF_THE_WEST);
        $cards = $this->stackDeck([CARD_SALOON, $highlighted]);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 2);

        return $cards;
    }
}
