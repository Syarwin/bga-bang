<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\UserException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Rag Time and Conestoga take a card from any player, Can Can discards one (DC p.2, FAQ Q11). Seat 1 plays them: Rag Time from
 * the hand together with a Jail, the green ones from in front of them.
 */
final class DodgeCityTakeCardTest extends TestCase
{
    use PlaysTheGame;

    // ── All three ────────────────────────────────────────────────────────────

    #[DataProvider('cards')]
    public function testACardFromAHandAtAnyDistance(int $card): void
    {
        $this->table();
        $this->inPlay(3, CARD_MUSTANG, CARD_HIDEOUT);
        [$beer] = $this->give(3, CARD_BEER);
        [$id, $another] = $this->ready($card);

        $this->play(1, $id, target: $this->seatOffered($id, 3), another: $another);

        $this->assertSame([], $this->hand(3));
        $this->assertWent($beer, $card);
        $this->assertSpent($id, $another);
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('cards')]
    public function testAChosenCardInPlayAtAnyDistance(int $card): void
    {
        $this->table();
        [$mustang, $hideout] = $this->inPlay(3, CARD_MUSTANG, CARD_HIDEOUT);
        [$beer] = $this->give(3, CARD_BEER);
        [$id, $another] = $this->ready($card);

        $this->play(1, $id, targetCard: $hideout, another: $another);

        $this->assertSame([$mustang], $this->cardsInPlay(3));
        $this->assertSame([$beer], $this->hand(3));
        $this->assertWent($hideout, $card);
        $this->assertSpent($id, $another);
        $verb = $card === CARD_RAG_TIME ? 'plays' : 'uses';
        $this->assertLog("{$verb} {$this->dataName()} and chooses {$this->nameOf(3)}'s card Hideout as a target");
    }

    #[DataProvider('cards')]
    public function testAnUnseenCardIsNotNamedToTheTable(int $card): void
    {
        $this->table();
        [$beer] = $this->give(3, CARD_BEER);
        [$id, $another] = $this->ready($card);

        $this->play(1, $id, target: 3, another: $another);

        $this->assertNotContains($beer, $this->cardsShownToEverybody());
    }

    /** "Any player": as Cat Balou does */
    #[DataProvider('cards')]
    public function testOnesOwnCardInPlay(int $card): void
    {
        $this->table();
        [$barrel] = $this->inPlay(1, CARD_BARREL);
        [$id, $another] = $this->ready($card);

        $this->play(1, $id, targetCard: $barrel, another: $another);

        $this->assertSame([], $this->cardsInPlay(1));
        $this->assertWent($barrel, $card);
    }

    #[DataProvider('cards')]
    public function testOnlyPlayersWithACardLeftAreOffered(int $card): void
    {
        $this->table();
        $this->emptyHand(1);
        $this->inPlay(2, CARD_SCOPE);
        $this->give(3, CARD_BEER);
        [$id, $another] = $this->ready($card);

        $this->assertEqualsCanonicalizing([$this->playerId(2), $this->playerId(3)], $this->offeredTargets(1, $id));
        $this->assertRefused(fn() => $this->play(1, $id, target: 1, another: $another));
        $this->assertRefused(fn() => $this->play(1, $id, target: 4, another: $another));
        $this->assertRefused(fn() => $this->play(1, $id, target: 2, another: $another), UserException::class);
        $this->assertRefused(fn() => $this->play(1, $id, another: $another));
    }

    #[DataProvider('cards')]
    public function testItIsNotOfferedWhenNobodyHasACard(int $card): void
    {
        $this->table();
        $this->emptyHand(1);
        [$id] = $this->ready($card);

        $this->assertNotOffered(1, $id);
    }

    #[DataProvider('cards')]
    public function testSuzyLafayetteDrawsWhenHerLastCardIsTaken(int $card): void
    {
        $this->table(second: SUZY_LAFAYETTE);
        [$beer] = $this->give(2, CARD_BEER);
        [$id, $another] = $this->ready($card);
        [$next] = $this->stackDeck([CARD_BANG]);

        $this->play(1, $id, target: 2, another: $another);

        $this->assertWent($beer, $card);
        $this->assertSame([$next], $this->hand(2));
    }

    public static function cards(): array
    {
        return ['Rag Time' => [CARD_RAG_TIME], 'Conestoga' => [CARD_CONESTOGA], 'Can Can' => [CARD_CAN_CAN]];
    }

    // ── Rag Time ─────────────────────────────────────────────────────────────

    public function testRagTimeNeedsAnotherCard(): void
    {
        $this->table();
        $this->emptyHand(1);
        $this->give(2, CARD_BEER);
        [$ragTime] = $this->give(1, CARD_RAG_TIME);
        $this->assertNotOffered(1, $ragTime);
        [$jail] = $this->give(1, CARD_JAIL);

        $this->assertSame([$jail], $this->options(1)[$ragTime]['additional_cards']);
        $this->assertRefused(fn() => $this->play(1, $ragTime, target: 2));
    }

