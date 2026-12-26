<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\Players;
use Bga\GameFramework\VisibleSystemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The blue cards of the base game and the distance between players, as the rulebook describes them. Seat 1 is the
 * Sheriff with 5 life points, the others have 4. At a table of four the distance from seat 1 to seat 3 is 2, to seats 2
 * and 4 it is 1. Nobody's ability touches these rules, but for Paul Regret where a distance above 3 is needed.
 */
final class BlueCardsTest extends TestCase
{
    use PlaysTheGame;

    // ── Weapons ──────────────────────────────────────────────────────────────

    /**
     * Of seven players, seats 2 to 7 are at distance 1, 2, 3, 4, 2 and 1: seat 5 is Paul Regret, one further than he
     * sits. A Mustang takes its seat one further still.
     *
     * @param list<int> $mustangs  seats with a Mustang
     * @param list<int> $reachable seats
     */
    #[DataProvider('weapons')]
    public function testAWeaponReachesItsRangeAndNoFurther(?int $weapon, array $mustangs, array $reachable): void
    {
        $this->sevenPlayers();
        foreach ($mustangs as $seat) {
            $this->inPlay($seat, CARD_MUSTANG);
        }
        if ($weapon !== null) {
            [$id] = $this->give(1, $weapon);
            $this->play(1, $id);
        }
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertEqualsCanonicalizing(array_map($this->playerId(...), $reachable), $this->offeredTargets(1, $bang));
    }

    public static function weapons(): array
    {
        return [
            'Colt .45, range 1' => [null, [], [2, 7]],
            'Volcanic, range 1' => [CARD_VOLCANIC, [], [2, 7]],
            'Schofield, range 2' => [CARD_SCHOFIELD, [], [2, 3, 6, 7]],
            'Remington, range 3' => [CARD_REMINGTON, [], [2, 3, 4, 6, 7]],
            'Rev. Carabine, range 4' => [CARD_REV_CARABINE, [4, 5], [2, 3, 4, 6, 7]],
            'Winchester, range 5' => [CARD_WINCHESTER, [4, 5], [2, 3, 4, 5, 6, 7]],
        ];
    }

    public function testANewWeaponTakesThePlaceOfTheOneInPlay(): void
    {
        $this->table();
        [$schofield, $remington] = $this->give(1, CARD_SCHOFIELD, CARD_REMINGTON);
        $this->play(1, $schofield);

        $this->play(1, $remington);

        $this->assertSame([$remington], $this->cardsInPlay(1));
        $this->assertContains($schofield, $this->discardPile());
    }

    public function testAShorterWeaponShortensTheReach(): void
    {
        $this->table();
        $this->inPlay(1, CARD_SCHOFIELD);
        [$volcanic, $bang] = $this->give(1, CARD_VOLCANIC, CARD_BANG);

        $this->play(1, $volcanic);

        $this->assertNotContains($this->playerId(3), $this->offeredTargets(1, $bang));
    }

    // ── Volcanic ─────────────────────────────────────────────────────────────

    public function testVolcanicAllowsAnyNumberOfBangs(): void
    {
        $this->table();
        [$volcanic, $first, $second, $third] = $this->give(1, CARD_VOLCANIC, CARD_BANG, CARD_BANG, CARD_BANG);
        $this->play(1, $volcanic);

        $this->play(1, $first, target: 2);
        $this->play(1, $second, target: 2);
        $this->play(1, $third, target: 4);

        $this->assertHp(2, 2);
        $this->assertHp(4, 3);
    }

    public function testVolcanicPlayedAfterTheBangOfTheTurnAllowsMore(): void
    {
        $this->table();
        [$first, $volcanic, $second] = $this->give(1, CARD_BANG, CARD_VOLCANIC, CARD_BANG);
        $this->play(1, $first, target: 2);
        $this->assertNotOffered(1, $second);

        $this->play(1, $volcanic);
        $this->play(1, $second, target: 2);

        $this->assertHp(2, 2);
    }

