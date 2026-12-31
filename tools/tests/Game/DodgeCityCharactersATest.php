<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pixie Pete, Bill Noface, Sean Mallory, Tequila Joe, Elena Fuente, Herb Hunter and Greg Digger (DC p.5 and the Dodge City
 * FAQ). Seat 1 is the Sheriff, seats 2 and 3 Outlaws, seat 4 the Renegade.
 */
final class DodgeCityCharactersATest extends TestCase
{
    use PlaysTheGame;

    private const HIGH_NOON_WITH_GHOSTS = [
        OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY,
        OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN,
    ];

    // ── In the box ───────────────────────────────────────────────────────────

    #[DataProvider('startingLifePoints')]
    public function testACharacterStartsWithTheLifePointsOnTheirCard(int $character, int $lifePoints): void
    {
        $this->table($character);

        $this->assertHp(2, $lifePoints);
    }

    public static function startingLifePoints(): array
    {
        return [
            'Pixie Pete' => [PIXIE_PETE, 3],
            'Bill Noface' => [BILL_NOFACE, 4],
            'Sean Mallory' => [SEAN_MALLORY, 3],
            'Tequila Joe' => [TEQUILA_JOE, 4],
            'Elena Fuente' => [ELENA_FUENTE, 3],
            'Herb Hunter' => [HERB_HUNTER, 4],
            'Greg Digger' => [GREG_DIGGER, 4],
        ];
    }

    public function testOnlyATableWithDodgeCityDealsItsCharacters(): void
    {
        $this->newGame();
        $without = $this->h->read(fn() => Players::getAvailableCharacters([BASE_GAME, HIGH_NOON, FISTFUL_OF_CARDS]));
        $with = $this->h->read(fn() => Players::getAvailableCharacters([BASE_GAME, DODGE_CITY]));

        $this->assertEqualsCanonicalizing(range(PAUL_REGRET, LUCKY_DUKE), $without);
        $this->assertEqualsCanonicalizing(array_keys(Players::$classes), $with);
    }

    // ── Pixie Pete ───────────────────────────────────────────────────────────

    #[DataProvider('drawsOfPixiePete')]
    public function testPixiePeteDrawsThreeCards(?int $event, int $cards): void
    {
        $this->table(PIXIE_PETE, $event);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertCount($cards, $this->hand(2));
    }

    public static function drawsOfPixiePete(): array
    {
        return [
            'no event' => [null, 3],
            'Thirst takes the second card' => [CARD_THIRST, 2],
            'Train Arrival' => [CARD_TRAIN_ARRIVAL, 4],
            'Hangover' => [CARD_HANGOVER, 2],
            'Abandoned Mine' => [CARD_ABANDONED_MINE, 3],
        ];
    }

    // ── Bill Noface ──────────────────────────────────────────────────────────

    #[DataProvider('drawsOfBillNoface')]
    public function testBillNofaceDrawsACardMoreForEachLostLifePoint(int $hp, ?int $event, int $cards): void
    {
        $this->table(BILL_NOFACE, $event);
        $this->hp(2, $hp);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertCount($cards, $this->hand(2));
    }

    /** The two with 2 life points under an event are FAQ Q13 */
    public static function drawsOfBillNoface(): array
    {
        return [
            'full life' => [4, null, 1],
            'one lost' => [3, null, 2],
            'three lost' => [1, null, 4],
            'Thirst at 2' => [2, CARD_THIRST, 2],
            'Train Arrival at 2' => [2, CARD_TRAIN_ARRIVAL, 4],
            'Thirst leaves the first card' => [4, CARD_THIRST, 1],
            'Train Arrival at full life' => [4, CARD_TRAIN_ARRIVAL, 2],
            'Hangover at 1' => [1, CARD_HANGOVER, 2],
            'Hangover at full life' => [4, CARD_HANGOVER, 2],
            'High Noon hurts him first' => [4, CARD_HIGH_NOON, 2],
            'Abandoned Mine at 2' => [2, CARD_ABANDONED_MINE, 3],
        ];
    }