    public function testRagTimeWithTheLastTwoCardsBringsOneBeforeSuzyLafayetteDraws(): void
    {
        $this->table(first: SUZY_LAFAYETTE);
        $this->emptyHand(1);
        [$beer] = $this->give(2, CARD_BEER);
        [$ragTime, $jail] = $this->ready(CARD_RAG_TIME);

        $this->play(1, $ragTime, target: 2, another: $jail);

        $this->assertSame([$beer], $this->hand(1));
    }

    // ── Conestoga and Can Can ────────────────────────────────────────────────

    #[DataProvider('greenCards')]
    public function testAGreenCardWaitsATurn(int $card): void
    {
        $this->table();
        $this->give(3, CARD_BEER);
        [$id] = $this->give(1, $card);
        $this->play(1, $id);

        $this->assertNotOffered(1, $id);
        $this->assertRefused(fn() => $this->play(1, $id, target: 3));
    }

    #[DataProvider('greenCards')]
    public function testAGreenCardIsNotItsOwnTarget(int $card): void
    {
        $this->table();
        [$id] = $this->ready($card);

        $this->assertRefused(fn() => $this->play(1, $id, targetCard: $id));

        $this->assertSame([$id], $this->cardsInPlay(1));
    }

    #[DataProvider('greenCards')]
    public function testATurnWithAnEmptyHandEndsWhenThereIsNothingToTake(int $card): void
    {
        $this->table();
        $this->emptyHand(1);
        [$id] = $this->ready($card);
        [$beer] = $this->give(1, CARD_BEER);
        $this->play(1, $beer);

        $this->assertSame([$id], $this->cardsInPlay(1));
        $this->assertState('playCard', seat: 2);
    }

    public static function greenCards(): array
    {
        return ['Conestoga' => [CARD_CONESTOGA], 'Can Can' => [CARD_CAN_CAN]];
    }

    /** DC p.2: a green card taken goes to the hand, is played again and waits */
    #[DataProvider('takers')]
    public function testATakenGreenCardIsPlayedAgainAndWaits(int $card): void
    {
        $this->table();
        [$canteen] = $this->inPlay(2, CARD_CANTEEN);
        $this->hp(1, 3);
        [$id, $another] = $this->ready($card);

        $this->play(1, $id, targetCard: $canteen, another: $another);
        $this->play(1, $canteen);

        $this->assertSame([$canteen], $this->cardsInPlay(1));
        $this->assertHp(1, 3);
        $this->assertNotOffered(1, $canteen);
        $this->assertRefused(fn() => $this->play(1, $canteen));
    }

    public static function takers(): array
    {
        return ['Rag Time' => [CARD_RAG_TIME], 'Conestoga' => [CARD_CONESTOGA]];
    }

    // ── Law Of The West ──────────────────────────────────────────────────────

    public function testAHighlightedRagTimeWithNobodyToTakeFromDoesNotHoldTheTurn(): void
    {
        $this->table(options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY]);
        $this->event(CARD_LAW_OF_THE_WEST);
        $this->emptyHand(1);
        [$missed, $ragTime] = $this->stackDeck([CARD_MISSED, CARD_RAG_TIME]);
        $this->endTurn(1);
        $this->assertSame([$missed, $ragTime], $this->hand(2));

        $this->endTurn(2);

        $this->assertState('playCard', seat: 3);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself.
     *
     * @param array<int, int> $options
     */
    private function table(int $first = VULTURE_SAM, int $second = WILLY_THE_KID, array $options = []): void
    {
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options, characters: [
            1 => $first, 2 => $second, 3 => LUCKY_DUKE, 4 => CALAMITY_JANET,
        ]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** @return array{int, ?int} the card, ready to be played, and the one discarded with it */
    private function ready(int $card): array
    {
        return $card === CARD_RAG_TIME ? $this->give(1, $card, CARD_JAIL) : [$this->inPlay(1, $card)[0], null];
    }

    private function seatOffered(int $id, int $seat): int
    {
        $this->assertContains($this->playerId($seat), $this->offeredTargets(1, $id));

        return $seat;
    }

    private function nameOf(int $seat): string
    {
        return $this->player($seat, fn($player) => $player->getName());
    }

    private function assertWent(int $taken, int $card): void
    {
        $this->assertContains($taken, $card === CARD_CAN_CAN ? $this->discardPile() : $this->hand(1));
    }

    private function assertSpent(int $id, ?int $another): void
    {
        $this->assertContains($id, $this->discardPile());
        $this->assertNotContains($id, $this->cardsInPlay(1));
        if ($another !== null) {
            $this->assertContains($another, $this->discardPile());
        }
    }
}
