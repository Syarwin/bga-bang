<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Dodge from the hand and Bible from play: a Missed!, then a card (DC p.3, Example 5; [H18]). And Missed! symbols of
 * different cards together against Slab the Killer. Seat 1 is the Sheriff and attacks seat 2.
 */
final class DodgeCityMissedTest extends TestCase
{
    use PlaysTheGame;

    // ── A Missed!, then a card ───────────────────────────────────────────────

    #[DataProvider('attacksTheyAnswer')]
    public function testItCancelsTheAttackAndDrawsACard(int $card, int $attack): void
    {
        $this->table();
        $id = $this->ready($card);
        [$held] = $this->give(2, CARD_BEER);
        [$next] = $this->stackDeck([CARD_JAIL]);
        $this->attack($attack);

        $this->react(2, $id);

        $this->assertHp(2, 4);
        $this->assertEqualsCanonicalizing([$held, $next], $this->hand(2));
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertContains($id, $this->discardPile());
        $this->assertSame([], $this->cardsShownToEverybody());
        $this->assertState('playCard', seat: 1);
    }

    public static function attacksTheyAnswer(): array
    {
        $cases = [];
        foreach (self::both() as $name => [$card]) {
            $cases["{$name} and a BANG!"] = [$card, CARD_BANG];
            $cases["{$name} and a Punch"] = [$card, CARD_PUNCH];
        }

        return $cases;
    }

    #[DataProvider('both')]
    public function testItDrawsBeforeTheNextPlayerIsAttacked(int $card): void
    {
        $this->table();
        $id = $this->ready($card);
        $this->give(3, CARD_MISSED);
        [$next] = $this->stackDeck([CARD_JAIL]);
        $this->attack(CARD_GATLING);

        $this->react(2, $id);

        $this->assertSame([$next], $this->hand(2));
        $this->assertState('react', seat: 3);
    }

    #[DataProvider('attacksTheyDoNotAnswer')]
    public function testItDoesNotAnswer(int $card, int $attack): void
    {
        $this->table();
        $id = $this->ready($card);
        $this->give(2, CARD_BANG);
        $this->attack($attack);

        $this->assertRefused(fn() => $this->react(2, $id));
    }

    public static function attacksTheyDoNotAnswer(): array
    {
        $cases = [];
        foreach (self::both() as $name => [$card]) {
            $cases["{$name} and a Duel"] = [$card, CARD_DUEL];
            $cases["{$name} and Indians!"] = [$card, CARD_INDIANS];
        }

        return $cases;
    }

    public function testNeitherIsUsedInItsOwnersTurn(): void
    {
        $this->table();
        [$dodge] = $this->give(1, CARD_DODGE);
        [$bible] = $this->inPlay(1, CARD_BIBLE);

        $this->assertNotOffered(1, $dodge);
        $this->assertNotOffered(1, $bible);
    }

    public function testBibleWaitsForTheNextTurn(): void
    {
        $this->table();
        [$bible] = $this->give(1, CARD_BIBLE);

        $this->play(1, $bible);

        $this->assertSame([$bible], $this->cardsInPlay(1));
        $this->assertSame([], $this->player(1, fn($player) => $player->getUsableGreenCards()->getIds()));
    }

    public function testADodgeChosenFromTheGeneralStoreDrawsNothing(): void
    {
        $this->table();
        [$store] = $this->give(1, CARD_GENERAL_STORE);
        [$dodge] = $this->stackDeck([CARD_DODGE, CARD_JAIL, CARD_BEER, CARD_DUEL]);
        $held = $this->hand(1);

        $this->play(1, $store);
        $this->select(1, $dodge);

        $this->assertEqualsCanonicalizing([...array_diff($held, [$store]), $dodge], $this->hand(1));
    }

    /** The card completes its effects before the characters' abilities [H18] */
    public function testSuzyLafayetteDrawsOnlyOneCardForHerLastDodge(): void
    {
        $this->table(second: SUZY_LAFAYETTE);
        $dodge = $this->ready(CARD_DODGE);
        [$next] = $this->stackDeck([CARD_JAIL, CARD_DUEL]);
        $this->attack(CARD_BANG);

        $this->react(2, $dodge);

        $this->assertSame([$next], $this->hand(2));
    }

    public static function both(): array
    {
        return ['Dodge' => [CARD_DODGE], 'Bible' => [CARD_BIBLE]];
    }

    // ── Two Missed! against Slab the Killer ──────────────────────────────────

