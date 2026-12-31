<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\UserException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The cards of Dodge City while an event of High Noon or A Fistful Of Cards is active (DC p.2: any mix can be played).
 * Seat 1 is the Sheriff; seats 2 and 3 are the Outlaws.
 */
final class DodgeCityEventsTest extends TestCase
{
    use PlaysTheGame;

    private const GREEN_CARDS = [
        'Sombrero' => CARD_SOMBRERO, 'Ten Gallon Hat' => CARD_TEN_GALLON_HAT, 'Iron Plate' => CARD_IRON_PLATE,
        'Bible' => CARD_BIBLE, 'Canteen' => CARD_CANTEEN, 'Pony Express' => CARD_PONY_EXPRESS, 'Knife' => CARD_KNIFE,
        'Derringer' => CARD_DERRINGER, 'Pepperbox' => CARD_PEPPERBOX, 'Buffalo Rifle' => CARD_BUFFALO_RIFLE,
        'Howitzer' => CARD_HOWITZER, 'Conestoga' => CARD_CONESTOGA, 'Can Can' => CARD_CAN_CAN,
    ];

    // ── Lasso [H8] ───────────────────────────────────────────────────────────

    #[DataProvider('greenCards')]
    public function testALassoedGreenCardCannotBeUsed(int $card): void
    {
        $this->table(CARD_LASSO);
        $this->hp(1, 2);
        $this->give(2, CARD_SALOON);
        [$id] = $this->inPlay(1, $card);

        $this->assertNotOffered(1, $id);
    }

    public function testALassoedBinocularAndHideoutChangeNoDistance(): void
    {
        $this->table(CARD_LASSO);
        [$bang] = $this->give(1, CARD_BANG);
        $this->inPlay(1, CARD_BINOCULAR);
        $this->inPlay(2, CARD_HIDEOUT);

        $this->assertEqualsCanonicalizing([$this->playerId(2), $this->playerId(4)], $this->offeredTargets(1, $bang));
    }

    // ── The Judge [H8] ───────────────────────────────────────────────────────

    #[DataProvider('cardsPutInFrontOfAPlayer')]
    public function testNothingIsPutInFrontOfAPlayerBeforeTheJudge(int $card): void
    {
        $this->table(CARD_JUDGE);
        [$id] = $this->give(1, $card);

        $this->assertNotOffered(1, $id);
    }

    public static function cardsPutInFrontOfAPlayer(): array
    {
        return ['Binocular' => [CARD_BINOCULAR], 'Hideout' => [CARD_HIDEOUT], ...self::greenCards()];
    }

    public function testAGreenCardAlreadyInPlayIsUsedInItsOwnersTurnBeforeTheJudge(): void
    {
        $this->table(CARD_JUDGE);
        $this->hp(1, 2);
        [$canteen, $knife] = $this->inPlay(1, CARD_CANTEEN, CARD_KNIFE);

        $this->play(1, $canteen);
        $this->play(1, $knife, target: 2);

        $this->assertHp(1, 3);
        $this->assertHp(2, 3);
    }

    // ── Ricochet ─────────────────────────────────────────────────────────────

    #[DataProvider('attacksFromTheHand')]
    public function testOnlyABangRicochets(int $card): void
    {
        $this->table(CARD_RICOCHET);
        [$id, $another] = $this->give(1, $card, CARD_SALOON);
        [$scope] = $this->inPlay(2, CARD_SCOPE);

        $this->assertRefused(fn() => $this->play(1, $id, targetCard: $scope, another: $another));
    }

    public function testAKnifeDoesNotRicochet(): void
    {
        $this->table(CARD_RICOCHET);
        [$knife] = $this->inPlay(1, CARD_KNIFE);
        [$scope] = $this->inPlay(2, CARD_SCOPE);

        $this->assertRefused(fn() => $this->play(1, $knife, targetCard: $scope));
    }

    public function testARicochetDiscardsAGreenCard(): void
    {
        $this->table(CARD_RICOCHET);
        [$bang] = $this->give(1, CARD_BANG);
        [$canteen] = $this->inPlay(3, CARD_CANTEEN);

        $this->play(1, $bang, targetCard: $canteen);

        $this->assertSame([], $this->cardsInPlay(3));
        $this->assertContains($canteen, $this->discardPile());
        $this->assertHp(3, 4);
    }