    /** FAQ Q13; the event is revealed at the start of that very turn */
    #[DataProvider('drawsOfBillNofaceAsTheSheriff')]
    public function testTheSheriffsExtraLifePointCountsForBillNoface(int $event, int $cards): void
    {
        $this->table(WILLY_THE_KID, CARD_BLESSING, first: BILL_NOFACE);

        $this->reveal($event, function (): void {
            $this->hp(1, 2);
            $this->emptyHand(1);
        });

        $this->assertState('playCard', seat: 1);
        $this->assertCount($cards, $this->hand(1));
    }

    public static function drawsOfBillNofaceAsTheSheriff(): array
    {
        return [
            'Thirst' => [CARD_THIRST, 3],
            'Train Arrival' => [CARD_TRAIN_ARRIVAL, 5],
            'Hangover' => [CARD_HANGOVER, 2],
        ];
    }

    public function testADynamiteHurtsBillNofaceBeforeHeCounts(): void
    {
        $this->table(BILL_NOFACE);
        $this->inPlay(2, CARD_DYNAMITE);
        $this->stackDeck(['5S']);

        $this->endTurn(1);

        $this->assertHp(2, 1);
        $this->assertCount(4, $this->hand(2));
    }

    // ── Both, under the other events of phase 1 ──────────────────────────────

    /** The second card is shown, whatever comes after it [H11] */
    #[DataProvider('drawsUnderLawOfTheWest')]
    public function testLawOfTheWestShowsTheSecondCardOfSeveral(int $character, int $hp, int $cards): void
    {
        $this->table($character, CARD_LAW_OF_THE_WEST);
        $this->hp(2, $hp);
        $drawn = $this->stackDeck([CARD_SALOON, CARD_STAGECOACH, CARD_WELLS_FARGO, CARD_GATLING, CARD_INDIANS]);

        $this->endTurn(1);

        $this->assertEqualsCanonicalizing(array_slice($drawn, 0, $cards), $this->hand(2));
        $this->assertSame([$drawn[1]], $this->cardsShownToEverybody());
        $this->assertRefused(fn() => $this->endTurn(2), \BgaUserException::class);
        $this->play(2, $drawn[1]);
        $this->endTurn(2);
    }

    public static function drawsUnderLawOfTheWest(): array
    {
        return [
            'Pixie Pete' => [PIXIE_PETE, 3, 3],
            'Bill Noface, one lost' => [BILL_NOFACE, 3, 2],
            'Bill Noface, three lost' => [BILL_NOFACE, 1, 4],
        ];
    }

    public function testLawOfTheWestHasNoSecondCardOfAnUnhurtBillNoface(): void
    {
        $this->table(BILL_NOFACE, CARD_LAW_OF_THE_WEST);
        [$only] = $this->stackDeck([CARD_STAGECOACH, CARD_WELLS_FARGO]);

        $this->endTurn(1);

        $this->assertSame([$only], $this->hand(2));
        $this->assertSame([], $this->cardsShownToEverybody());
        $this->endTurn(2);
        $this->assertState('playCard', seat: 3);
    }

    #[DataProvider('drawsUnderHardLiquor')]
    public function testHardLiquorDeclinedLeavesTheDrawAsItIs(int $character, int $cards): void
    {
        $this->table($character, CARD_HARD_LIQUOR);
        $this->hp(2, 2);
        $this->endTurn(1);

        $this->actAs(2, 'actDeclineHardLiquor');

        $this->assertHp(2, 2);
        $this->assertCount($cards, $this->hand(2));
    }

    #[DataProvider('charactersWhoDrawInTheirOwnWay')]
    public function testHardLiquorTakenSkipsTheWholeDraw(int $character): void
    {
        $this->table($character, CARD_HARD_LIQUOR);
        $this->give(2, CARD_SALOON);
        $this->hp(2, 2);
        $this->endTurn(1);

        $this->actAs(2, 'actHardLiquorGainHP');

        $this->assertHp(2, 3);
        $this->assertHand(2, CARD_SALOON);
    }

    public static function drawsUnderHardLiquor(): array
    {
        return ['Pixie Pete' => [PIXIE_PETE, 3], 'Bill Noface' => [BILL_NOFACE, 3]];
    }

    public static function charactersWhoDrawInTheirOwnWay(): array
    {
        return ['Pixie Pete' => [PIXIE_PETE], 'Bill Noface' => [BILL_NOFACE]];
    }

