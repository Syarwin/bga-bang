<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\Cards;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Paul Regret, Pedro Ramirez, Rose Doolan, Sid Ketchum, Slab the Killer, Suzy Lafayette, Vulture Sam and Willy the Kid,
 * as their cards and the rulebook describe them. Seat 1 is the Sheriff.
 */
final class CharactersBTest extends TestCase
{
    use PlaysTheGame;

    #[DataProvider('startingLifePoints')]
    public function testACharacterStartsWithTheLifePointsOnTheirCard(int $character, int $lifePoints): void
    {
        $this->table(second: $character, first: $character === WILLY_THE_KID ? VULTURE_SAM : WILLY_THE_KID);

        $this->assertHp(2, $lifePoints);
    }

    public static function startingLifePoints(): array
    {
        return [
            'Paul Regret' => [PAUL_REGRET, 3],
            'Pedro Ramirez' => [PEDRO_RAMIREZ, 4],
            'Rose Doolan' => [ROSE_DOOLAN, 4],
            'Sid Ketchum' => [SID_KETCHUM, 4],
            'Slab the Killer' => [SLAB_THE_KILLER, 4],
            'Suzy Lafayette' => [SUZY_LAFAYETTE, 4],
            'Vulture Sam' => [VULTURE_SAM, 4],
            'Willy the Kid' => [WILLY_THE_KID, 4],
        ];
    }

    // ── Paul Regret ──────────────────────────────────────────────────────────

    #[DataProvider('cardsWithAShortReach')]
    public function testPaulRegretIsOneFurtherAwayThanHeSits(int $card): void
    {
        $this->table(second: PAUL_REGRET);
        [$id] = $this->give(1, $card);

        $targets = $this->offeredTargets(1, $id);

        $this->assertNotContains($this->playerId(2), $targets);
        $this->assertContains($this->playerId(4), $targets);
    }

    public static function cardsWithAShortReach(): array
    {
        return ['BANG!' => [CARD_BANG], 'Panic!' => [CARD_PANIC]];
    }

    #[DataProvider('cardsThatReachANeighbouringPaulRegret')]
    public function testAWeaponOrAScopeReachesPaulRegret(int $card): void
    {
        $this->table(second: PAUL_REGRET);
        [$bang] = $this->give(1, CARD_BANG);
        $this->inPlay(1, $card);

        $this->assertContains($this->playerId(2), $this->offeredTargets(1, $bang));
    }

    public static function cardsThatReachANeighbouringPaulRegret(): array
    {
        return ['Schofield' => [CARD_SCHOFIELD], 'Scope' => [CARD_SCOPE]];
    }

    #[DataProvider('weaponsAgainstPaulRegretOnAMustang')]
    public function testPaulRegretAddsHisDistanceToAMustangs(int $weapon, bool $isReached): void
    {
        $this->table(second: PAUL_REGRET);
        [$bang] = $this->give(1, CARD_BANG);
        $this->inPlay(2, CARD_MUSTANG);
        $this->inPlay(1, $weapon);

        $this->assertSame($isReached, in_array($this->playerId(2), $this->offeredTargets(1, $bang), true));
    }

    public static function weaponsAgainstPaulRegretOnAMustang(): array
    {
        return ['Schofield, range 2' => [CARD_SCHOFIELD, false], 'Remington, range 3' => [CARD_REMINGTON, true]];
    }

    public function testPaulRegretSeesTheOthersWhereTheySit(): void
    {
        $this->table(first: PAUL_REGRET, second: WILLY_THE_KID);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertEqualsCanonicalizing([$this->playerId(2), $this->playerId(4)], $this->offeredTargets(1, $bang));
    }

    // ── Pedro Ramirez ────────────────────────────────────────────────────────

    public function testPedroRamirezDrawsTheTopOfTheDiscardPileThenFromTheDeck(): void
    {
        $this->table(second: PEDRO_RAMIREZ);
        [$saloon] = $this->give(1, CARD_SALOON);
        $this->play(1, $saloon);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->endTurn(1);
        $this->assertState('drawCard', seat: 2);
        $discarded = count($this->discardPile());

        $this->actAs(2, 'actDraw', ['selected' => LOCATION_DISCARD]);

        $this->assertEqualsCanonicalizing([$saloon, $top], $this->hand(2));
        $this->assertCount($discarded - 1, $this->discardPile());
        $this->assertState('playCard', seat: 2);
    }