    public function testASombreroKeepsAnotherCardFromARicochet(): void
    {
        $this->table(CARD_RICOCHET);
        [$bang] = $this->give(1, CARD_BANG);
        [$sombrero, $scope] = $this->inPlay(3, CARD_SOMBRERO, CARD_SCOPE);
        $this->play(1, $bang, targetCard: $scope);

        $this->react(3, $sombrero);

        $this->assertSame([$scope], $this->cardsInPlay(3));
        $this->assertHp(3, 4);
    }

    #[DataProvider('greenMissedCards')]
    public function testUsingTheCardARicochetIsAimedAtEndsIt(int $card, int $drawn): void
    {
        [$target, $missed] = $this->ricochetOfSlabTheKiller($card);

        $this->react(3, $target);

        $this->assertState('playCard', seat: 1);
        $this->assertContains($target, $this->discardPile());
        $this->assertContains($missed, $this->hand(3));
        $this->assertCount(2 + $drawn, $this->hand(3));
        $this->assertHp(3, 4);
    }

    public static function greenMissedCards(): array
    {
        return ['Sombrero' => [CARD_SOMBRERO, 0], 'Bible' => [CARD_BIBLE, 1]];
    }

    public function testTheCardARicochetIsAimedAtIsUsedAlone(): void
    {
        [$sombrero, $missed] = $this->ricochetOfSlabTheKiller(CARD_SOMBRERO);

        $this->assertSame([$missed => 2, $sombrero => 1], $this->reactionAmounts(3));
        $this->assertRefused(fn() => $this->react(3, $sombrero, $missed));
        $this->assertRefused(fn() => $this->react(3, $missed, $sombrero));
    }

    /** A Barrel stays in play, so unlike a green card it goes along with a Missed! */
    #[DataProvider('barrelDraws')]
    public function testTheBarrelARicochetIsAimedAtGoesAlongWithAMissed(int $chosen, string $state): void
    {
        [$barrel, $missed] = $this->ricochetOfSlabTheKiller(CARD_BARREL);
        $flipped = $this->stackDeck(['QH', '2S']);

        $this->react(3, $missed, $barrel);
        $this->select(3, $flipped[$chosen]);

        $this->assertState($state);
        $this->assertSame([$barrel], $this->cardsInPlay(3));
        $this->assertContains($missed, $this->discardPile());
    }

    public static function barrelDraws(): array
    {
        return ['Lucky Duke takes the Heart' => [0, 'playCard'], 'the other one' => [1, 'react']];
    }

    public function testTheCardARicochetIsAimedAtCanStillBeUsedAfterOneMissed(): void
    {
        [$sombrero, $missed] = $this->ricochetOfSlabTheKiller(CARD_SOMBRERO);
        $this->react(3, $missed);
        $this->assertState('react', seat: 3);

        $this->react(3, $sombrero);

        $this->assertState('playCard', seat: 1);
        $this->assertSame([], $this->cardsInPlay(3));
    }

    public function testTwoOtherMissedSymbolsKeepTheCardFromSlabTheKiller(): void
    {
        [$sombrero, $missed] = $this->ricochetOfSlabTheKiller(CARD_SOMBRERO);
        [$plate] = $this->inPlay(3, CARD_IRON_PLATE);

        $this->react(3, $missed, $plate);

        $this->assertState('playCard', seat: 1);
        $this->assertSame([$sombrero], $this->cardsInPlay(3));
    }

    // ── Sniper ───────────────────────────────────────────────────────────────

    #[DataProvider('attacksFromTheHand')]
    public function testOnlyBangCardsAreDiscardedTogetherForTheSniper(int $card): void
    {
        $this->table(CARD_SNIPER);
        [$bang, $id] = $this->give(1, CARD_BANG, $card);

        $this->assertArrayNotHasKey('with_another_card', $this->options(1)[$bang]);
        $this->assertRefused(fn() => $this->play(1, $bang, target: 2, secondCard: $id));
    }

    public function testDifferentMissedSymbolsStopASniper(): void
    {
        $this->table(CARD_SNIPER);
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG);
        [$dodge] = $this->give(2, CARD_DODGE);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        [$next] = $this->stackDeck([CARD_JAIL]);
        $this->play(1, $first, target: 2, secondCard: $second);

        $this->react(2, $dodge, $sombrero);