    /**
     * @param list<int> $answers
     * @param int       $drawn   how many cards they bring
     */
    #[DataProvider('pairs')]
    public function testTwoDifferentCardsStopSlabTheKiller(array $answers, int $drawn, bool $isAtOnce): void
    {
        $this->table(first: SLAB_THE_KILLER);
        $ids = array_map($this->ready(...), $answers);
        $next = $this->stackDeck([CARD_JAIL, CARD_DUEL]);
        $this->attack(CARD_BANG);

        if ($isAtOnce) {
            $this->react(2, ...$ids);
        } else {
            $this->react(2, $ids[0]);
            $this->assertState('react', seat: 2);
            $this->react(2, $ids[1]);
        }

        $this->assertHp(2, 4);
        $this->assertEqualsCanonicalizing(array_slice($next, 0, $drawn), $this->hand(2));
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertState('playCard', seat: 1);
    }

    public static function pairs(): array
    {
        $cases = [];
        foreach (['at once' => true, 'one by one' => false] as $way => $isAtOnce) {
            $cases["Dodge and Missed!, {$way}"] = [[CARD_DODGE, CARD_MISSED], 1, $isAtOnce];
            $cases["Missed! and Dodge, {$way}"] = [[CARD_MISSED, CARD_DODGE], 1, $isAtOnce];
            $cases["Dodge and Sombrero, {$way}"] = [[CARD_DODGE, CARD_SOMBRERO], 1, $isAtOnce];
            $cases["Bible and Missed!, {$way}"] = [[CARD_BIBLE, CARD_MISSED], 1, $isAtOnce];
            $cases["Bible and Iron Plate, {$way}"] = [[CARD_BIBLE, CARD_IRON_PLATE], 1, $isAtOnce];
            $cases["Dodge and Bible, {$way}"] = [[CARD_DODGE, CARD_BIBLE], 2, $isAtOnce];
        }

        return $cases;
    }

    #[DataProvider('both')]
    public function testOneOfThemDrawsButDoesNotStopSlabTheKiller(int $card): void
    {
        $this->table(first: SLAB_THE_KILLER);
        $id = $this->ready($card);
        [$next] = $this->stackDeck([CARD_JAIL]);
        $this->attack(CARD_BANG);

        $this->react(2, $id);
        $this->assertSame([$next], $this->hand(2));
        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('both')]
    public function testTheCardDrawnCanBeTheSecondMissed(int $card): void
    {
        $this->table(first: SLAB_THE_KILLER);
        $id = $this->ready($card);
        [$drawn] = $this->stackDeck([CARD_MISSED]);
        $this->attack(CARD_BANG);

        $this->react(2, $id);
        $this->react(2, $drawn);

        $this->assertHp(2, 4);
        $this->assertSame([], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public function testASuccessfulBarrelLeavesOneMissedToPlay(): void
    {
        $this->table(first: SLAB_THE_KILLER);
        [$barrel, $sombrero] = $this->inPlay(2, CARD_BARREL, CARD_SOMBRERO);
        $dodge = $this->ready(CARD_DODGE);
        [, $next] = $this->stackDeck(['9H', CARD_JAIL]);
        $this->attack(CARD_BANG);

        $this->react(2, $barrel);
        $this->react(2, $dodge);

        $this->assertHp(2, 4);
        $this->assertSame([$next], $this->hand(2));
        $this->assertEqualsCanonicalizing([$barrel, $sombrero], $this->cardsInPlay(2));
        $this->assertState('playCard', seat: 1);
    }

    public function testAFailedBarrelLeavesTwoMissedToPlay(): void
    {
        $this->table(first: SLAB_THE_KILLER);
        [$barrel, $sombrero] = $this->inPlay(2, CARD_BARREL, CARD_SOMBRERO);
        $dodge = $this->ready(CARD_DODGE);
        [, $next] = $this->stackDeck(['9S', CARD_JAIL]);
        $this->attack(CARD_BANG);

        $this->react(2, $barrel);
        $this->react(2, $dodge, $sombrero);

        $this->assertHp(2, 4);
        $this->assertSame([$next], $this->hand(2));
        $this->assertSame([$barrel], $this->cardsInPlay(2));
        $this->assertState('playCard', seat: 1);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(int $first = VULTURE_SAM, int $second = WILLY_THE_KID): void
    {
        $this->newGame(options: [OPTION_DODGE_CITY => 1], characters: [
            1 => $first, 2 => $second, 3 => LUCKY_DUKE, 4 => CALAMITY_JANET,
        ]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** Seat 2 can answer with it: a green card lies in front of them since an earlier turn. */
    private function ready(int $card): int
    {
        $isGreen = in_array($card, [CARD_BIBLE, CARD_SOMBRERO, CARD_IRON_PLATE], true);

        return ($isGreen ? $this->inPlay(2, $card) : $this->give(2, $card))[0];
    }

    private function attack(int $card): void
    {
        [$id] = $this->give(1, $card);
        $this->play(1, $id, target: in_array($card, [CARD_GATLING, CARD_INDIANS], true) ? null : 2);
    }
}