    public function testPedroRamirezDrawsBothCardsFromTheDeck(): void
    {
        $this->table(second: PEDRO_RAMIREZ);
        [$saloon] = $this->give(1, CARD_SALOON);
        $this->play(1, $saloon);
        $top = $this->stackDeck([CARD_JAIL, CARD_DUEL]);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => LOCATION_DECK]);

        $this->assertEqualsCanonicalizing($top, $this->hand(2));
        $this->assertContains($saloon, $this->discardPile());
    }

    public function testPedroRamirezIsNotAskedWhileTheDiscardPileIsEmpty(): void
    {
        $this->table(second: PEDRO_RAMIREZ);
        $this->h->arrange(function (): void {
            foreach (Cards::getInLocation(LOCATION_DISCARD)->getIds() as $id) {
                Cards::putOnDeck($id);
            }
        });
        $top = $this->stackDeck([CARD_JAIL, CARD_DUEL]);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertEqualsCanonicalizing($top, $this->hand(2));
    }

    // ── Rose Doolan ──────────────────────────────────────────────────────────

    #[DataProvider('cardsWithAShortReach')]
    public function testRoseDoolanReachesAPlayerTwoSeatsAway(int $card): void
    {
        $this->table(first: ROSE_DOOLAN, second: WILLY_THE_KID);
        [$id] = $this->give(1, $card);

        $this->assertContains($this->playerId(3), $this->offeredTargets(1, $id));
    }

    public function testRoseDoolanIsSeenWhereSheSits(): void
    {
        $this->table(second: SID_KETCHUM, third: ROSE_DOOLAN);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertNotContains($this->playerId(3), $this->offeredTargets(1, $bang));
    }

    public function testRoseDoolanReachesANeighbouringPaulRegret(): void
    {
        $this->table(first: ROSE_DOOLAN, second: PAUL_REGRET);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertContains($this->playerId(2), $this->offeredTargets(1, $bang));
    }

    public function testRoseDoolanAddsAScopeToHerOwnSight(): void
    {
        $this->newGame(7, characters: [1 => ROSE_DOOLAN]);
        $this->emptyHand(1);
        [$bang] = $this->give(1, CARD_BANG);
        $this->assertNotContains($this->playerId(4), $this->offeredTargets(1, $bang));

        $this->inPlay(1, CARD_SCOPE);

        $this->assertContains($this->playerId(4), $this->offeredTargets(1, $bang));
    }

    // ── Sid Ketchum ──────────────────────────────────────────────────────────

    public function testSidKetchumUsesHisAbilityTwiceInARow(): void
    {
        $this->table(first: SID_KETCHUM, second: WILLY_THE_KID);
        $ids = $this->give(1, CARD_SALOON, CARD_STAGECOACH, CARD_GATLING, CARD_DUEL);
        $this->hp(1, 2);

        $this->useAbility(1, $ids[0], $ids[1]);
        $this->useAbility(1, $ids[2], $ids[3]);

        $this->assertHp(1, 4);
        $this->assertSame([], array_diff($ids, $this->discardPile()));
        $this->assertState('playCard', seat: 1);
    }

    public function testSidKetchumGainsNothingAboveHisStartingLifePoints(): void
    {
        $this->table(first: SID_KETCHUM, second: WILLY_THE_KID);
        $ids = $this->give(1, CARD_SALOON, CARD_STAGECOACH);

        $this->useAbility(1, ...$ids);

        $this->assertHp(1, 5);
    }

    public function testADyingSidKetchumSavesHimselfInAnothersTurn(): void
    {
        $this->table(second: SID_KETCHUM);
        [$bang] = $this->give(1, CARD_BANG);
        $cards = $this->give(2, CARD_SALOON, CARD_STAGECOACH);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->pass(2);
        $this->assertState('reactBeer', seat: 2);

        $this->useAbility(2, ...$cards);

        $this->assertHp(2, 1);
        $this->assertHand(2);
        $this->assertState('playCard', seat: 1);
    }

    public function testSidKetchumBelowZeroUsesHisAbilityUntilHeHasALifePoint(): void
    {
        $this->table(second: SID_KETCHUM);
        $cards = $this->give(2, CARD_SALOON, CARD_STAGECOACH, CARD_GATLING, CARD_DUEL);
        $this->hp(2, 2);
        $this->inPlay(2, CARD_DYNAMITE);
        $this->stackDeck(['2S']);
        $this->endTurn(1);
        $this->assertHp(2, -1);

        $this->useAbility(2, $cards[0], $cards[1]);
        $this->assertState('reactBeer', seat: 2);
        $this->useAbility(2, $cards[2], $cards[3]);

        $this->assertHp(2, 1);
        $this->assertState('playCard', seat: 2);
    }

    public function testSidKetchumSavesHimselfWithTwoPlayersLeft(): void
    {
        $this->table(second: SID_KETCHUM);
        $this->eliminate(3);
        $this->eliminate(4);
        [$bang] = $this->give(1, CARD_BANG);
        $cards = $this->give(2, CARD_BEER, CARD_SALOON);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->pass(2);

        $this->useAbility(2, ...$cards);

        $this->assertHp(2, 1);
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('attacks')]
    public function testSidKetchumUsesHisAbilityWhileAttacked(int $attack): void
    {
        $this->table(second: SID_KETCHUM);
        [$card] = $this->give(1, $attack);
        [$first, $second] = $this->give(2, CARD_SALOON, CARD_STAGECOACH, CARD_GENERAL_STORE);
        $this->hp(2, 2);
        $this->play(1, $card, target: in_array($attack, [CARD_GATLING, CARD_INDIANS], true) ? null : 2);

        $this->useAbility(2, $first, $second);

        $this->assertHp(2, 3);
        $this->assertState('react', seat: 2);
        $this->pass(2);
        $this->assertHp(2, 2);
    }

    #[DataProvider('attacks')]
    public function testSidKetchumAtFullLifeIsNotOfferedHisAbilityWhileAttacked(int $attack): void
    {
        $this->table(second: SID_KETCHUM);
        [$card] = $this->give(1, $attack);
        $cards = $this->give(2, CARD_SALOON, CARD_STAGECOACH);
        $this->play(1, $card, target: in_array($attack, [CARD_GATLING, CARD_INDIANS], true) ? null : 2);
        $this->assertState('react', seat: 2);

        $this->assertRefused(fn() => $this->useAbility(2, ...$cards), \Bga\GameFramework\VisibleSystemException::class);

        $this->pass(2);
        $this->assertHp(2, 3);
        $this->assertHand(2, CARD_SALOON, CARD_STAGECOACH);
    }

    public static function attacks(): array
    {
        return [
            'BANG!' => [CARD_BANG],
            'Gatling' => [CARD_GATLING],
            'Indians!' => [CARD_INDIANS],
            'Duel' => [CARD_DUEL],
        ];
    }

    public function testSidKetchumStillHasToAnswerTheBangWithWhatHeKept(): void
    {
        $this->table(second: SID_KETCHUM);
        [$bang] = $this->give(1, CARD_BANG);
        [$first, $second, $missed] = $this->give(2, CARD_SALOON, CARD_STAGECOACH, CARD_MISSED);
        $this->hp(2, 2);
        $this->play(1, $bang, target: 2);
        $this->useAbility(2, $first, $second);

        $this->react(2, $missed);

        $this->assertHp(2, 3);
        $this->assertState('playCard', seat: 1);
    }

    public function testSidKetchumTakesTheHitAfterDiscardingEverything(): void
    {
        $this->table(second: SID_KETCHUM);
        [$bang] = $this->give(1, CARD_BANG);
        $cards = $this->give(2, CARD_SALOON, CARD_STAGECOACH);
        $this->hp(2, 2);
        $this->play(1, $bang, target: 2);

        $this->useAbility(2, ...$cards);

        $this->assertHp(2, 2);
        $this->assertState('playCard', seat: 1);
    }

    // ── Slab the Killer ──────────────────────────────────────────────────────

    public function testOneMissedDoesNotStopSlabTheKillersBang(): void
    {
        [$missed] = $this->slabShoots(CARD_MISSED, CARD_SALOON);

        $this->react(2, $missed);
        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertContains($missed, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    public function testABarrelCountsAsOnlyOneMissedAgainstSlabTheKiller(): void
    {
        $this->slabShoots(CARD_SALOON);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->stackDeck(['QH']);

        $this->react(2, $barrel);
        $this->pass(2);

        $this->assertHp(2, 3);
    }

    public function testAFailedBarrelLeavesTwoMissedToPlayAgainstSlabTheKiller(): void
    {
        $cards = $this->slabShoots(CARD_MISSED, CARD_MISSED);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->stackDeck(['8S']);

        $this->react(2, $barrel);
        $this->react(2, ...$cards);

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    public function testOneMissedStopsSlabTheKillersGatling(): void
    {
        $this->table(second: ROSE_DOOLAN, first: SLAB_THE_KILLER);
        [$gatling] = $this->give(1, CARD_GATLING);
        [$missed] = $this->give(2, CARD_MISSED, CARD_SALOON);
        $this->play(1, $gatling);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    // ── Suzy Lafayette ───────────────────────────────────────────────────────

    #[DataProvider('lastCardsSuzyLafayettePlays')]
    public function testSuzyLafayetteDrawsACardAfterPlayingHerLast(int $card): void
    {
        $this->suzysTurn();
        [$id] = $this->give(1, $card);
        [$top] = $this->stackDeck([CARD_JAIL]);

        $this->play(1, $id, target: $card === CARD_BANG ? 2 : null);

        $this->assertSame([$top], $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    public static function lastCardsSuzyLafayettePlays(): array
    {
        return ['BANG!' => [CARD_BANG], 'Saloon' => [CARD_SALOON], 'a card she keeps in play' => [CARD_BARREL]];
    }

    public function testSuzyLafayetteDrawsNothingMoreAfterAStagecoach(): void
    {
        $this->suzysTurn();
        [$stagecoach] = $this->give(1, CARD_STAGECOACH);
        $top = $this->stackDeck([CARD_JAIL, CARD_DUEL, CARD_PANIC]);

        $this->play(1, $stagecoach);

        $this->assertEqualsCanonicalizing(array_slice($top, 0, 2), $this->hand(1));
    }

    #[DataProvider('cardsThatTakeACard')]
    public function testSuzyLafayetteDrawsACardWhenHerLastIsTaken(int $card): void
    {
        $this->table(second: SUZY_LAFAYETTE);
        [$id] = $this->give(1, $card);
        $this->give(2, CARD_SALOON);
        [$top] = $this->stackDeck([CARD_JAIL]);

        $this->play(1, $id, target: 2);

        $this->assertSame([$top], $this->hand(2));
    }

    public static function cardsThatTakeACard(): array
    {
        return ['Cat Balou' => [CARD_CAT_BALOU], 'Panic!' => [CARD_PANIC]];
    }

    public function testSuzyLafayetteDrawsACardAfterHerLastMissed(): void
    {
        $this->table(second: SUZY_LAFAYETTE);
        [$bang] = $this->give(1, CARD_BANG);
        [$missed] = $this->give(2, CARD_MISSED);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->play(1, $bang, target: 2);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
        $this->assertSame([$top], $this->hand(2));
    }

    public function testSuzyLafayetteDrawsACardAfterTheDuelThatTookHerLast(): void
    {
        $this->table(second: SUZY_LAFAYETTE);
        [$duel] = $this->give(1, CARD_DUEL);
        [$answer] = $this->give(2, CARD_BANG);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->play(1, $duel, target: 2);

        $this->react(2, $answer);
        $this->pass(1);

        $this->assertSame([$top], $this->hand(2));
    }

    public function testSuzyLafayetteDrawsBetweenTheTwoMissedSlabTheKillerAsksFor(): void
    {
        [$missed] = $this->slabShoots(CARD_MISSED, character: SUZY_LAFAYETTE);
        [$drawn] = $this->stackDeck([CARD_MISSED, CARD_JAIL]);

        $this->react(2, $missed);
        $this->assertSame([$drawn], $this->hand(2));
        $this->react(2, $drawn);

        $this->assertHp(2, 4);
        $this->assertHand(2, CARD_JAIL);
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('waysToAnswerWithTwoMissed')]
    public function testSuzyLafayetteDrawsOneCardAfterHerTwoMissed(bool $isAtOnce): void
    {
        $cards = $this->slabShoots(CARD_MISSED, CARD_MISSED, character: SUZY_LAFAYETTE);
        [$top] = $this->stackDeck([CARD_JAIL]);

        if ($isAtOnce) {
            $this->react(2, ...$cards);
        } else {
            $this->react(2, $cards[0]);
            $this->react(2, $cards[1]);
        }

        $this->assertHp(2, 4);
        $this->assertSame([$top], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public static function waysToAnswerWithTwoMissed(): array
    {
        return ['at once' => [true], 'one after the other' => [false]];
    }

    public function testAnEliminatedSuzyLafayetteDrawsNothing(): void
    {
        $this->table(second: SUZY_LAFAYETTE);
        [$bang] = $this->give(1, CARD_BANG);
        $this->give(2, CARD_SALOON);
        $this->hp(2, 1);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->play(1, $bang, target: 2);

        $this->pass(2);

        // The top card is still there for the Sheriff's reward for an Outlaw
        $this->assertContains($top, $this->hand(1));
        $this->assertHand(2);
    }

    // ── Vulture Sam ──────────────────────────────────────────────────────────

    public function testVultureSamTakesEveryCardOfAnEliminatedPlayer(): void
    {
        $this->table(second: VULTURE_SAM);
        [$bang] = $this->give(1, CARD_BANG);
        $cards = [...$this->give(4, CARD_SALOON, CARD_STAGECOACH), ...$this->inPlay(4, CARD_SCOPE)];
        $this->hp(4, 1);
        $this->play(1, $bang, target: 4);

        $this->pass(4);

        $this->assertEqualsCanonicalizing($cards, $this->hand(2));
        $this->assertSame([], $this->cardsInPlay(4));
        $this->assertSame([], array_intersect($cards, $this->discardPile()));
    }

    public function testVultureSamWhoEliminatesAnOutlawTakesTheirCardsAndTheReward(): void
    {
        $this->table(first: VULTURE_SAM, second: ROSE_DOOLAN);
        $this->emptyHand(1);
        [$bang] = $this->give(1, CARD_BANG);
        [$saloon] = $this->give(2, CARD_SALOON);
        $this->hp(2, 1);
        $reward = $this->stackDeck([CARD_JAIL, CARD_DUEL, CARD_PANIC]);
        $this->play(1, $bang, target: 2);

        $this->pass(2);

        $this->assertEqualsCanonicalizing([$saloon, ...$reward], $this->hand(1));
    }

    // ── Willy the Kid ────────────────────────────────────────────────────────

    public function testWillyTheKidPlaysAsManyBangsAsHeLikes(): void
    {
        $this->table(second: ROSE_DOOLAN);
        $shots = $this->give(1, CARD_BANG, CARD_BANG, CARD_BANG);

        foreach ($shots as $shot) {
            $this->play(1, $shot, target: 2);
        }

        $this->assertHp(2, 1);
        $this->assertState('playCard', seat: 1);
    }

    public function testWillyTheKidReachesNoFurtherThanAnyoneElse(): void
    {
        $this->table(second: ROSE_DOOLAN);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertEqualsCanonicalizing([$this->playerId(2), $this->playerId(4)], $this->offeredTargets(1, $bang));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(int $second, int $first = WILLY_THE_KID, int $third = BART_CASSIDY): void
    {
        $this->newGame(characters: [1 => $first, 2 => $second, 3 => $third, 4 => CALAMITY_JANET]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    private function suzysTurn(): void
    {
        $this->table(first: SUZY_LAFAYETTE, second: WILLY_THE_KID);
        $this->emptyHand(1);
    }

    /** @return list<int> the cards in the hand of seat 2, who is being shot at by Slab the Killer */
    private function slabShoots(int $held, int $alsoHeld = 0, int $character = ROSE_DOOLAN): array
    {
        $this->table(second: $character, first: SLAB_THE_KILLER);
        [$bang] = $this->give(1, CARD_BANG);
        $cards = $this->give(2, ...array_filter([$held, $alsoHeld]));
        $this->play(1, $bang, target: 2);
        $this->assertState('react', seat: 2);

        return $cards;
    }
}