        $this->assertHp(2, 4);
        $this->assertSame([$next], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    // ── The Sermon ───────────────────────────────────────────────────────────

    #[DataProvider('attacksFromTheHand')]
    public function testOtherAttacksArePlayedDuringTheSermon(int $card): void
    {
        $this->table(CARD_SERMON);
        [$id, $bang] = $this->give(1, $card, CARD_BANG);
        $this->assertNotOffered(1, $bang);

        $this->play(1, $id, target: 2, another: $bang);

        $this->assertHp(2, 3);
    }

    public function testAGreenAttackIsUsedDuringTheSermon(): void
    {
        $this->table(CARD_SERMON);
        [$rifle] = $this->inPlay(1, CARD_BUFFALO_RIFLE);

        $this->play(1, $rifle, target: 3);

        $this->assertHp(3, 3);
    }

    // ── The Reverend ─────────────────────────────────────────────────────────

    /** HN FAQ Q01: a card that only shares the symbol is not a Beer */
    public function testOnlyBeerIsForbiddenDuringTheReverend(): void
    {
        $this->table(CARD_REVEREND);
        $this->emptyHand(1);
        $this->hp(1, 1);
        [$beer, $whisky, $tequila, $saloon] = $this->give(1, CARD_BEER, CARD_WHISKY, CARD_TEQUILA, CARD_SALOON);
        [$canteen] = $this->inPlay(1, CARD_CANTEEN);
        $this->assertNotOffered(1, $beer);

        $this->play(1, $canteen);
        $this->play(1, $whisky, another: $beer);
        $this->assertHp(1, 4);
        $this->play(1, $tequila, target: 1, another: $saloon);

        $this->assertHp(1, 5);
    }

    // ── Law Of The West [H11] ────────────────────────────────────────────────

    #[DataProvider('greenCards')]
    public function testAHighlightedGreenCardMustBePutInPlay(int $card): void
    {
        $green = $this->lawOfTheWest($card);

        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
        $this->play(2, $green);
        $this->endTurn(2);

        $this->assertSame([$green], $this->cardsInPlay(2));
        $this->assertState('playCard', seat: 3);
    }

    #[DataProvider('cardsThatCannotBePlayed')]
    public function testACardThatCannotBePlayedIsNotForced(int $card, int ...$inPlay): void
    {
        $this->lawOfTheWest($card, ...$inPlay);

        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
    }

    public static function cardsThatCannotBePlayed(): array
    {
        return ['Dodge' => [CARD_DODGE], 'a second Iron Plate' => [CARD_IRON_PLATE, CARD_IRON_PLATE]];
    }

    public function testAHighlightedPunchIsForcedOnlyWithSomebodyAtDistanceOne(): void
    {
        $this->table(CARD_LAW_OF_THE_WEST);
        $this->inPlay(1, CARD_HIDEOUT);
        $this->inPlay(3, CARD_MUSTANG);
        [$binocular] = $this->give(2, CARD_BINOCULAR);
        [, $punch] = $this->stackDeck([CARD_SALOON, CARD_PUNCH]);
        $this->endTurn(1);
        $this->assertNotOffered(2, $punch);

        $this->play(2, $binocular);

        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
        $this->play(2, $punch, target: 3);
        $this->endTurn(2);
        $this->assertState('playCard', seat: 3);
    }

    // ── Abandoned Mine ───────────────────────────────────────────────────────

    /** Its text is about phase 1 only */
    #[DataProvider('cardsThatDrawInAnswer')]
    public function testACardDrawnInAnswerDoesNotComeFromTheMine(int $card, bool $isGreen): void
    {
        $this->table(CARD_ABANDONED_MINE);
        [$id] = $isGreen ? $this->inPlay(2, $card) : $this->give(2, $card);
        [$bang] = $this->give(1, CARD_BANG);
        $this->discard(CARD_PANIC);
        [$next] = $this->stackDeck([CARD_JAIL]);
        $this->play(1, $bang, target: 2);

        $this->react(2, $id);

        $this->assertSame([$next], $this->hand(2));
    }

    public static function cardsThatDrawInAnswer(): array
    {
        return ['Dodge' => [CARD_DODGE, false], 'Bible' => [CARD_BIBLE, true]];
    }

    #[DataProvider('cardsThatDrawInTheTurn')]
    public function testACardDrawnInPhaseTwoDoesNotComeFromTheMine(int $card, ?int $target, int $amount): void
    {
        $this->table(CARD_ABANDONED_MINE);
        $this->emptyHand(1);
        [$id] = $this->inPlay(1, $card);
        $this->discard(CARD_PANIC, CARD_CAT_BALOU, CARD_GATLING);
        $top = $this->stackDeck([CARD_JAIL, CARD_DUEL, CARD_SALOON]);

        $this->play(1, $id, target: $target);

        $this->assertEqualsCanonicalizing(array_slice($top, 0, $amount), $this->hand(1));
    }

    public static function cardsThatDrawInTheTurn(): array
    {
        return ['Derringer' => [CARD_DERRINGER, 2, 1], 'Pony Express' => [CARD_PONY_EXPRESS, null, 3]];
    }

    // ── Ambush ───────────────────────────────────────────────────────────────

    public function testAPunchReachesEverybodyDuringAmbushUnlessTheirCardsSayOtherwise(): void
    {
        $this->table(CARD_AMBUSH);
        [$punch] = $this->give(1, CARD_PUNCH);
        $this->inPlay(4, CARD_HIDEOUT);
        $this->assertEqualsCanonicalizing([$this->playerId(2), $this->playerId(3)], $this->offeredTargets(1, $punch));

        $this->inPlay(1, CARD_BINOCULAR);

        $this->assertContains($this->playerId(4), $this->offeredTargets(1, $punch));
    }

    // ── Blessing, Curse ──────────────────────────────────────────────────────

    #[DataProvider('suitsOfAllCards')]
    public function testBlessingAndCurseDecideABarrelAgainstAPunch(int $event, string $flipped, int $lifePoints): void
    {
        $this->table($event);
        [$punch] = $this->give(1, CARD_PUNCH);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_SALOON);
        $this->stackDeck([$flipped]);
        $this->play(1, $punch, target: 2);

        $this->react(2, $barrel);
        if ($this->state() === 'react') {
            $this->pass(2);
        }

        $this->assertHp(2, $lifePoints);
    }