    public function testNoMoreBangsOnceVolcanicIsReplaced(): void
    {
        $this->table();
        $this->inPlay(1, CARD_VOLCANIC);
        [$first, $schofield, $second] = $this->give(1, CARD_BANG, CARD_SCHOFIELD, CARD_BANG);
        $this->play(1, $first, target: 2);

        $this->play(1, $schofield);

        $this->assertNotOffered(1, $second);
        $this->assertRefused(fn() => $this->play(1, $second, target: 2), VisibleSystemException::class);
    }

    // ── Scope, Mustang and distance ──────────────────────────────────────────

    public function testScopeBringsTheOthersOneCloser(): void
    {
        $this->table();
        [$scope, $bang, $panic] = $this->give(1, CARD_SCOPE, CARD_BANG, CARD_PANIC);
        $this->give(3, CARD_BEER);

        $this->play(1, $scope);

        $this->assertContains($this->playerId(3), $this->offeredTargets(1, $bang));
        $this->assertContains($this->playerId(3), $this->offeredTargets(1, $panic));
        $this->assertSame(1, $this->distance(1, 3));
        $this->assertSame(2, $this->distance(3, 1));
    }

    public function testMustangTakesItsOwnerOneFurtherFromTheOthers(): void
    {
        $this->table();
        $this->inPlay(2, CARD_MUSTANG);
        [$bang, $panic] = $this->give(1, CARD_BANG, CARD_PANIC);

        $this->assertNotContains($this->playerId(2), $this->offeredTargets(1, $bang));
        $this->assertNotContains($this->playerId(2), $this->offeredTargets(1, $panic));
        $this->assertSame(2, $this->distance(1, 2));
        $this->assertSame(1, $this->distance(2, 1));
    }

    public function testScopeAndMustangCancelEachOtherOut(): void
    {
        $this->table();
        $this->inPlay(1, CARD_SCOPE);
        $this->inPlay(3, CARD_MUSTANG);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertSame(2, $this->distance(1, 3));
        $this->assertNotContains($this->playerId(3), $this->offeredTargets(1, $bang));
    }

    public function testNoDistanceIsShorterThanOne(): void
    {
        $this->newGame(characters: [1 => VULTURE_SAM, 2 => ROSE_DOOLAN, 3 => SLAB_THE_KILLER, 4 => CALAMITY_JANET]);
        $this->emptyHands(4);
        $this->inPlay(1, CARD_SCOPE);

        $this->assertSame(1, $this->distance(1, 2));
        $this->assertSame(1, $this->distance(2, 1));
        $this->assertSame(1, $this->h->read(fn() => Players::getDistances())[$this->playerId(2)][$this->playerId(3)]);
    }

    public function testAPlayerWhoIsOutIsNotCountedInTheDistance(): void
    {
        $this->table();
        [$bang] = $this->give(1, CARD_BANG);
        $this->assertNotContains($this->playerId(3), $this->offeredTargets(1, $bang));

        $this->eliminate(2);

        $this->assertSame(1, $this->distance(1, 3));
        $this->assertEqualsCanonicalizing([$this->playerId(3), $this->playerId(4)], $this->offeredTargets(1, $bang));
    }

    // ── No two alike ─────────────────────────────────────────────────────────

    #[DataProvider('cardsWithSeveralCopies')]
    public function testASecondCardOfTheSameNameIsNotPutInPlay(int $card): void
    {
        $this->table();
        [$first, $second] = $this->give(1, $card, $card);
        $this->play(1, $first);

        $this->assertNotOffered(1, $second);
        $this->assertRefused(fn() => $this->play(1, $second), VisibleSystemException::class);
        $this->assertSame([$first], $this->cardsInPlay(1));
    }

    public static function cardsWithSeveralCopies(): array
    {
        return [
            'Barrel' => [CARD_BARREL],
            'Mustang' => [CARD_MUSTANG],
            'Schofield' => [CARD_SCHOFIELD],
            'Volcanic' => [CARD_VOLCANIC],
        ];
    }

    // ── Barrel ───────────────────────────────────────────────────────────────