    /** FAQ Q14 */
    #[DataProvider('drawsOfGhosts')]
    public function testAGhostDrawsNoLessThanTheCharacterDoes(int $character, int $cards): void
    {
        $this->table($character, options: self::HIGH_NOON_WITH_GHOSTS);
        $this->shoot(2);
        $this->event(CARD_GHOST_TOWN);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertCount($cards, $this->hand(2));
    }

    public static function drawsOfGhosts(): array
    {
        return ['Bill Noface' => [BILL_NOFACE, 5], 'Pixie Pete' => [PIXIE_PETE, 3], 'anybody else' => [WILLY_THE_KID, 3]];
    }

    // ── Sean Mallory ─────────────────────────────────────────────────────────

    #[DataProvider('handsOfSeanMallory')]
    public function testSeanMalloryKeepsTenCards(int $held, int $excess, ?int $event): void
    {
        $this->table(SEAN_MALLORY, $event);
        $this->endTurn(1);
        $this->emptyHand(2);
        $hand = $this->give(2, ...array_slice([
            CARD_BANG, CARD_BANG, CARD_BANG, CARD_BANG, CARD_BANG, CARD_BANG, CARD_MISSED, CARD_MISSED, CARD_BEER, CARD_BEER, CARD_BEER, CARD_BEER,
        ], 0, $held));

        $this->endTurn(2);

        if ($excess > 0) {
            $this->assertState('discardExcess', seat: 2);
            $this->assertRefused(fn() => $this->discardExcess(2, ...array_slice($hand, 0, $excess + 1)));
            $this->discardExcess(2, ...array_slice($hand, 0, $excess));
        }
        $this->assertState('playCard', seat: 3);
        $this->assertCount($held - $excess, $this->hand(2));
    }

    public static function handsOfSeanMallory(): array
    {
        return [
            'ten' => [10, 0, null],
            'eleven' => [11, 1, null],
            'twelve' => [12, 2, null],
            'five during Hangover' => [5, 2, CARD_HANGOVER],
        ];
    }

    // ── Tequila Joe ──────────────────────────────────────────────────────────

    #[DataProvider('drinksOfTequilaJoe')]
    public function testOnlyABeerGivesTequilaJoeTwoLifePoints(int $card, int $hp, int $after, ?int $event = null): void
    {
        $this->table(WILLY_THE_KID, $event, first: TEQUILA_JOE);
        $this->hp(1, $hp);
        [$another] = $this->give(1, CARD_JAIL);
        [$id] = $card === CARD_CANTEEN ? $this->inPlay(1, $card) : $this->give(1, $card);

        $this->play(
            1,
            $id,
            target: $card === CARD_TEQUILA ? 1 : null,
            another: in_array($card, [CARD_TEQUILA, CARD_WHISKY], true) ? $another : null,
        );

        $this->assertHp(1, $after);
    }

    public static function drinksOfTequilaJoe(): array
    {
        return [
            'Beer' => [CARD_BEER, 2, 4],
            'Beer, one life point missing' => [CARD_BEER, 4, 5],
            'Beer during Hangover' => [CARD_BEER, 2, 3, CARD_HANGOVER],
            'Saloon' => [CARD_SALOON, 2, 3],
            'Canteen' => [CARD_CANTEEN, 2, 3],
            'Tequila' => [CARD_TEQUILA, 2, 3],
            'Whisky' => [CARD_WHISKY, 2, 4],
        ];
    }

    public function testATequilaFromTequilaJoeGivesOneLifePoint(): void
    {
        $this->table(WILLY_THE_KID, first: TEQUILA_JOE);
        $this->hp(2, 1);
        [$another, $tequila] = $this->give(1, CARD_JAIL, CARD_TEQUILA);

        $this->play(1, $tequila, target: 2, another: $another);

        $this->assertHp(2, 2);
    }

    /** FAQ Q09 */
    public function testABeerBringsADyingTequilaJoeToTwoLifePoints(): void
    {
        $this->table(TEQUILA_JOE);
        [$beer] = $this->give(2, CARD_BEER);
        $this->shoot(2);
        $this->assertBeersNeeded(1);

        $this->react(2, $beer);

        $this->assertHp(2, 2);
        $this->assertState('playCard', seat: 1);
    }