    public static function suitsOfAllCards(): array
    {
        return ['Blessing' => [CARD_BLESSING, '2C', 4], 'Curse' => [CARD_CURSE, '6H', 3]];
    }

    // ── Vendetta ─────────────────────────────────────────────────────────────

    public function testAGreenCardIsReadyInTheExtraTurnOfAVendetta(): void
    {
        $this->table(CARD_VENDETTA);
        [$knife] = $this->give(1, CARD_KNIFE);
        $this->play(1, $knife);
        $this->assertNotOffered(1, $knife);
        $this->stackDeck(['6H']);

        $this->endTurn(1);
        $this->assertState('playCard', seat: 1);
        $this->play(1, $knife, target: 2);

        $this->assertHp(2, 3);
    }

    // ── Ghost Town, Dead Man ─────────────────────────────────────────────────

    public function testTheGreenCardOfAGhostLeavesWithThem(): void
    {
        [$sombrero] = $this->ghostTurn(CARD_SOMBRERO);
        $this->play(2, $sombrero);
        $this->emptyHand(2);

        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($sombrero, $this->discardPile());
    }

    /** DC FAQ Q16: a ghost can regain life points */
    public function testAGhostUsesACanteenAndStillLeaves(): void
    {
        $this->ghostTurn();
        [$canteen] = $this->inPlay(2, CARD_CANTEEN);

        $this->play(2, $canteen);
        $this->assertHp(2, 1);
        $this->emptyHand(2);
        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
        $this->assertSame([], $this->hand(2));
    }