    public function testBarrelOnHeartsCancelsABang(): void
    {
        [$barrel] = $this->shootAtABarrel();
        [$flipped] = $this->stackDeck(['QH']);

        $this->react(2, $barrel);

        $this->assertHp(2, 4);
        $this->assertSame([$barrel], $this->cardsInPlay(2));
        $this->assertContains($flipped, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('cardsThatAreNoHeart')]
    public function testBarrelOnAnotherSuitLeavesTheBangToAnswer(string $card): void
    {
        [$barrel, $missed] = $this->shootAtABarrel(CARD_MISSED);
        [$flipped] = $this->stackDeck([$card]);

        $this->react(2, $barrel);

        $this->assertState('react', seat: 2);
        $this->assertContains($flipped, $this->discardPile());
        $this->react(2, $missed);
        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    public static function cardsThatAreNoHeart(): array
    {
        return ['Spades' => ['8S'], 'Clubs' => ['2C'], 'Diamonds' => ['8D']];
    }

    public function testAFailedBarrelDoesNotSaveFromTheBang(): void
    {
        [$barrel] = $this->shootAtABarrel(CARD_BEER);
        $this->stackDeck(['2S']);
        $this->react(2, $barrel);

        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertSame([$barrel], $this->cardsInPlay(2));
    }

    public function testBarrelAnswersGatling(): void
    {
        $this->table();
        [$gatling] = $this->give(1, CARD_GATLING);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_BEER);
        $this->play(1, $gatling);
        $this->stackDeck(['QH']);

        $this->react(2, $barrel);

        $this->assertHp(2, 4);
    }

    public function testBarrelAnswersEveryNewAttack(): void
    {
        $this->table();
        $this->inPlay(1, CARD_VOLCANIC);
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_BEER);
        $this->stackDeck(['QH', 'KH']);

        foreach ([$first, $second] as $bang) {
            $this->play(1, $bang, target: 2);
            $this->react(2, $barrel);
        }

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    // ── Jail ─────────────────────────────────────────────────────────────────

    public function testJailIsPlayedOnAnybodyButTheSheriff(): void
    {
        $this->table();
        $this->endTurn(1);
        [$jail] = $this->give(2, CARD_JAIL);

        $this->assertEqualsCanonicalizing(array_map($this->playerId(...), [2, 3, 4]), $this->offeredTargets(2, $jail));
    }

    public function testAHeartLetsThePlayerOutOfJailForTheirTurn(): void
    {
        $this->table();
        [$jail] = $this->inPlay(2, CARD_JAIL);
        [$flipped, $first, $second] = $this->stackDeck(['QH', CARD_BANG, CARD_BEER]);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertEqualsCanonicalizing([$first, $second], $this->hand(2));
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($jail, $this->discardPile());
        $this->assertContains($flipped, $this->discardPile());
    }

    #[DataProvider('cardsThatAreNoHeart')]
    public function testAnotherSuitSkipsTheTurnOfThePlayerInJail(string $card): void
    {
        $this->table();
        [$jail] = $this->inPlay(2, CARD_JAIL);
        $this->stackDeck([$card]);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 3);
        $this->assertHand(2);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($jail, $this->discardPile());
    }

    public function testAPlayerInJailStillAnswersAShot(): void
    {
        $this->table();
        [$jail] = $this->inPlay(2, CARD_JAIL);
        [$bang] = $this->give(1, CARD_BANG);
        [$missed] = $this->give(2, CARD_MISSED);

        $this->play(1, $bang, target: 2);
        $this->react(2, $missed);

        $this->assertHp(2, 4);
        $this->assertSame([$jail], $this->cardsInPlay(2));
    }

    // ── Dynamite ─────────────────────────────────────────────────────────────

    public function testDynamiteWaitsForTheNextTurnOfWhoPlayedIt(): void
    {
        $this->table();
        [$dynamite] = $this->give(1, CARD_DYNAMITE);

        $this->play(1, $dynamite);

        $this->assertSame([$dynamite], $this->cardsInPlay(1));
        $this->assertState('playCard', seat: 1);
        $this->assertHp(1, 5);
    }