    /** FAQ Q09: from 1 life point to -2, then two Beers */
    #[DataProvider('dynamitesOfTequilaJoe')]
    public function testTequilaJoeNeedsFewerBeersAfterADynamite(int $hp, int $needed, int $after): void
    {
        $this->table(TEQUILA_JOE);
        $this->inPlay(2, CARD_DYNAMITE);
        $beers = $this->give(2, CARD_BEER, CARD_BEER, CARD_BEER);
        $this->hp(2, $hp);
        $this->stackDeck(['5S']);
        $this->endTurn(1);
        $this->assertBeersNeeded($needed);
        $this->assertRefused(fn() => $this->react(2, ...array_slice($beers, 0, $needed + 1)));

        $this->react(2, ...array_slice($beers, 0, $needed));

        $this->assertHp(2, $after);
        $this->assertState('playCard', seat: 2);
    }

    public static function dynamitesOfTequilaJoe(): array
    {
        return ['at 1 life point' => [1, 2, 2], 'at 2 life points' => [2, 1, 1], 'at 3 life points' => [3, 1, 2]];
    }

    public function testTequilaJoeIsAskedAgainAfterTheFirstOfTwoBeers(): void
    {
        $this->table(TEQUILA_JOE);
        $this->inPlay(2, CARD_DYNAMITE);
        [$first, $second] = $this->give(2, CARD_BEER, CARD_BEER);
        $this->hp(2, 1);
        $this->stackDeck(['5S']);
        $this->endTurn(1);

        $this->react(2, $first);
        $this->assertBeersNeeded(1);
        $this->react(2, $second);

        $this->assertHp(2, 2);
        $this->assertState('playCard', seat: 2);
    }

    // ── Elena Fuente ─────────────────────────────────────────────────────────

