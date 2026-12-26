<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\EventCards;
use Bga\GameFramework\VisibleSystemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The events of High Noon, as their cards describe them, and The Hangover against every character. Seat 1 is the Sheriff
 * and seats 2 and 3 are the Outlaws.
 */
final class HighNoonTest extends TestCase
{
    use PlaysTheGame;

    // ── Blessing and Curse ───────────────────────────────────────────────────

    #[DataProvider('barrelFlips')]
    public function testBlessingAndCurseDecideABarrel(int $event, string $flipped, int $lifePoints): void
    {
        $this->table($event);
        [$bang] = $this->give(1, CARD_BANG);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_SALOON);
        $this->stackDeck([$flipped]);
        $this->play(1, $bang, target: 2);

        $this->react(2, $barrel);
        if ($lifePoints < 4) {
            $this->pass(2);
        }

        $this->assertHp(2, $lifePoints);
    }

    public static function barrelFlips(): array
    {
        return [
            'Blessing, a Spade' => [CARD_BLESSING, '2S', 4],
            'Curse, a Heart' => [CARD_CURSE, '6H', 3],
        ];
    }

    #[DataProvider('dynamiteFlips')]
    public function testBlessingAndCurseDecideTheDynamite(int $event, string $flipped, int $lifePoints, int $holder): void
    {
        $this->table($event);
        [$dynamite] = $this->inPlay(2, CARD_DYNAMITE);
        $this->stackDeck([$flipped]);

        $this->endTurn(1);

        $this->assertHp(2, $lifePoints);
        $this->assertSame($holder === 3 ? [$dynamite] : [], $this->cardsInPlay(3));
        $this->assertSame([], $this->cardsInPlay(2));
    }

    public static function dynamiteFlips(): array
    {
        return [
            'Blessing, a low Spade passes it on' => [CARD_BLESSING, '5S', 4, 3],
            'Curse, a low Heart sets it off' => [CARD_CURSE, '6H', 1, 2],
        ];
    }

    #[DataProvider('jailFlips')]
    public function testBlessingAndCurseDecideTheJail(int $event, string $flipped, int $playing): void
    {
        $this->table($event);
        $this->inPlay(2, CARD_JAIL);
        $this->stackDeck([$flipped]);

        $this->endTurn(1);

        $this->assertState('playCard', seat: $playing);
        $this->assertSame([], $this->cardsInPlay(2));
    }

    public static function jailFlips(): array
    {
        return ['Blessing, a Club' => [CARD_BLESSING, '2C', 2], 'Curse, a Heart' => [CARD_CURSE, '6H', 3]];
    }

    #[DataProvider('blackJackCards')]
    public function testBlessingAndCurseDecideBlackJacksSecondCard(int $event, string $second, int $cards, string $log): void
    {
        $this->table($event, second: BLACK_JACK);
        $this->stackDeck([CARD_GATLING, $second, CARD_SALOON]);

        $this->endTurn(1);

        $this->assertCount($cards, $this->hand(2));
        $this->assertLog($log);
    }

    public static function blackJackCards(): array
    {
        return [
            'Blessing, a Club' => [CARD_BLESSING, '2C', 3, 'Black Jack effect was successful because of Blessing'],
            'Curse, a Heart' => [CARD_CURSE, '6H', 2, 'Black Jack effect failed because of Curse'],
        ];
    }

    // ── The Daltons ──────────────────────────────────────────────────────────

    public function testEveryPlayerWithBlueCardsDiscardsOneToTheDaltons(): void
    {
        $this->table();
        $this->inPlay(2, CARD_SCOPE);
        [$schofield, $barrel] = $this->inPlay(3, CARD_SCHOFIELD, CARD_BARREL);

        $this->reveal(CARD_DALTONS);

        $this->assertState('chooseAndDiscardBlueCard', seat: 3);
        $this->actAs(3, 'actDiscardBlue', ['card' => $schofield]);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertSame([$barrel], $this->cardsInPlay(3));
        $this->assertState('playCard', seat: 1);
    }

    // ── The Doctor ───────────────────────────────────────────────────────────

    public function testTheDoctorHealsEveryoneWithTheFewestLifePoints(): void
    {
        $this->table();
        $this->hp(2, 2);
        $this->hp(3, 2);
        $this->hp(4, 3);

        $this->reveal(CARD_DOCTOR);

        $this->assertHp(1, 5);
        $this->assertHp(2, 3);
        $this->assertHp(3, 3);
        $this->assertHp(4, 3);
    }

    // ── Ghost Town ───────────────────────────────────────────────────────────

    public function testAGhostReturnsForTheirTurnAndDrawsThreeCards(): void
    {
        $this->shootSeatTwoBeforeGhostTown();
        $this->event(CARD_GHOST_TOWN);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertCount(3, $this->hand(2));
    }

    public function testAGhostLeavesAgainAtTheEndOfTheirTurn(): void
    {
        $this->shootSeatTwoBeforeGhostTown();
        $this->event(CARD_GHOST_TOWN);
        $this->endTurn(1);
        $this->emptyHand(2);

        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
        $this->assertTrue($this->player(2, fn($player) => $player->isEliminated()));
    }

    /** BGA reports 250144 and 189703 */
    public function testTheFirstPlayerEliminatedStillComesBackWithDeadManAfterTheirGhostTurn(): void
    {
        $this->table(options: [
            OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC,
            OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS,
        ]);
        // Both are still to come when the players die
        foreach ([CARD_DEAD_MAN, CARD_GHOST_TOWN] as $event) {
            $this->event($event);
            $this->h->arrange(fn() => EventCards::insertOnTop(EventCards::getActive()->getId(), LOCATION_EVENTS_DECK));
        }
        $this->inPlay(1, CARD_VOLCANIC);
        foreach ([2, 3] as $seat) {
            [$bang] = $this->give(1, CARD_BANG);
            $this->hp($seat, 1);
            $this->play(1, $bang, target: $seat);
        }
        $this->event(CARD_GHOST_TOWN);
        $this->h->arrange(function (): void {
            // Dead Man is the next card revealed
            EventCards::insertOnTop(EventCards::getSelectQuery()->where('type', CARD_DEAD_MAN)->getSingle()->getId(), LOCATION_EVENTS_DECK);
        });
        $this->emptyHand(1);
        $this->endTurn(1);
        foreach ([2, 3] as $ghost) {
            $this->assertState('playCard', seat: $ghost);
            $this->emptyHand($ghost);
            $this->endTurn($ghost);
        }
        $this->emptyHand(4);
        $this->endTurn(4);
        $this->assertSame(CARD_DEAD_MAN, $this->activeEvent());
        $this->emptyHand(1);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 2);
        $this->assertCount(4, $this->hand(2));
        $this->assertTrue($this->player(3, fn($player) => $player->isEliminated()));
    }

    public function testAGhostCannotDie(): void
    {
        $this->shootSeatTwoBeforeGhostTown();
        $this->event(CARD_GHOST_TOWN);
        [$bang] = $this->give(1, CARD_BANG);
        [$duel] = $this->stackDeck([CARD_DUEL, CARD_SALOON, CARD_STAGECOACH]);
        $this->endTurn(1);
        $this->play(2, $duel, target: 1);
        $this->react(1, $bang);

        $this->pass(2);

        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 0);
    }

    public function testAnEliminatedPlayerHasNoTurnWithoutGhostTown(): void
    {
        $this->shootSeatTwoBeforeGhostTown();
        $this->event(CARD_THIRST);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 3);
        $this->assertHand(2);
    }

    // ── Gold Rush ────────────────────────────────────────────────────────────

    public function testGoldRushPlaysCounterClockwise(): void
    {
        $this->table(CARD_GOLD_RUSH);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 4);
        $this->endTurn(4);
        $this->assertState('playCard', seat: 3);
    }

    public function testCardsStillGoClockwiseDuringGoldRush(): void
    {
        $this->table(CARD_GOLD_RUSH);
        [$store] = $this->give(1, CARD_GENERAL_STORE);
        $this->play(1, $store);
        foreach (range(1, 4) as $seat) {
            $this->assertState('selectCard', seat: $seat);
            $this->select($seat, $this->selection()[0]);
        }
        [$dynamite] = $this->inPlay(4, CARD_DYNAMITE);
        $this->stackDeck(['6H']);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 4);
        $this->assertSame([$dynamite], $this->cardsInPlay(1));
    }

    // ── The Hangover ─────────────────────────────────────────────────────────

    public function testHangoverStopsBartCassidyDrawing(): void
    {
        $this->shootDuringHangover(BART_CASSIDY);

        $this->assertHp(2, 3);
        $this->assertHand(2, CARD_SALOON);
    }

    public function testHangoverStopsElGringoDrawingFromTheAttacker(): void
    {
        $this->shootDuringHangover(EL_GRINGO);

        $this->assertHp(2, 2);
        $this->assertHand(2, CARD_SALOON);
        $this->assertHand(1, CARD_MISSED, CARD_STAGECOACH);
    }

    public function testHangoverStopsBlackJacksExtraCard(): void
    {
        $this->table(CARD_HANGOVER, second: BLACK_JACK);
        $this->stackDeck([CARD_GATLING, 'QH', CARD_SALOON]);

        $this->endTurn(1);

        $this->assertCount(2, $this->hand(2));
        $this->assertSame([], $this->cardsShownToEverybody());
    }

    #[DataProvider('charactersWhoChooseWhereToDrawFrom')]
    public function testHangoverMakesACharacterDrawFromTheDeck(int $character): void
    {
        $this->table(CARD_HANGOVER, second: $character);
        $this->discard(CARD_PANIC);
        $top = $this->stackDeck([CARD_GATLING, CARD_SALOON]);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertEqualsCanonicalizing($top, $this->hand(2));
    }

    public static function charactersWhoChooseWhereToDrawFrom(): array
    {
        return ['Jesse Jones' => [JESSE_JONES], 'Kit Carlson' => [KIT_CARLSON], 'Pedro Ramirez' => [PEDRO_RAMIREZ]];
    }

    public function testHangoverStopsCalamityJanetShootingWithAMissed(): void
    {
        $this->table(CARD_HANGOVER, first: CALAMITY_JANET);
        [$missed] = $this->give(1, CARD_MISSED);

        $this->assertNotOffered(1, $missed);
    }

    public function testHangoverStopsCalamityJanetDodgingWithABang(): void
    {
        $this->table(CARD_HANGOVER, second: CALAMITY_JANET);
        [$bang] = $this->give(1, CARD_BANG);
        [$held] = $this->give(2, CARD_BANG);
        $this->play(1, $bang, target: 2);

        $this->assertRefused(fn() => $this->react(2, $held), VisibleSystemException::class);

        $this->pass(2);
        $this->assertHp(2, 3);
    }

    public function testHangoverStopsJourdonnaisDrawing(): void
    {
        $this->table(CARD_HANGOVER, second: JOURDONNAIS);
        [$bang] = $this->give(1, CARD_BANG);
        $this->stackDeck(['6H']);

        $this->play(1, $bang, target: 2);

        $this->assertState('playCard', seat: 1);
        $this->assertHp(2, 3);
    }

    public function testHangoverGivesLuckyDukeOneCardToDraw(): void
    {
        $this->table(CARD_HANGOVER, second: LUCKY_DUKE);
        $this->inPlay(2, CARD_JAIL);
        $this->stackDeck(['2C', '6H']);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 3);
    }

    public function testHangoverLetsPaulRegretBeReached(): void
    {
        $this->table(CARD_HANGOVER, second: PAUL_REGRET);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertContains($this->playerId(2), $this->offeredTargets(1, $bang));
    }

    public function testHangoverShortensRoseDoolansReach(): void
    {
        $this->table(CARD_HANGOVER, first: ROSE_DOOLAN, second: WILLY_THE_KID);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertNotContains($this->playerId(3), $this->offeredTargets(1, $bang));
    }

    public function testHangoverStopsSidKetchumHealing(): void
    {
        $this->table(CARD_HANGOVER, first: SID_KETCHUM);
        $cards = $this->give(1, CARD_SALOON, CARD_STAGECOACH);
        $this->hp(1, 2);

        $this->assertRefused(fn() => $this->useAbility(1, ...$cards), VisibleSystemException::class);

        $this->assertHp(1, 2);
    }

    public function testHangoverLetsOneMissedStopSlabTheKiller(): void
    {
        $this->table(CARD_HANGOVER, first: SLAB_THE_KILLER);
        [$bang] = $this->give(1, CARD_BANG);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->play(1, $bang, target: 2);

        $this->react(2, $missed);

        $this->assertState('playCard', seat: 1);
        $this->assertHp(2, 4);
    }

    /** BGA report 228910 */
    public function testSuzyLafayetteDrawsBeforeTheRouletteThatEndsTheHangover(): void
    {
        $this->table(second: SUZY_LAFAYETTE, options: [OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC]);
        $this->event(CARD_HANGOVER);

        $this->reveal(CARD_RUSSIAN_ROULETTE, function (): void {
            $this->emptyHand(1);
            $this->emptyHand(2);
            $this->give(1, CARD_MISSED);
            $this->stackDeck([CARD_MISSED]);
        });

        $this->assertState('react', seat: 1);
        $this->assertHand(2, CARD_MISSED);
    }

    /** BGA report 158355 */
    public function testBartCassidyDrawsNothingForTheLifePointHighNoonKillsHimWith(): void
    {
        $this->table(CARD_HIGH_NOON, second: BART_CASSIDY);
        $cards = $this->give(2, CARD_SALOON);
        $this->hp(2, 1);

        $this->endTurn(1);

        $this->assertTrue($this->player(2, fn($player) => $player->isEliminated()));
        $this->assertCount(2, $this->hand(1));
        $this->assertContains($cards[0], $this->hand(1));
    }

    public function testBartCassidyStillDrawsWhenABeerSavesHimFromHighNoon(): void
    {
        $this->table(CARD_HIGH_NOON, second: BART_CASSIDY);
        [$beer] = $this->give(2, CARD_BEER);
        $this->hp(2, 1);
        $this->endTurn(1);
        $this->assertState('reactBeer', seat: 2);

        $this->react(2, $beer);

        $this->assertState('playCard', seat: 2);
        $this->assertCount(1 + 2, $this->hand(2));
    }

    public function testHangoverLeavesSuzyLafayetteWithNoCards(): void
    {
        $this->table(CARD_HANGOVER, first: SUZY_LAFAYETTE, second: WILLY_THE_KID);
        $this->emptyHand(1);
        [$saloon] = $this->give(1, CARD_SALOON);

        $this->play(1, $saloon);

        $this->assertHand(1);
    }

    public function testHangoverStopsVultureSamTakingCards(): void
    {
        $this->table(CARD_HANGOVER, second: VULTURE_SAM, first: WILLY_THE_KID);
        [$bang] = $this->give(1, CARD_BANG);
        [$saloon] = $this->give(4, CARD_SALOON);
        $this->hp(4, 1);
        $this->play(1, $bang, target: 4);

        $this->pass(4);

        $this->assertHand(2);
        $this->assertContains($saloon, $this->discardPile());
    }

    public function testHangoverGivesWillyTheKidOneBang(): void
    {
        $this->table(CARD_HANGOVER, first: WILLY_THE_KID, second: ROSE_DOOLAN);
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG);

        $this->play(1, $first, target: 2);

        $this->assertNotOffered(1, $second);
    }

    // ── The Reverend ─────────────────────────────────────────────────────────

    public function testNoBeerIsPlayedDuringTheReverend(): void
    {
        $this->table(CARD_REVEREND);
        [$beer] = $this->give(1, CARD_BEER);
        $this->hp(1, 2);

        $this->assertNotOffered(1, $beer);
    }

    public function testABeerDoesNotSaveALifeDuringTheReverend(): void
    {
        $this->table(CARD_REVEREND);
        [$bang] = $this->give(1, CARD_BANG);
        $this->give(2, CARD_BEER);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);

        $this->pass(2);

        $this->assertState('playCard', seat: 1);
        $this->assertHp(2, 0);
    }

    // ── The Sermon ───────────────────────────────────────────────────────────

    public function testNoBangIsPlayedDuringTheSermon(): void
    {
        $this->table(CARD_SERMON);
        [$bang] = $this->give(1, CARD_BANG);

        $this->assertNotOffered(1, $bang);
    }

    public function testAnotherPlayerAnswersIndiansWithABangDuringTheSermon(): void
    {
        $this->table(CARD_SERMON);
        [$indians] = $this->give(1, CARD_INDIANS);
        [$bang] = $this->give(2, CARD_BANG);
        $this->play(1, $indians);

        $this->react(2, $bang);

        $this->assertHp(2, 4);
    }

    public function testTheSheriffLosesADuelRatherThanUseABangDuringTheSermon(): void
    {
        $this->table(CARD_SERMON);
        [$duel, $mine] = $this->give(1, CARD_DUEL, CARD_BANG);
        [$theirs] = $this->give(2, CARD_BANG);
        $this->play(1, $duel, target: 2);

        $this->react(2, $theirs);

        $this->assertHp(1, 4);
        $this->assertContains($mine, $this->hand(1));
        $this->assertState('playCard', seat: 1);
        $this->assertLog('automatically loses in a Duel because of The Sermon');
    }

    public function testADyingSheriffMayDrinkABeerAfterLosingADuelInTheSermon(): void
    {
        $this->table(CARD_SERMON);
        [$duel, $beer] = $this->give(1, CARD_DUEL, CARD_BEER);
        [$theirs] = $this->give(2, CARD_BANG);
        $this->hp(1, 1);
        $this->play(1, $duel, target: 2);

        // A PHP warning fails the test: BGA can turn one into an error
        set_error_handler(static fn(int $level, string $message) => throw new \ErrorException($message), E_WARNING);
        try {
            $this->react(2, $theirs);
        } finally {
            restore_error_handler();
        }
        $this->assertState('reactBeer', seat: 1);
        $this->react(1, $beer);

        $this->assertHp(1, 1);
        $this->assertState('playCard', seat: 1);
    }

    // ── Shootout ─────────────────────────────────────────────────────────────

    public function testShootoutAllowsASecondBangAndNoThird(): void
    {
        $this->table(CARD_SHOOTOUT);
        [$first, $second, $third] = $this->give(1, CARD_BANG, CARD_BANG, CARD_BANG);

        $this->play(1, $first, target: 2);
        $this->play(1, $second, target: 2);

        $this->assertHp(2, 2);
        $this->assertNotOffered(1, $third);
    }

    // ── Thirst and Train Arrival ─────────────────────────────────────────────

    #[DataProvider('drawsUnderThirstAndTrainArrival')]
    public function testThirstAndTrainArrivalChangeHowManyCardsAreDrawn(int $event, int $character, int $cards): void
    {
        $this->table($event, second: $character);
        $this->stackDeck([CARD_GATLING, 'QH', CARD_SALOON, CARD_PANIC]);

        $this->endTurn(1);

        $this->assertCount($cards, $this->hand(2));
    }

    public static function drawsUnderThirstAndTrainArrival(): array
    {
        return [
            'Thirst' => [CARD_THIRST, ROSE_DOOLAN, 1],
            'Thirst, Black Jack has no second card' => [CARD_THIRST, BLACK_JACK, 1],
            'Train Arrival' => [CARD_TRAIN_ARRIVAL, ROSE_DOOLAN, 3],
            'Train Arrival, Black Jack shows a Heart' => [CARD_TRAIN_ARRIVAL, BLACK_JACK, 4],
        ];
    }

    // ── High Noon ────────────────────────────────────────────────────────────

    public function testHighNoonTakesALifePointAtTheStartOfATurn(): void
    {
        $this->table(CARD_HIGH_NOON);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 3);
        $this->assertHp(3, 4);
    }

    public function testHighNoonCanEliminate(): void
    {
        $this->table(CARD_HIGH_NOON);
        $this->hp(2, 1);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 3);
        $this->assertHp(2, 0);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(
        ?int $event = null,
        int $first = VULTURE_SAM,
        int $second = ROSE_DOOLAN,
        array $options = [],
    ): void {
        $third = BART_CASSIDY === $second ? SID_KETCHUM : BART_CASSIDY;
        $fourth = CALAMITY_JANET === $first || CALAMITY_JANET === $second ? SLAB_THE_KILLER : CALAMITY_JANET;
        $this->newGame(
            options: $options + [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY],
            characters: [1 => $first, 2 => $second, 3 => $third, 4 => $fourth],
        );
        if ($event !== null) {
            $this->event($event);
        }
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** The Sheriff has shot seat 2, who has nothing but a Saloon and lets the BANG! through. */
    private function shootDuringHangover(int $character): void
    {
        $this->table(CARD_HANGOVER, second: $character);
        [$bang] = $this->give(1, CARD_BANG, CARD_STAGECOACH);
        $this->give(2, CARD_SALOON);
        $this->play(1, $bang, target: 2);
        $this->pass(2);
    }

    private function shootSeatTwoBeforeGhostTown(): void
    {
        $this->table(options: [OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN]);
        [$bang] = $this->give(1, CARD_BANG);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->assertState('playCard', seat: 1);
        $this->emptyHand(1);
        $this->give(1, CARD_MISSED);
    }
}