    #[DataProvider('cardsThatSetOffDynamite')]
    public function testDynamiteExplodesOnSpadesFromTwoToNine(string $card): void
    {
        $this->table();
        [$dynamite] = $this->inPlay(2, CARD_DYNAMITE);
        $this->stackDeck([$card]);

        $this->endTurn(1);

        $this->assertHp(2, 1);
        $this->assertContains($dynamite, $this->discardPile());
        $this->assertSame([], $this->cardsInPlay(3));
        $this->assertState('playCard', seat: 2);
    }

    public static function cardsThatSetOffDynamite(): array
    {
        return ['2 of Spades' => ['2S'], '9 of Spades' => ['9S']];
    }

    #[DataProvider('cardsThatDoNotSetOffDynamite')]
    public function testDynamiteThatDoesNotExplodePassesToTheLeft(string $card): void
    {
        $this->table();
        [$dynamite] = $this->inPlay(2, CARD_DYNAMITE);
        $this->stackDeck([$card]);

        $this->endTurn(1);

        $this->assertHp(2, 4);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertSame([$dynamite], $this->cardsInPlay(3));
        $this->assertState('playCard', seat: 2);
    }

    public static function cardsThatDoNotSetOffDynamite(): array
    {
        return ['10 of Spades' => ['10S'], 'Ace of Spades' => ['AS'], '2 of Clubs' => ['2C'], '4 of Hearts' => ['4H']];
    }

    public function testThePassedDynamiteIsDrawnForInTheNextTurn(): void
    {
        $this->table();
        $this->inPlay(2, CARD_DYNAMITE);
        $this->stackDeck(['2C', CARD_BEER, CARD_BEER, '2S']);
        $this->endTurn(1);

        $this->endTurn(2);

        $this->assertHp(3, 1);
        $this->assertState('playCard', seat: 3);
    }

    public function testDynamitePassesOverAPlayerWhoIsOut(): void
    {
        $this->table();
        $this->eliminate(3);
        [$dynamite] = $this->inPlay(2, CARD_DYNAMITE);
        $this->stackDeck(['2C']);

        $this->endTurn(1);

        $this->assertSame([$dynamite], $this->cardsInPlay(4));
    }

    public function testTwoBeersSurviveADynamiteAtTwoLifePoints(): void
    {
        $this->table();
        $this->inPlay(2, CARD_DYNAMITE);
        $this->hp(2, 2);
        $beers = $this->give(2, CARD_BEER, CARD_BEER);
        $this->stackDeck(['2S']);
        $this->endTurn(1);
        $this->assertState('reactBeer', seat: 2);

        $this->react(2, ...$beers);

        $this->assertHp(2, 1);
        $this->assertState('playCard', seat: 2);
    }

    public function testDynamiteIsDrawnForBeforeJail(): void
    {
        $this->table();
        $this->inPlay(2, CARD_JAIL, CARD_DYNAMITE);
        $this->stackDeck(['2S', 'QH']);

        $this->endTurn(1);

        $this->assertHp(2, 1);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertState('playCard', seat: 2);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(): void
    {
        $this->newGame(characters: [1 => VULTURE_SAM, 2 => WILLY_THE_KID, 3 => SLAB_THE_KILLER, 4 => CALAMITY_JANET]);
        $this->emptyHands(4);
    }

    private function sevenPlayers(): void
    {
        $this->newGame(7, characters: [1 => VULTURE_SAM, 5 => PAUL_REGRET]);
        $this->emptyHands(7);
    }

    private function emptyHands(int $players): void
    {
        foreach (range(1, $players) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** @return list<int> the Barrel of seat 2, shot at by seat 1, then the cards in its hand */
    private function shootAtABarrel(int ...$hand): array
    {
        $this->table();
        [$bang] = $this->give(1, CARD_BANG);
        $cards = [...$this->inPlay(2, CARD_BARREL), ...$this->give(2, ...($hand ?: [CARD_BEER]))];
        $this->play(1, $bang, target: 2);

        return $cards;
    }

    /** As the player sees it on the board. */
    private function distance(int $from, int $to): int
    {
        return $this->player($from, fn($player) => $player->getDistances())[$this->playerId($to)];
    }
}
