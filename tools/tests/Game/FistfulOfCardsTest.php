<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\EventCards;
use Bga\GameFramework\UserException;
use Bga\Games\Bang\Managers\Cards;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The events of A Fistful Of Cards, as their cards describe them. Seat 1 is the Sheriff and seats 2 and 3 are the
 * Outlaws.
 */
final class FistfulOfCardsTest extends TestCase
{
    use PlaysTheGame;

    // ── Abandoned Mine ───────────────────────────────────────────────────────

    public function testTheAbandonedMineIsDrawnFromTheDiscardPile(): void
    {
        $this->table(CARD_ABANDONED_MINE);
        $discarded = $this->discard(CARD_PANIC, CARD_DUEL, CARD_GATLING);
        $top = $this->stackDeck([CARD_SALOON]);

        $this->endTurn(1);

        $this->assertEqualsCanonicalizing([$discarded[1], $discarded[2]], $this->hand(2));
        $this->assertContains($discarded[0], $this->discardPile());
        $this->assertNotContains($top[0], $this->hand(2));
    }

    #[DataProvider('shortDiscardPiles')]
    public function testTheDeckMakesUpForAShortDiscardPile(int $discards): void
    {
        $this->table(CARD_ABANDONED_MINE);
        $this->emptyDiscardPile();
        $discarded = $this->discard(...array_slice([CARD_PANIC], 0, $discards));
        $top = $this->stackDeck([CARD_GATLING, CARD_SALOON]);

        $this->endTurn(1);

        $this->assertEqualsCanonicalizing([...$discarded, ...array_slice($top, 0, 2 - $discards)], $this->hand(2));
    }

    public static function shortDiscardPiles(): array
    {
        return ['empty' => [0], 'one card' => [1]];
    }

    public function testExcessCardsGoOnTheDeckAtTheAbandonedMine(): void
    {
        $this->table(CARD_ABANDONED_MINE);
        $this->hp(1, 1);
        [$saloon] = $this->give(1, CARD_SALOON);
        $this->emptyDiscardPile();
        $discarded = $this->discard(CARD_PANIC, CARD_DUEL);
        $this->endTurn(1);

        $this->discardExcess(1, $saloon);

        // The next player draws the two from the discard pile and would get the Saloon first if it were there
        $this->assertEqualsCanonicalizing($discarded, $this->hand(2));
        $this->assertSame($saloon, $this->h->read(fn() => Cards::getTopOf(LOCATION_DECK)->getId()));
    }

