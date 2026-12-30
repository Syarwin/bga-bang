<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cards with a BANG! symbol that are not BANG! cards: Punch, and the green Knife, Derringer, Pepperbox, Buffalo Rifle and
 * Howitzer (DC p.2-3; publisher's FAQ Q02 and Q04, doc/rules/DODGE_CITY.md). Seat 1 is the Sheriff. At a table of four the
 * distance from seat 1 to seat 3 is 2, to seats 2 and 4 it is 1.
 */
final class DodgeCityBangSymbolTest extends TestCase
{
    use PlaysTheGame;

    // ── Whom they reach ──────────────────────────────────────────────────────

    /** @param list<int> $seats */
    #[DataProvider('reach')]
    public function testItReaches(int $card, array $seats, int ...$equipment): void
    {
        $this->table();
        $this->inPlay(1, ...$equipment);
        $id = $this->ready($card);

        $this->assertEqualsCanonicalizing(array_map($this->playerId(...), $seats), $this->offeredTargets(1, $id));
    }

    public static function reach(): array
    {
        $cases = [];
        foreach (['Punch' => CARD_PUNCH, 'Knife' => CARD_KNIFE, 'Derringer' => CARD_DERRINGER] as $name => $card) {
            $cases["{$name}: distance 1"] = [$card, [2, 4]];
            $cases["{$name}: a weapon doesn't help"] = [$card, [2, 4], CARD_WINCHESTER];
            $cases["{$name}: Binocular does"] = [$card, [2, 3, 4], CARD_BINOCULAR];
        }

        return $cases + [
            'Pepperbox: without a weapon' => [CARD_PEPPERBOX, [2, 4]],
            'Pepperbox: with a weapon' => [CARD_PEPPERBOX, [2, 3, 4], CARD_SCHOFIELD],
            'Buffalo Rifle: any distance' => [CARD_BUFFALO_RIFLE, [2, 3, 4]],
        ];
    }

    public function testBuffaloRifleReachesBehindMustangAndHideout(): void
    {
        $this->table();
        $this->inPlay(3, CARD_MUSTANG, CARD_HIDEOUT);
        $rifle = $this->ready(CARD_BUFFALO_RIFLE);

        $this->play(1, $rifle, target: 3);

        $this->assertHp(3, 3);
    }

    #[DataProvider('atOnePlayer')]
    public function testAPlayerOutOfReachOrTheShooterIsRefused(int $card): void
    {
        $this->table();
        $this->inPlay(3, CARD_MUSTANG);
        $id = $this->ready($card);

        $this->assertRefused(fn() => $this->play(1, $id, target: 1));
        if ($card !== CARD_BUFFALO_RIFLE) {
            $this->assertRefused(fn() => $this->play(1, $id, target: 3));
        }
        $this->assertRefused(fn() => $this->play(1, $id));

        $this->assertNotContains($id, $this->discardPile());
    }

    #[DataProvider('atDistanceOne')]
    public function testItIsNotOfferedWithNobodyInReach(int $card): void
    {
        $this->table();
        $this->inPlay(2, CARD_MUSTANG);
        $this->inPlay(4, CARD_HIDEOUT);

        $this->assertNotOffered(1, $this->ready($card));
    }

    // ── The attack ───────────────────────────────────────────────────────────

    #[DataProvider('atOnePlayer')]
    public function testItTakesALifePoint(int $card): void
    {
        $this->table();
        $id = $this->ready($card);

        $this->play(1, $id, target: 2);

        $this->assertLog(($card === CARD_PUNCH ? 'plays' : 'uses') . " {$this->dataName()} and chooses");
        $this->assertHp(2, 3);
        $this->assertHp(4, 4);
        $this->assertContains($id, $this->discardPile());
        $this->assertSame([], $this->cardsInPlay(1));
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('answers')]
    public function testItIsCancelledByAnyMissedSymbol(int $card, int $answer, bool $isInPlay): void
    {
        $this->table();
        [$missed] = $isInPlay ? $this->inPlay(2, $answer) : $this->give(2, $answer);
        $this->play(1, $this->ready($card), target: 2);
        $this->assertState('react', seat: 2);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
        $this->assertContains($missed, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    public static function answers(): array
    {
        $cases = [];
        foreach (self::atOnePlayer() as $name => [$card]) {
            $cases["{$name} and a Missed!"] = [$card, CARD_MISSED, false];
            $cases["{$name} and a Sombrero"] = [$card, CARD_SOMBRERO, true];
        }

        return $cases;
    }

    /** FAQ Q02 */
    #[DataProvider('atOnePlayer')]
    public function testABarrelWorksAgainstIt(int $card): void
    {
        $this->table();
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $id = $this->ready($card);
        $this->stackDeck(['9H']);
        $this->play(1, $id, target: 2);

        $this->react(2, $barrel);

        $this->assertHp(2, 4);
        $this->assertSame([$barrel], $this->cardsInPlay(2));
        $this->assertState('playCard', seat: 1);
    }

    /** FAQ Q04 */
    #[DataProvider('atOnePlayer')]
    public function testOneMissedIsEnoughForSlabTheKiller(int $card): void
    {
        $this->table(first: SLAB_THE_KILLER);
        [$missed, $kept] = $this->give(2, CARD_MISSED, CARD_MISSED);
        $this->play(1, $this->ready($card), target: 2);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
        $this->assertSame([$kept], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public static function atOnePlayer(): array
    {
        return self::atDistanceOne() + [
            'Pepperbox' => [CARD_PEPPERBOX],
            'Buffalo Rifle' => [CARD_BUFFALO_RIFLE],
        ];
    }

    public static function atDistanceOne(): array
    {
        return [
            'Punch' => [CARD_PUNCH],
            'Knife' => [CARD_KNIFE],
            'Derringer' => [CARD_DERRINGER],
        ];
    }

    // ── Howitzer ─────────────────────────────────────────────────────────────

    public function testHowitzerAttacksAllOthersFromTheLeftOn(): void
    {
        $this->table();
        [$second] = $this->give(2, CARD_MISSED);
        [$third] = $this->give(3, CARD_MISSED);
        $this->give(4, CARD_MISSED);
        $howitzer = $this->ready(CARD_HOWITZER);

        $this->play(1, $howitzer);
        $this->assertState('react', seat: 2);
        $this->react(2, $second);
        $this->assertState('react', seat: 3);
        $this->react(3, $third);
        $this->assertState('react', seat: 4);
        $this->pass(4);

        $this->assertHp(1, 5);
        $this->assertHp(2, 4);
        $this->assertHp(3, 4);
        $this->assertHp(4, 3);
        $this->assertContains($howitzer, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    // ── Derringer ────────────────────────────────────────────────────────────

    /** The designer's card list: "Un BANG! a distanza 1, poi pesca una carta" [H18] */
    #[DataProvider('isAnswered')]
    public function testDerringerDrawsACardOnceTheAttackIsAnswered(bool $isAnswered): void
    {
        $this->table();
        [$missed] = $this->give(2, CARD_MISSED);
        $derringer = $this->ready(CARD_DERRINGER);
        $held = $this->hand(1);
        [$next] = $this->stackDeck([CARD_BEER]);

        $this->play(1, $derringer, target: 2);
        $this->assertState('react', seat: 2);
        $this->assertSame($held, $this->hand(1));
        $isAnswered ? $this->react(2, $missed) : $this->pass(2);

        $this->assertHp(2, $isAnswered ? 4 : 3);
        $this->assertEqualsCanonicalizing([...$held, $next], $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    public static function isAnswered(): array
    {
        return ['cancelled' => [true], 'hit' => [false]];
    }

    /** The card completes its effects before the characters' abilities */
    public function testElGringoTakesTheCardDerringerDrew(): void
    {
        $this->table(second: EL_GRINGO);
        $derringer = $this->ready(CARD_DERRINGER);
        $this->emptyHand(1);
        [$next] = $this->stackDeck([CARD_BEER]);

        $this->play(1, $derringer, target: 2);

        $this->assertHp(2, 2);
        $this->assertContains($next, $this->hand(2));
        $this->assertSame([], $this->hand(1));
        $this->assertState('playCard', seat: 2);
    }

    public function testDerringerDrawsWhenItKills(): void
    {
        $this->table();
        $this->hp(2, 1);
        $derringer = $this->ready(CARD_DERRINGER);
        $this->emptyHand(1);
        [$next] = $this->stackDeck([CARD_JAIL]);

        $this->play(1, $derringer, target: 2);

        $this->assertContains($next, $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    public function testDerringerDrawnCardKeepsTheTurnGoing(): void
    {
        $this->table();
        $derringer = $this->ready(CARD_DERRINGER);
        $this->emptyHand(1);
        [$next] = $this->stackDeck([CARD_BEER]);

        $this->play(1, $derringer, target: 2);

        $this->assertSame([$next], $this->hand(1));
        $this->assertState('playCard', seat: 1);
    }

    // ── Not a BANG! card ─────────────────────────────────────────────────────

    /** DC p.3 */
    public function testAnyNumberOfThemGoesWithOneBang(): void
    {
        $this->table();
        [$knife, $pepperbox, $rifle] = $this->inPlay(1, CARD_KNIFE, CARD_PEPPERBOX, CARD_BUFFALO_RIFLE);
        [$punch, $bang, $second] = $this->give(1, CARD_PUNCH, CARD_BANG, CARD_BANG);

        $this->play(1, $punch, target: 2);
        $this->play(1, $knife, target: 4);
        $this->play(1, $bang, target: 2);
        $this->play(1, $pepperbox, target: 4);
        $this->play(1, $rifle, target: 3);

        $this->assertHp(2, 2);
        $this->assertHp(4, 2);
        $this->assertHp(3, 3);
        $this->assertNotOffered(1, $second);
    }

    #[DataProvider('attacksABangAnswers')]
    public function testAPunchDoesNotAnswer(int $attack, ?int $target): void
    {
        $this->table();
        [$punch] = $this->give(2, CARD_PUNCH, CARD_BANG);
        [$id] = $this->give(1, $attack);
        $this->play(1, $id, target: $target);

        $this->assertRefused(fn() => $this->react(2, $punch));

        $this->assertContains($punch, $this->hand(2));
    }

    public static function attacksABangAnswers(): array
    {
        return ['a Duel' => [CARD_DUEL, 2], 'Indians!' => [CARD_INDIANS, null]];
    }

    // ── As green cards ───────────────────────────────────────────────────────

    #[DataProvider('green')]
    public function testItIsPutInPlayFirstAndWaits(int $card): void
    {
        $this->table();
        [$id] = $this->give(1, $card);

        $this->play(1, $id);

        $this->assertSame([$id], $this->cardsInPlay(1));
        $this->assertNotOffered(1, $id);
        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    public static function green(): array
    {
        return [
            'Knife' => [CARD_KNIFE],
            'Derringer' => [CARD_DERRINGER],
            'Pepperbox' => [CARD_PEPPERBOX],
            'Buffalo Rifle' => [CARD_BUFFALO_RIFLE],
            'Howitzer' => [CARD_HOWITZER],
        ];
    }

    #[DataProvider('knifeWithAnEmptyHand')]
    public function testAnEmptyHandEndsTheTurnUnlessTheKnifeReachesSomebody(bool $isSomebodyInReach, int $seat): void
    {
        $this->table();
        $this->inPlay(2, CARD_MUSTANG);
        if (!$isSomebodyInReach) {
            $this->inPlay(4, CARD_HIDEOUT);
        }
        $this->ready(CARD_KNIFE);
        $this->emptyHand(1);
        [$beer] = $this->give(1, CARD_BEER);

        $this->play(1, $beer);

        $this->assertState('playCard', seat: $seat);
    }

    public static function knifeWithAnEmptyHand(): array
    {
        return ['somebody in reach' => [true, 1], 'nobody in reach' => [false, 2]];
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

    /** Seat 1 can attack with it now: a green card lies in front of them since an earlier turn. */
    private function ready(int $card): int
    {
        return ($card === CARD_PUNCH ? $this->give(1, $card) : $this->inPlay(1, $card))[0];
    }
}