    #[DataProvider('cardsOfElenaFuente')]
    public function testAnyCardFromTheHandOfElenaFuenteIsAMissed(int $card): void
    {
        $this->table(ELENA_FUENTE);
        [$id] = $this->give(2, $card);
        $this->hp(2, 2);
        $this->attack(CARD_BANG);

        $this->react(2, $id);

        $this->assertHp(2, 2);
        $this->assertSame([], $this->hand(2));
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($id, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    /** One of each colour and those with an effect that must not come along: Bible draws a card only from play */
    public static function cardsOfElenaFuente(): array
    {
        return [
            'BANG!' => [CARD_BANG],
            'Beer' => [CARD_BEER],
            'Stagecoach' => [CARD_STAGECOACH],
            'Whisky' => [CARD_WHISKY],
            'Barrel' => [CARD_BARREL],
            'Mustang' => [CARD_MUSTANG],
            'Volcanic' => [CARD_VOLCANIC],
            'Dynamite' => [CARD_DYNAMITE],
            'Knife' => [CARD_KNIFE],
            'Sombrero' => [CARD_SOMBRERO],
            'Bible' => [CARD_BIBLE],
            'Missed!' => [CARD_MISSED],
        ];
    }

    public function testTheLogSaysWhatElenaFuenteUsesAsAMissed(): void
    {
        $this->table(ELENA_FUENTE);
        [$beer] = $this->give(2, CARD_BEER);
        $this->attack(CARD_BANG);

        $this->react(2, $beer);

        $this->assertLog('uses Beer as a Missed!');
    }

    public function testADodgeStillDrawsACardForElenaFuente(): void
    {
        $this->table(ELENA_FUENTE);
        [$dodge] = $this->give(2, CARD_DODGE);
        [$next] = $this->stackDeck([CARD_JAIL]);
        $this->attack(CARD_BANG);

        $this->react(2, $dodge);

        $this->assertSame([$next], $this->hand(2));
    }

    #[DataProvider('attacksOnElenaFuente')]
    public function testAnyCardStopsAnyAttackWithABangSymbol(int $attack): void
    {
        $this->table(ELENA_FUENTE);
        [$id] = $this->give(2, CARD_MUSTANG);
        $this->attack($attack);

        $this->react(2, $id);

        $this->assertHp(2, 3);
    }

    public static function attacksOnElenaFuente(): array
    {
        return ['Gatling' => [CARD_GATLING], 'Punch' => [CARD_PUNCH]];
    }

    #[DataProvider('attacksWithoutABangSymbol')]
    public function testElenaFuenteStillNeedsABangAgainst(int $attack): void
    {
        $this->table(ELENA_FUENTE);
        [$beer] = $this->give(2, CARD_BEER, CARD_BANG);
        $this->attack($attack);

        $this->assertRefused(fn() => $this->react(2, $beer));
    }

    public static function attacksWithoutABangSymbol(): array
    {
        return ['Duel' => [CARD_DUEL], 'Indians!' => [CARD_INDIANS]];
    }

    public function testCardsInPlayAreNoMissedForElenaFuente(): void
    {
        $this->table(ELENA_FUENTE);
        [$mustang, $canteen] = $this->inPlay(2, CARD_MUSTANG, CARD_CANTEEN);
        $this->give(2, CARD_BEER);
        $this->inPlay(1, CARD_SCOPE);
        $this->attack(CARD_BANG);

        $this->assertRefused(fn() => $this->react(2, $mustang));
        $this->assertRefused(fn() => $this->react(2, $canteen));
    }

    public function testElenaFuenteHasNoAbilityDuringHangover(): void
    {
        $this->table(ELENA_FUENTE, CARD_HANGOVER);
        [$beer] = $this->give(2, CARD_BEER);
        $this->attack(CARD_BANG);

        $this->assertRefused(fn() => $this->react(2, $beer));
    }

    #[DataProvider('pairsOfElenaFuente')]
    public function testElenaFuenteNeedsTwoCardsAgainstSlabTheKiller(array $cards, bool $isAtOnce): void
    {
        $this->table(ELENA_FUENTE, first: SLAB_THE_KILLER);
        $ids = $this->give(2, ...$cards);
        $this->attack(CARD_BANG);

        if ($isAtOnce) {
            $this->react(2, ...$ids);
        } else {
            $this->react(2, $ids[0]);
            $this->assertState('react', seat: 2);
            $this->react(2, $ids[1]);
        }

        $this->assertHp(2, 3);
        $this->assertSame([], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public static function pairsOfElenaFuente(): array
    {
        $cases = [];
        foreach (['at once' => true, 'one by one' => false] as $way => $isAtOnce) {
            $cases["Beer and Mustang, {$way}"] = [[CARD_BEER, CARD_MUSTANG], $isAtOnce];
            $cases["Barrel and Missed!, {$way}"] = [[CARD_BARREL, CARD_MISSED], $isAtOnce];
        }

        return $cases;
    }

    /** One from the hand is only a card, the one in play is still to be used */
    public function testABarrelFromTheHandDoesNotUseUpTheOneInPlay(): void
    {
        $this->table(ELENA_FUENTE, first: SLAB_THE_KILLER);
        [$inPlay] = $this->inPlay(2, CARD_BARREL);
        [$inHand] = $this->give(2, CARD_BARREL, CARD_BEER);
        $this->stackDeck(['9H']);
        $this->attack(CARD_BANG);

        $this->react(2, $inHand);
        $this->react(2, $inPlay);

        $this->assertHp(2, 3);
        $this->assertSame([$inPlay], $this->cardsInPlay(2));
        $this->assertHand(2, CARD_BEER);
        $this->assertState('playCard', seat: 1);
    }

    public function testElenaFuenteAnswersTheRussianRouletteWithAnyCard(): void
    {
        $this->table(ELENA_FUENTE, CARD_LASSO);
        $beer = 0;
        $missed = 0;
        $this->reveal(CARD_RUSSIAN_ROULETTE, function () use (&$beer, &$missed): void {
            foreach (range(1, 4) as $seat) {
                $this->emptyHand($seat);
            }
            [$missed] = $this->give(1, CARD_MISSED);
            [$beer] = $this->give(2, CARD_BEER);
            $this->give(3, CARD_SALOON);
        });
        $this->react(1, $missed);

        $this->react(2, $beer);

        $this->assertHp(2, 3);
        $this->assertState('react', seat: 3);
    }

    /** The Beer isn't drunk [H20] */
    public function testABeerIsAMissedDuringTheReverend(): void
    {
        $this->table(ELENA_FUENTE, CARD_REVEREND);
        [$beer] = $this->give(2, CARD_BEER);
        $this->attack(CARD_BANG);

        $this->react(2, $beer);

        $this->assertHp(2, 3);
    }

    // ── Herb Hunter ──────────────────────────────────────────────────────────

    public function testHerbHunterDrawsTwoCardsWhenSomebodyElseKills(): void
    {
        $this->table(HERB_HUNTER);

        $this->shoot(4);

        $this->assertTrue($this->isOut(4));
        $this->assertCount(2, $this->hand(2));
    }

    #[DataProvider('victimsOfHerbHunter')]
    public function testHerbHunterDrawsTwoCardsOnTopOfTheReward(int $victim, int $cards): void
    {
        $this->table(WILLY_THE_KID, first: HERB_HUNTER);
        $held = $this->hand(1);

        $this->shoot($victim);

        $this->assertCount(count($held) + $cards, $this->hand(1));
    }

    public static function victimsOfHerbHunter(): array
    {
        return ['an Outlaw' => [2, 5], 'the Renegade' => [4, 2]];
    }

    public function testHerbHunterAndVultureSamBothGetTheirCards(): void
    {
        $this->table(HERB_HUNTER, first: VULTURE_SAM);
        $held = count($this->hand(1));
        [$saloon] = $this->give(4, CARD_SALOON);
        [$mustang] = $this->inPlay(4, CARD_MUSTANG);
        $this->inPlay(1, CARD_SCOPE);

        $this->shoot(4);

        $this->assertCount(2, $this->hand(2));
        $this->assertCount($held + 2, $this->hand(1));
        $this->assertContains($saloon, $this->hand(1));
        $this->assertContains($mustang, $this->hand(1));
    }

    /** As the base FAQ Q18 has it for Vulture Sam: first the cards, then the penalty */
    public function testTheSheriffsPenaltyTakesTheCardsOfHerbHunterToo(): void
    {
        $this->newGame(5, options: [OPTION_DODGE_CITY => 1], characters: [1 => HERB_HUNTER], roles: [1 => SHERIFF, 2 => DEPUTY]);
        foreach (range(1, 5) as $seat) {
            $this->emptyHand($seat);
        }

        $this->shoot(2);

        $this->assertState('vicePenalty', seat: 1);
        $this->assertCount(2, $this->hand(1));
        $this->actAs(1, 'actDefautDiscardVicePenalty');
        $this->assertSame([], $this->hand(1));
    }

    /** Seat 2 leaves the game while seat 3 is still to leave it [H12] */
    #[DataProvider('charactersHitInTheSameAttack')]
    public function testSomebodyDyingInTheSameAttackGetsNothing(int $character): void
    {
        $this->table(WILLY_THE_KID, third: $character);
        $held = count($this->hand(1));
        $this->hp(2, 1);
        $this->hp(3, 1);

        $this->attack(CARD_GATLING);
        $this->passInTurn();

        $this->assertTrue($this->isOut(2));
        $this->assertTrue($this->isOut(3));
        $this->assertHp(3, 0);
        // Vulture Sam takes what they had, and is paid for two Outlaws
        $this->assertCount($held + 3 + 3, $this->hand(1));
    }

    public static function charactersHitInTheSameAttack(): array
    {
        return ['Herb Hunter' => [HERB_HUNTER], 'Greg Digger' => [GREG_DIGGER]];
    }

    /** FAQ Q15 */
    #[DataProvider('gainsFromAGhost')]
    public function testAGhostThatLeavesCountsAsAnElimination(int $character, int $cards, int $hp): void
    {
        $this->table(WILLY_THE_KID, first: $character, options: self::HIGH_NOON_WITH_GHOSTS);
        $this->shoot(2);
        $this->event(CARD_GHOST_TOWN);
        $this->emptyHand(1);
        $this->hp(1, 1);
        $this->give(1, CARD_MISSED);
        $this->endTurn(1);
        $this->emptyHand(2);

        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
        $this->assertCount(1 + $cards, $this->hand(1));
        $this->assertHp(1, $hp);
    }

    public static function gainsFromAGhost(): array
    {
        return ['Herb Hunter' => [HERB_HUNTER, 2, 1], 'Greg Digger' => [GREG_DIGGER, 0, 3]];
    }

    /** A ghost has no life points and yet is in play */
    #[DataProvider('ghostsThatKill')]
    public function testAGhostGainsFromAnElimination(int $character, int $cards, int $hp): void
    {
        $this->table($character, options: self::HIGH_NOON_WITH_GHOSTS);
        $this->shoot(2);
        $this->event(CARD_GHOST_TOWN);
        $this->endTurn(1);
        $this->emptyHand(2);
        $this->give(2, CARD_SALOON);

        $this->shoot(3, by: 2);

        $this->assertState('playCard', seat: 2);
        $reward = 3;
        $this->assertCount(1 + $reward + $cards, $this->hand(2));
        $this->assertHp(2, $hp);
    }

    public static function ghostsThatKill(): array
    {
        return ['Herb Hunter' => [HERB_HUNTER, 2, 0], 'Greg Digger' => [GREG_DIGGER, 0, 2]];
    }

    public function testSomebodyDeadWhoQuitsIsNotEliminatedAgain(): void
    {
        $this->table(WILLY_THE_KID, first: HERB_HUNTER, options: self::HIGH_NOON_WITH_GHOSTS);
        $this->h->arrange(function (): void {
            Players::DB()->update(['player_unconscious' => DEAD_GHOST, 'player_hp' => 0, 'player_zombie' => 1], $this->playerId(2));
        });
        $held = $this->hand(1);

        $this->endTurn(1);

        $this->assertSame($held, $this->hand(1));
        $this->assertState('playCard', seat: 3);
    }

    // ── Greg Digger ──────────────────────────────────────────────────────────

    #[DataProvider('lifePointsOfGregDigger')]
    public function testGregDiggerRegainsTwoLifePoints(int $hp, int $after): void
    {
        $this->table(GREG_DIGGER);
        $this->hp(2, $hp);

        $this->shoot(4);

        $this->assertHp(2, $after);
    }

    public static function lifePointsOfGregDigger(): array
    {
        return ['from 1' => [1, 3], 'one missing' => [3, 4], 'none missing' => [4, 4]];
    }

    #[DataProvider('charactersHitInTheSameAttack')]
    public function testAnEliminationDuringHangoverBringsNothing(int $character): void
    {
        $this->table($character, CARD_HANGOVER);
        $this->hp(2, 1);

        $this->shoot(4);

        $this->assertHp(2, 1);
        $this->assertSame([], $this->hand(2));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(int $second, ?int $event = null, int $first = VULTURE_SAM, int $third = LUCKY_DUKE, array $options = []): void
    {
        if ($event !== null) {
            $options += [OPTION_EXPANSIONS => $event < CARD_RANCH ? OPTION_HIGH_NOON_ONLY : OPTION_FISTFUL_OF_CARDS_ONLY];
        }
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options, characters: [
            1 => $first, 2 => $second, 3 => $third, 4 => CALAMITY_JANET,
        ]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        if ($event === CARD_ABANDONED_MINE) {
            $this->discard(CARD_JAIL, CARD_DUEL, CARD_SALOON, CARD_INDIANS);
        }
        $this->give(1, CARD_MISSED);
        if ($event !== null) {
            $this->event($event);
        }
    }

    private function attack(int $card): void
    {
        [$id] = $this->give(1, $card);
        $this->play(1, $id, target: in_array($card, [CARD_GATLING, CARD_INDIANS], true) ? null : 2);
    }

    /** At one life point; whoever has a card to answer with doesn't. Stops when a Beer can be drunk */
    private function shoot(int $target, int $by = 1): void
    {
        [$bang] = $this->give($by, CARD_BANG);
        $this->hp($target, 1);
        $this->play($by, $bang, target: $target);
        if ($this->state() === 'react') {
            $this->pass($target);
        }
    }

    private function passInTurn(): void
    {
        while (in_array($this->state(), ['react', 'reactBeer'], true)) {
            $this->pass($this->h->activePlayerId() - self::FIRST_PLAYER + 1);
        }
    }

    private function isOut(int $seat): bool
    {
        return $this->player($seat, fn($player) => $player->isEliminated());
    }

    /** What the client lets seat 2 pick */
    private function assertBeersNeeded(int $beers): void
    {
        $this->assertState('reactBeer', seat: 2);
        $this->assertSame($beers, $this->h->read(fn(Game $game) => $game->gamestate->getCurrentMainState()->getArgs()['n']));
    }
}