    public function testJesseJonesDrawsFromTheAbandonedMine(): void
    {
        $this->table(CARD_ABANDONED_MINE, second: JESSE_JONES);
        $discarded = $this->discard(CARD_PANIC, CARD_DUEL);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => LOCATION_DISCARD]);

        $this->assertEqualsCanonicalizing($discarded, $this->hand(2));
    }

    public function testJesseJonesDrawsFromTheDeckWhenTheAbandonedMineIsEmpty(): void
    {
        $this->table(CARD_ABANDONED_MINE, second: JESSE_JONES);
        $this->emptyDiscardPile();
        $top = $this->stackDeck([CARD_GATLING, CARD_SALOON]);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => LOCATION_DISCARD]);

        $this->assertEqualsCanonicalizing($top, $this->hand(2));
    }

    // ── Ambush ───────────────────────────────────────────────────────────────

    public function testAmbushPutsEveryoneAtDistanceOne(): void
    {
        $this->table(CARD_AMBUSH);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertContains($this->playerId(3), $this->offeredTargets(1, $bang));
    }

    #[DataProvider('cardsInPlayDuringAmbush')]
    public function testCardsInPlayStillCountDuringAmbush(array $mine, bool $isReached): void
    {
        $this->table(CARD_AMBUSH);
        [$bang] = $this->give(1, CARD_BANG);
        $this->inPlay(3, CARD_MUSTANG);
        $this->inPlay(1, ...$mine);

        $this->assertSame($isReached, in_array($this->playerId(3), $this->offeredTargets(1, $bang), true));
    }

    public static function cardsInPlayDuringAmbush(): array
    {
        return ['a Mustang' => [[], false], 'a Mustang against a Scope' => [[CARD_SCOPE], true]];
    }

    /** Publisher's FAQ for A Fistful of Cards, Q16: the abilities of Paul Regret and Rose Doolan still work. */
    public function testPaulRegretIsStillOneFurtherAwayDuringAmbush(): void
    {
        $this->table(CARD_AMBUSH, second: PAUL_REGRET);
        [$bang] = $this->give(1, CARD_BANG);

        $targets = $this->offeredTargets(1, $bang);

        $this->assertNotContains($this->playerId(2), $targets);
        $this->assertContains($this->playerId(3), $targets);
    }

    public function testRoseDoolanStillSeesOthersOneCloserDuringAmbush(): void
    {
        $this->table(CARD_AMBUSH, first: ROSE_DOOLAN, second: WILLY_THE_KID);
        [$bang] = $this->give(1, CARD_BANG);
        $this->inPlay(3, CARD_MUSTANG);

        $this->assertContains($this->playerId(3), $this->offeredTargets(1, $bang));
    }

    // ── Blood Brothers ───────────────────────────────────────────────────────

    public function testABloodBrotherGivesALifePoint(): void
    {
        $this->bloodBrothers();

        $this->actAs(2, 'actReactBloodBrothers', ['playerId' => $this->playerId(3)]);

        $this->assertHp(2, 3);
        $this->assertHp(3, 3);
        $this->assertState('playCard', seat: 2);
    }

    public function testNobodyHasToGiveALifePoint(): void
    {
        $this->bloodBrothers();

        $this->pass(2);

        $this->assertHp(2, 4);
        $this->assertHp(3, 2);
        $this->assertState('playCard', seat: 2);
    }

    public function testTheLastLifePointIsNotGivenAway(): void
    {
        $this->table(CARD_BLOOD_BROTHERS);
        $this->hp(2, 1);
        $this->hp(3, 2);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
    }

    // ── Dead Man ─────────────────────────────────────────────────────────────

    public function testTheFirstPlayerEliminatedComesBackWithDeadMan(): void
    {
        $this->shootBothOutlawsBeforeDeadMan();

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 2);
        // Two for coming back, two for the turn
        $this->assertCount(4, $this->hand(2));
    }

    public function testOnlyTheFirstPlayerEliminatedComesBack(): void
    {
        $this->shootBothOutlawsBeforeDeadMan();
        $this->endTurn(1);
        $this->emptyHand(2);

        $this->endTurn(2);

        $this->assertState('playCard', seat: 4);
        $this->assertHp(3, 0);
        $this->assertHand(3);
    }

    // ── A Fistful Of Cards ───────────────────────────────────────────────────

    public function testAFistfulOfCardsShootsOnceForEveryCardInHand(): void
    {
        $this->table(CARD_FISTFUL_OF_CARDS);
        $this->give(2, CARD_SALOON, CARD_STAGECOACH);
        $this->endTurn(1);

        $this->pass(2);
        $this->assertState('react', seat: 2);
        $this->pass(2);

        $this->assertHp(2, 2);
        $this->assertState('playCard', seat: 2);
        $this->assertCount(4, $this->hand(2));
    }

    public function testPlayingACardDoesNotLowerTheNumberOfShots(): void
    {
        $this->table(CARD_FISTFUL_OF_CARDS);
        [$missed] = $this->give(2, CARD_MISSED, CARD_SALOON);
        $this->endTurn(1);

        $this->react(2, $missed);
        $this->assertState('react', seat: 2);
        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertState('playCard', seat: 2);
    }

    public function testABarrelStopsAShotOfAFistfulOfCards(): void
    {
        $this->table(CARD_FISTFUL_OF_CARDS);
        $this->give(2, CARD_SALOON);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->stackDeck(['6H']);
        $this->endTurn(1);

        $this->react(2, $barrel);

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 2);
    }

    public function testAnEmptyHandIsNotShotAt(): void
    {
        $this->table(CARD_FISTFUL_OF_CARDS);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 4);
    }

    public function testAFistfulOfCardsCanEliminate(): void
    {
        $this->table(CARD_FISTFUL_OF_CARDS);
        $this->give(2, CARD_SALOON);
        $this->hp(2, 1);
        $this->endTurn(1);

        $this->pass(2);

        $this->assertState('playCard', seat: 3);
        $this->assertHp(2, 0);
    }

    // ── Hard Liquor ──────────────────────────────────────────────────────────

    public function testHardLiquorTradesTheDrawForALifePoint(): void
    {
        $this->hardLiquor();

        $this->actAs(2, 'actHardLiquorGainHP');

        $this->assertHp(2, 3);
        $this->assertHand(2, CARD_SALOON);
        $this->assertState('playCard', seat: 2);
    }

    public function testHardLiquorCanBeDeclined(): void
    {
        $this->hardLiquor();

        $this->actAs(2, 'actDeclineHardLiquor');

        $this->assertHp(2, 2);
        $this->assertCount(3, $this->hand(2));
        $this->assertState('playCard', seat: 2);
    }

    #[DataProvider('charactersWhoChooseWhereToDrawFrom')]
    public function testACharacterKeepsTheirDrawAfterDecliningHardLiquor(int $character, string $state): void
    {
        $this->hardLiquor($character);
        $this->discard(CARD_PANIC);

        $this->actAs(2, 'actDeclineHardLiquor');

        $this->assertState($state, seat: 2);
    }

    #[DataProvider('charactersWhoChooseWhereToDrawFrom')]
    public function testACharacterDrawsNothingWithHardLiquor(int $character, string $stateIfDeclined): void
    {
        $this->hardLiquor($character);
        $this->discard(CARD_PANIC);

        $this->actAs(2, 'actHardLiquorGainHP');

        $this->assertState('playCard', seat: 2);
        $this->assertHand(2, CARD_SALOON);
    }

    public static function charactersWhoChooseWhereToDrawFrom(): array
    {
        return [
            'Jesse Jones' => [JESSE_JONES, 'drawCard'],
            'Kit Carlson' => [KIT_CARLSON, 'selectCard'],
            'Pedro Ramirez' => [PEDRO_RAMIREZ, 'drawCard'],
        ];
    }

    // ── The Judge ────────────────────────────────────────────────────────────

    #[DataProvider('cardsPutInFrontOfAPlayer')]
    public function testNothingIsPutInFrontOfAPlayerBeforeTheJudge(int $type): void
    {
        $this->table(CARD_JUDGE);
        [$id] = $this->give(1, $type);

        $this->assertNotOffered(1, $id);
    }

    public static function cardsPutInFrontOfAPlayer(): array
    {
        return [
            'Barrel' => [CARD_BARREL],
            'a weapon' => [CARD_SCHOFIELD],
            'Jail' => [CARD_JAIL],
            'Dynamite' => [CARD_DYNAMITE],
        ];
    }

    public function testCardsAlreadyInPlayStillWorkBeforeTheJudge(): void
    {
        $this->table(CARD_JUDGE);
        [$bang] = $this->give(1, CARD_BANG);
        $this->inPlay(1, CARD_SCHOFIELD);

        $this->assertContains($this->playerId(3), $this->offeredTargets(1, $bang));
    }

    // ── Lasso ────────────────────────────────────────────────────────────────

    public function testALassoedBarrelDoesNothing(): void
    {
        $this->table(CARD_LASSO);
        [$bang] = $this->give(1, CARD_BANG);
        $this->inPlay(2, CARD_BARREL);

        $this->play(1, $bang, target: 2);

        // With no card and no Barrel there is nothing to answer with
        $this->assertState('playCard', seat: 1);
        $this->assertHp(2, 3);
    }

    #[DataProvider('lassoedDistances')]
    public function testLassoedCardsChangeNoDistance(array $mine, array $theirs, int $target, bool $isReached): void
    {
        $this->table(CARD_LASSO);
        [$bang] = $this->give(1, CARD_BANG);
        $this->inPlay(1, ...$mine);
        $this->inPlay($target, ...$theirs);

        $this->assertSame($isReached, in_array($this->playerId($target), $this->offeredTargets(1, $bang), true));
    }

    public static function lassoedDistances(): array
    {
        return [
            'weapon' => [[CARD_SCHOFIELD], [], 3, false],
            'Scope' => [[CARD_SCOPE], [], 3, false],
            'Mustang' => [[], [CARD_MUSTANG], 2, true],
        ];
    }

    public function testALassoedVolcanicAllowsNoSecondBang(): void
    {
        $this->table(CARD_LASSO);
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG);
        $this->inPlay(1, CARD_VOLCANIC);

        $this->play(1, $first, target: 2);

        $this->assertNotOffered(1, $second);
    }

    public function testALassoedJailSkipsNoTurn(): void
    {
        $this->table(CARD_LASSO);
        $this->inPlay(2, CARD_JAIL);
        $this->stackDeck(['2C']);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
    }

    public function testALassoedDynamiteNeitherExplodesNorMoves(): void
    {
        $this->table(CARD_LASSO);
        [$dynamite] = $this->inPlay(2, CARD_DYNAMITE);
        $this->stackDeck(['5S']);

        $this->endTurn(1);

        $this->assertHp(2, 4);
        $this->assertSame([$dynamite], $this->cardsInPlay(2));
    }

    // ── Law Of The West ──────────────────────────────────────────────────────

    public function testTheSecondCardOfLawOfTheWestIsShownAndMustBePlayed(): void
    {
        $bang = $this->drawsUnderLawOfTheWest(CARD_BANG);

        $this->assertSame([$bang], $this->cardsShownToEverybody());
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
        $this->play(2, $bang, target: 3);
        $this->endTurn(2);
        $this->assertState('playCard', seat: 3);
    }

    public function testAForcedCardLostToOnesOwnCatBalouNoLongerHoldsTheTurn(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST);
        [$catBalou, $bang] = $this->stackDeck([CARD_CAT_BALOU, CARD_BANG]);
        $this->endTurn(1);
        // A card to keep, so that the turn does not end by itself
        $this->give(2, CARD_MISSED);

        $this->play(2, $catBalou, target: 2);

        $this->assertContains($bang, $this->discardPile());
        $this->endTurn(2);
        $this->assertState('playCard', seat: 3);
    }

    /** BGA report 173664 */
    public function testAForcedCardLostToTheDeputyPenaltyNoLongerHoldsTheTurn(): void
    {
        $this->newGame(
            5,
            [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY],
            characters: [1 => SUZY_LAFAYETTE],
            roles: [1 => SHERIFF, 2 => DEPUTY],
        );
        $this->event(CARD_LAW_OF_THE_WEST);
        $this->h->arrange(fn() => EventCards::insertOnTop(EventCards::getActive()->getId(), LOCATION_EVENTS_DECK));
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
            $this->endTurn($seat);
        }
        foreach (range(1, 5) as $seat) {
            $this->emptyHand($seat);
        }
        [$bang] = $this->give(1, CARD_BANG);
        [, $forced] = $this->stackDeck([CARD_SALOON, CARD_BARREL]);
        $this->endTurn(5);
        $this->hp(2, 1);

        $this->play(1, $bang, target: 2);
        $this->actAs(1, 'actDefautDiscardVicePenalty');

        $this->assertContains($forced, $this->discardPile());
        // Suzy Lafayette draws with an empty hand, so her turn goes on
        $this->endTurn(1);
        $this->assertState('playCard', seat: 3);
    }

    #[DataProvider('cardsThatCannotBePlayed')]
    public function testACardThatCannotBePlayedIsNotForced(int $type, array $inPlay): void
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: BART_CASSIDY);
        $this->inPlay(2, ...$inPlay);
        $this->inPlay(1, CARD_MUSTANG);
        $this->inPlay(3, CARD_MUSTANG);
        $this->stackDeck([CARD_SALOON, $type]);
        $this->endTurn(1);

        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
    }

    public static function cardsThatCannotBePlayed(): array
    {
        return [
            'Missed!' => [CARD_MISSED, []],
            'a second Barrel' => [CARD_BARREL, [CARD_BARREL]],
            'BANG! with nobody in range' => [CARD_BANG, []],
        ];
    }

    public function testAPanicWithOnlyOneselfInReachMustBePlayedOnOneself(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: BART_CASSIDY);
        $this->inPlay(1, CARD_MUSTANG);
        $this->inPlay(3, CARD_MUSTANG);
        [, $panic] = $this->stackDeck([CARD_SALOON, CARD_PANIC]);
        $this->endTurn(1);

        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
        $this->play(2, $panic, target: 2);
        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
    }

    public function testAPanicWithNothingOfOnesOwnToTakeIsNotForced(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: BART_CASSIDY);
        $this->inPlay(1, CARD_MUSTANG);
        $this->inPlay(3, CARD_MUSTANG);
        [$saloon] = $this->stackDeck([CARD_SALOON, CARD_PANIC]);
        $this->endTurn(1);

        $this->play(2, $saloon);
        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
    }

    public function testAJailThatCanOnlyGoOnOneselfIsForced(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: BART_CASSIDY);
        $this->inPlay(3, CARD_JAIL);
        $this->inPlay(4, CARD_JAIL);
        [, $jail] = $this->stackDeck([CARD_SALOON, CARD_JAIL]);
        $this->endTurn(1);

        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
        $this->play(2, $jail, target: 2);
        $this->endTurn(2);
    }

    public function testABangIsForcedOnceAScopeBringsSomebodyIntoReach(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: BART_CASSIDY);
        $this->inPlay(1, CARD_MUSTANG);
        $this->inPlay(3, CARD_MUSTANG);
        [$scope] = $this->give(2, CARD_SCOPE);
        [, $bang] = $this->stackDeck([CARD_SALOON, CARD_BANG]);
        $this->endTurn(1);

        $this->play(2, $scope);

        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
        $this->play(2, $bang, target: 3);
        $this->endTurn(2);
        $this->assertState('playCard', seat: 3);
    }

    /** BGA report 238079: not reproduced */
    public function testAStagecoachCanBePlayedBeforeTheForcedCard(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: BART_CASSIDY);
        [$stagecoach] = $this->give(2, CARD_STAGECOACH);
        [, $bang] = $this->stackDeck([CARD_SALOON, CARD_BANG, CARD_MISSED, CARD_BARREL]);
        $this->endTurn(1);

        $this->play(2, $stagecoach);

        $this->assertCount(4, $this->hand(2));
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
        $this->play(2, $bang, target: 3);
        $this->endTurn(2);
        $this->assertState('playCard', seat: 3);
    }

    public function testCalamityJanetIsNotForcedToShootAMissedWithNobodyInRange(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: CALAMITY_JANET);
        $this->inPlay(1, CARD_MUSTANG);
        $this->inPlay(3, CARD_MUSTANG);
        $this->stackDeck([CARD_SALOON, CARD_MISSED]);
        $this->endTurn(1);

        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
    }

    public function testCalamityJanetMustPlayTheMissedSheShows(): void
    {
        $this->drawsUnderLawOfTheWest(CARD_MISSED, CALAMITY_JANET);

        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
    }

    public function testJesseJonesDrawsTwoCardsUnderLawOfTheWest(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: JESSE_JONES);
        $top = $this->stackDeck([CARD_SALOON, CARD_BANG]);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => LOCATION_DECK]);

        $this->assertEqualsCanonicalizing($top, $this->hand(2));
        $this->assertSame([$top[1]], $this->cardsShownToEverybody());
    }

    /** BGA report 167429 */
    public function testJesseJonesDrawsTwoCardsUnderLawOfTheWestFromSuzyLafayettesLastOne(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY], characters: [2 => JESSE_JONES, 3 => SUZY_LAFAYETTE]);
        $this->event(CARD_LAW_OF_THE_WEST);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
        [$stolen] = $this->give(3, CARD_BEER);
        [$suzys, $shown] = $this->stackDeck([CARD_SALOON, CARD_BANG]);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => (string) $this->playerId(3)]);

        $this->assertEqualsCanonicalizing([$stolen, $shown], $this->hand(2));
        $this->assertSame([$suzys], $this->hand(3));
        $this->assertContains($shown, $this->cardsShownToEverybody());
    }

    // ── Peyote ───────────────────────────────────────────────────────────────

    public function testARightGuessKeepsTheCardAndGuessesAgain(): void
    {
        $this->table(CARD_PEYOTE);
        [$heart, $spade] = $this->stackDeck(['6H', '2S']);
        $this->endTurn(1);
        $this->assertState('peyote', seat: 2);

        $this->guess(isRed: true);
        $this->assertState('peyote', seat: 2);
        $this->guess(isRed: true);

        $this->assertSame([$heart], $this->hand(2));
        $this->assertContains($spade, $this->discardPile());
        $this->assertState('playCard', seat: 2);
    }

    public function testBlackCanBeGuessed(): void
    {
        $this->table(CARD_PEYOTE);
        [$spade] = $this->stackDeck(['2S']);
        $this->endTurn(1);

        $this->guess(isRed: false);

        $this->assertSame([$spade], $this->hand(2));
        $this->assertState('peyote', seat: 2);
    }

    // ── Ranch ────────────────────────────────────────────────────────────────

    public function testTheRanchChangesCardsForAsManyNewOnes(): void
    {
        $this->table(CARD_RANCH);
        [$saloon, $missed] = $this->give(2, CARD_SALOON, CARD_MISSED);
        [$first, $second, $third, $fourth] = $this->stackDeck([CARD_GATLING, CARD_PANIC, CARD_DUEL, CARD_JAIL]);
        $this->endTurn(1);
        $this->assertState('ranch', seat: 2);

        $this->actAs(2, 'actDiscardCardsRanch', ['cardIds' => "{$saloon};{$first}"]);

        $this->assertEqualsCanonicalizing([$missed, $second, $third, $fourth], $this->hand(2));
        $this->assertState('playCard', seat: 2);
    }

    public function testNothingHasToBeChangedAtTheRanch(): void
    {
        $this->table(CARD_RANCH);
        $this->endTurn(1);

        $this->pass(2);

        $this->assertCount(2, $this->hand(2));
        $this->assertState('playCard', seat: 2);
    }

    // ── Ricochet ─────────────────────────────────────────────────────────────

    public function testAMissedKeepsACardFromARicochet(): void
    {
        $this->table(CARD_RICOCHET);
        [$bang] = $this->give(1, CARD_BANG);
        [$scope] = $this->inPlay(3, CARD_SCOPE);
        [$missed] = $this->give(3, CARD_MISSED);
        $this->play(1, $bang, targetCard: $scope);
        $this->assertState('react', seat: 3);

        $this->react(3, $missed);

        $this->assertSame([$scope], $this->cardsInPlay(3));
        $this->assertContains($missed, $this->discardPile());
        $this->assertHp(3, 4);
    }

    public function testARicochetWithoutAMissedDiscardsTheCardAndHurtsNobody(): void
    {
        $this->table(CARD_RICOCHET);
        [$bang] = $this->give(1, CARD_BANG);
        [$scope] = $this->inPlay(3, CARD_SCOPE);
        $this->give(3, CARD_SALOON);
        $this->play(1, $bang, targetCard: $scope);

        $this->pass(3);

        $this->assertSame([], $this->cardsInPlay(3));
        $this->assertHp(3, 4);
    }

    public function testARicochetIsNotTheBangOfTheTurn(): void
    {
        $this->table(CARD_RICOCHET);
        [$first, $second, $third] = $this->give(1, CARD_BANG, CARD_BANG, CARD_BANG);
        [$scope, $mustang] = $this->inPlay(3, CARD_SCOPE, CARD_MUSTANG);

        $this->play(1, $first, targetCard: $scope);
        $this->play(1, $second, targetCard: $mustang);
        $this->play(1, $third, target: 2);

        $this->assertSame([], $this->cardsInPlay(3));
        $this->assertHp(2, 3);
    }

    // ── Russian Roulette ─────────────────────────────────────────────────────

    public function testTheRouletteStopsAtTheFirstPlayerWithoutAMissed(): void
    {
        $this->reveals(CARD_RUSSIAN_ROULETTE, [1 => [CARD_MISSED], 2 => [CARD_SALOON], 3 => [CARD_STAGECOACH]]);
        $this->assertState('react', seat: 1);
        $this->react(1, $this->hand(1)[0]);
        $this->assertState('react', seat: 2);

        $this->pass(2);

        $this->assertHp(2, 2);
        $this->assertHp(3, 4);
        $this->assertState('playCard', seat: 1);
    }

    public function testTheRouletteGoesRoundAsLongAsEveryoneHasAMissed(): void
    {
        $this->reveals(CARD_RUSSIAN_ROULETTE, [
            1 => [CARD_MISSED, CARD_SALOON], 2 => [CARD_MISSED], 3 => [CARD_MISSED], 4 => [CARD_MISSED],
        ]);
        foreach (range(1, 4) as $seat) {
            $missed = $this->player($seat, fn($player) => array_values($player->getHand()
                ->filter(fn($card) => $card->getType() === CARD_MISSED)->getIds()));
            $this->react($seat, $missed[0]);
        }
        $this->assertState('react', seat: 1);

        $this->pass(1);

        $this->assertHp(1, 3);
        $this->assertHp(2, 4);
    }

    public function testAPlayerWithNoCardsLosesTheRouletteAtOnce(): void
    {
        $this->reveals(CARD_RUSSIAN_ROULETTE, [1 => [CARD_MISSED], 3 => [CARD_MISSED]]);

        $this->react(1, $this->hand(1)[0]);

        $this->assertHp(2, 2);
        $this->assertHp(3, 4);
    }

    // ── Sniper ───────────────────────────────────────────────────────────────

    #[DataProvider('missedAgainstASniper')]
    public function testASniperTakesTwoMissedToStop(int $missed, int $lifePoints): void
    {
        $this->table(CARD_SNIPER);
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG);
        $held = $this->give(2, CARD_MISSED, CARD_MISSED);
        $this->play(1, $first, target: 2, secondCard: $second);

        if ($missed > 0) {
            $this->react(2, ...array_slice($held, 0, $missed));
        }
        if ($missed < 2) {
            $this->pass(2);
        }

        $this->assertHp(2, $lifePoints);
        $this->assertState('playCard', seat: 1);
    }

    public static function missedAgainstASniper(): array
    {
        return ['none' => [0, 3], 'one' => [1, 3], 'two' => [2, 4]];
    }

    // ── Vendetta ─────────────────────────────────────────────────────────────

    public function testAHeartGivesOneMoreTurnAndNoSecondDraw(): void
    {
        $this->table(CARD_VENDETTA);
        $stacked = $this->stackDeck(['6H', CARD_GATLING, CARD_STAGECOACH, '7H']);

        $this->endTurn(1);
        $this->assertState('playCard', seat: 1);
        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertContains($stacked[3], $this->hand(2));
    }

    public function testNoHeartNoSecondTurn(): void
    {
        $this->table(CARD_VENDETTA);
        $this->stackDeck(['2C']);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
    }

    public function testDyingInTheSecondTurnGivesNoThird(): void
    {
        $this->table(CARD_VENDETTA, options: [OPTION_FISTFUL_OF_CARDS_EXPANSION => OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN]);
        $this->stackDeck(['2C']);
        $this->endTurn(1);
        $this->emptyHand(2);
        $this->stackDeck(['7H']);
        $this->endTurn(2);
        $this->assertState('playCard', seat: 2);
        $this->emptyHand(2);
        $this->hp(2, 1);
        [$duel] = $this->give(2, CARD_DUEL);
        [$bang] = $this->give(1, CARD_BANG);
        $this->play(2, $duel, target: 1);
        // With no Bang! to answer with, seat 2 loses the duel at once
        $this->react(1, $bang);

        $this->assertState('playCard', seat: 3);
        $this->assertCount(0, $this->hand(2));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(
        ?int $event = null,
        int $first = VULTURE_SAM,
        int $second = ROSE_DOOLAN,
        array $options = [],
    ): void {
        $third = SID_KETCHUM === $second ? BART_CASSIDY : SID_KETCHUM;
        $this->newGame(
            options: $options + [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY],
            characters: [1 => $first, 2 => $second, 3 => $third, 4 => SLAB_THE_KILLER],
        );
        if ($event !== null) {
            $this->event($event);
        }
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** Back under the deck, in no particular order. */
    private function emptyDiscardPile(): void
    {
        $this->h->arrange(fn() => Cards::move($this->discardPileIds(), LOCATION_DECK));
    }

    /** @return list<int> */
    private function discardPileIds(): array
    {
        return array_values(Cards::getInLocation(LOCATION_DISCARD)->getIds());
    }

    /** Seat 2 starts their turn with 4 life points; seat 3 is the only other wounded player. */
    private function bloodBrothers(): void
    {
        $this->table(CARD_BLOOD_BROTHERS);
        $this->hp(3, 2);
        $this->endTurn(1);
        $this->assertState('bloodBrothers', seat: 2);
    }

    private function shootBothOutlawsBeforeDeadMan(): void
    {
        $this->table(
            options: [OPTION_FISTFUL_OF_CARDS_EXPANSION => OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN],
        );
        $this->inPlay(1, CARD_VOLCANIC);
        foreach ([2, 3] as $seat) {
            [$bang] = $this->give(1, CARD_BANG);
            $this->hp($seat, 1);
            $this->play(1, $bang, target: $seat);
        }
        $this->emptyHand(1);
        $this->give(1, CARD_MISSED);
        $this->event(CARD_DEAD_MAN);
    }

    /** Seat 2 starts their turn with 2 life points and a Saloon. */
    private function hardLiquor(int $character = ROSE_DOOLAN): void
    {
        $this->table(CARD_HARD_LIQUOR, second: $character);
        $this->give(2, CARD_SALOON);
        $this->hp(2, 2);
        $this->endTurn(1);
        $this->assertState('hardLiquor', seat: 2);
    }

    /** Seat 2 has drawn a Saloon and then the card asked for. */
    private function drawsUnderLawOfTheWest(int $type, int $character = ROSE_DOOLAN): int
    {
        $this->table(CARD_LAW_OF_THE_WEST, second: $character);
        [, $second] = $this->stackDeck([CARD_SALOON, $type]);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 2);

        return $second;
    }

    private function guess(bool $isRed): void
    {
        $this->actAs(2, 'actPeyoteGuess', ['isRed' => $isRed]);
    }

    /**
     * The event comes in play at the start of the Sheriff's second turn, with the hands as given.
     *
     * @param array<int, list<int>> $hands seat => cards; the other hands are empty
     */
    private function reveals(int $event, array $hands): void
    {
        $this->table();
        $this->reveal($event, function () use ($hands): void {
            foreach (range(1, 4) as $seat) {
                $this->emptyHand($seat);
            }
            foreach ($hands as $seat => $cards) {
                $this->give($seat, ...$cards);
            }
        });
    }
}