    public function testDeadManBringsAPlayerBackWithoutTheirGreenCards(): void
    {
        $this->table(CARD_DEAD_MAN, BART_CASSIDY, [OPTION_FISTFUL_OF_CARDS_EXPANSION => OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN]);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        [$bang] = $this->give(1, CARD_BANG);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->pass(2);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 2);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($sombrero, $this->discardPile());
    }

    // ── A Fistful Of Cards ───────────────────────────────────────────────────

    public function testMissedSymbolsStopTheShotsOfAFistfulOfCards(): void
    {
        $this->table(CARD_FISTFUL_OF_CARDS);
        [$dodge] = $this->give(2, CARD_DODGE, CARD_SALOON);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        $this->endTurn(1);

        $this->react(2, $dodge);
        $this->react(2, $sombrero);

        // The card a Dodge brings is not shot at
        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 4);
        $this->assertCount(4, $this->hand(2));
    }

    // ── Russian Roulette ─────────────────────────────────────────────────────

    public function testEveryMissedSymbolCountsInTheRoulette(): void
    {
        $this->roulette([1 => [CARD_DODGE], 3 => [CARD_MISSED], 4 => [CARD_SALOON]], [2 => [CARD_SOMBRERO], 4 => [CARD_BIBLE]]);

        $this->react(1, $this->hand(1)[0]);
        $this->react(2, $this->cardsInPlay(2)[0]);
        $this->react(3, $this->hand(3)[0]);
        $this->react(4, $this->cardsInPlay(4)[0]);
        $this->assertState('react', seat: 1);
        // The card their Dodge brought
        $this->assertCount(1, $this->hand(1));
        $this->assertCount(2, $this->hand(4));
        $this->pass(1);

        $this->assertHp(1, 3);
        $this->assertState('playCard', seat: 1);
    }

    public function testTheRouletteGoesOnForMoreThanSevenRounds(): void
    {
        $this->roulette([], arrange: function (): void {
            $this->eliminate(2);
            $this->eliminate(3);
            $this->give(1, CARD_DODGE, ...array_fill(0, 7, CARD_MISSED));
        });
        $this->give(4, CARD_DODGE, ...array_fill(0, 6, CARD_MISSED));

        foreach (range(1, 7) as $ignored) {
            $this->react(1, $this->missed(1));
            $this->react(4, $this->missed(4));
        }
        $this->assertState('react', seat: 1);
        $this->react(1, $this->missed(1));
        $this->assertState('react', seat: 4);
        $this->pass(4);

        $this->assertHp(1, 5);
        $this->assertHp(4, 2);
        $this->assertState('playCard', seat: 1);
    }

    public function testTheRouletteGoesOnAfterTheLastPlayerOfARoundQuits(): void
    {
        $this->roulette([1 => [CARD_MISSED, CARD_MISSED], 2 => [CARD_MISSED, CARD_SALOON], 3 => [CARD_MISSED], 4 => [CARD_MISSED]]);
        foreach (range(1, 3) as $seat) {
            $this->react($seat, $this->missed($seat));
        }

        $this->h->zombie($this->playerId(4));

        $this->assertState('react', seat: 1);
        $this->react(1, $this->missed(1));
        $this->assertState('react', seat: 2);
        $this->pass(2);
        $this->assertHp(2, 2);
        $this->assertState('playCard', seat: 1);
    }

    // ── Events that only have to work with the new cards in hand ─────────────

    public function testTheDaltonsTakeABinocular(): void
    {
        $this->table(CARD_DALTONS);
        [$binocular] = $this->inPlay(2, CARD_BINOCULAR);

        $this->reveal(CARD_DALTONS);

        $this->assertContains($binocular, $this->discardPile());
    }

    public function testHowitzerGoesClockwiseDuringGoldRush(): void
    {
        $this->table(CARD_GOLD_RUSH);
        [$howitzer] = $this->inPlay(1, CARD_HOWITZER);
        foreach ([2 => CARD_SALOON, 3 => CARD_DUEL, 4 => CARD_JAIL] as $seat => $held) {
            $this->give($seat, $held);
        }

        $this->play(1, $howitzer);

        foreach ([2, 3, 4] as $seat) {
            $this->assertState('react', seat: $seat);
            $this->pass($seat);
        }
    }

    public function testANewCardIsKeptAfterARightGuessWithPeyote(): void
    {
        $this->table(CARD_PEYOTE);
        [$dodge, $sombrero] = $this->stackDeck([CARD_DODGE, CARD_SOMBRERO]);
        $this->endTurn(1);

        $this->actAs(2, 'actPeyoteGuess', ['isRed' => true]);
        $this->actAs(2, 'actPeyoteGuess', ['isRed' => true]);

        $this->assertSame([$dodge], $this->hand(2));
        $this->assertContains($sombrero, $this->discardPile());
        $this->assertState('playCard', seat: 2);
    }

    public function testNewCardsAreChangedAtTheRanch(): void
    {
        $this->table(CARD_RANCH);
        [$bible, $brawl] = $this->give(2, CARD_BIBLE, CARD_BRAWL);
        $top = $this->stackDeck([CARD_KNIFE, CARD_PUNCH, CARD_CANTEEN, CARD_WHISKY]);
        $this->endTurn(1);

        $this->actAs(2, 'actDiscardCardsRanch', ['cardIds' => "{$bible};{$brawl}"]);

        $this->assertEqualsCanonicalizing($top, $this->hand(2));
        $this->assertState('playCard', seat: 2);
    }

    public function testABloodBrotherRegainsTheLifePointWithACanteen(): void
    {
        $this->table(CARD_BLOOD_BROTHERS);
        $this->hp(3, 2);
        [$canteen] = $this->inPlay(2, CARD_CANTEEN);
        $this->endTurn(1);
        $this->actAs(2, 'actReactBloodBrothers', ['playerId' => $this->playerId(3)]);
        $this->assertHp(2, 3);

        $this->play(2, $canteen);

        $this->assertHp(2, 4);
        $this->assertHp(3, 3);
    }

    public function testAGreenCardKeepsTheTurnOpenAfterHardLiquor(): void
    {
        $this->table(CARD_HARD_LIQUOR);
        $this->hp(2, 1);
        [$pony] = $this->inPlay(2, CARD_PONY_EXPRESS);
        $this->endTurn(1);

        $this->actAs(2, 'actHardLiquorGainHP');

        $this->assertHp(2, 2);
        $this->assertSame([], $this->hand(2));
        $this->assertState('playCard', seat: 2);
        $this->play(2, $pony);
        $this->assertCount(3, $this->hand(2));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    public static function greenCards(): array
    {
        return array_map(fn(int $card) => [$card], self::GREEN_CARDS);
    }

    public static function attacksFromTheHand(): array
    {
        return ['Punch' => [CARD_PUNCH], 'Springfield' => [CARD_SPRINGFIELD]];
    }

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(?int $event, int $first = VULTURE_SAM, array $options = []): void
    {
        $options += $event !== null && $event < CARD_RANCH
            ? [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY, OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN]
            : [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY];
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options, characters: [
            1 => $first, 2 => WILLY_THE_KID, 3 => LUCKY_DUKE, 4 => CALAMITY_JANET,
        ]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
        if ($event !== null && $event !== CARD_DALTONS) {
            $this->event($event);
        }
    }

    /** At a card in front of seat 3, who holds a Missed! and a Saloon. Returns the ids of the card and of the Missed! */
    private function ricochetOfSlabTheKiller(int $card): array
    {
        $this->table(CARD_RICOCHET, first: SLAB_THE_KILLER);
        [$bang] = $this->give(1, CARD_BANG);
        [$missed] = $this->give(3, CARD_MISSED, CARD_SALOON);
        [$target] = $this->inPlay(3, $card);
        $this->play(1, $bang, targetCard: $target);
        $this->assertState('react', seat: 3);

        return [$target, $missed];
    }

    /** Returns card id => how many Missed! the client lets the player pick with it */
    private function reactionAmounts(int $seat): array
    {
        return array_column($this->player($seat, fn($player) => $player->getDefensiveOptions())['cards'], 'amount', 'id');
    }

    /** Seat 2 has drawn a Saloon and then the card asked for. */
    private function lawOfTheWest(int $highlighted, int ...$inPlay): int
    {
        $this->table(CARD_LAW_OF_THE_WEST);
        $this->inPlay(2, ...$inPlay);
        [, $id] = $this->stackDeck([CARD_SALOON, $highlighted]);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 2);

        return $id;
    }

    /** Seat 2 comes back from the dead for their turn and draws the card asked for. Returns its id */
    private function ghostTurn(int ...$drawn): array
    {
        $this->table(null, BART_CASSIDY, [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY, OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN]);
        [$bang] = $this->give(1, CARD_BANG);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->event(CARD_GHOST_TOWN);
        $ids = $this->stackDeck($drawn);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 2);

        return $ids;
    }

    /** The Roulette starts with these cards in the hands and in play, and no others in the hands. */
    private function roulette(array $hands, array $inPlay = [], ?callable $arrange = null): void
    {
        $this->table(null);
        $this->reveal(CARD_RUSSIAN_ROULETTE, function () use ($hands, $inPlay, $arrange): void {
            foreach (range(1, 4) as $seat) {
                $this->emptyHand($seat);
            }
            foreach ($hands as $seat => $cards) {
                $this->give($seat, ...$cards);
            }
            foreach ($inPlay as $seat => $cards) {
                $this->inPlay($seat, ...$cards);
            }
            if ($arrange !== null) {
                $arrange();
            }
        });
        $this->assertState('react', seat: 1);
    }

    /** A Missed! or a Dodge in the hand */
    private function missed(int $seat): int
    {
        return $this->player($seat, fn($player) => $player->getHand()
            ->filter(fn($card) => in_array($card->getType(), [CARD_MISSED, CARD_DODGE], true))->first()->getId());
    }
}
