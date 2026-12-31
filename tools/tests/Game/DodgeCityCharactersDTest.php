<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Molly Stark (DC p.5). Seat 1 is the Sheriff, seats 2 and 3 Outlaws, seat 4 the Renegade.
 */
final class DodgeCityCharactersDTest extends TestCase
{
    use PlaysTheGame;

    public function testMollyStarkStartsWithFourLifePoints(): void
    {
        $this->table([2 => MOLLY_STARK]);

        $this->assertHp(2, 4);
    }

    // ── Cards that answer an attack ──────────────────────────────────────────

    #[DataProvider('answersFromTheHand')]
    public function testMollyStarkDrawsACardForOneSheUses(int $attack, int $answer, int $drawn): void
    {
        $this->table([2 => MOLLY_STARK]);
        [$id] = $this->give(2, $answer);
        $deck = $this->stackDeck([CARD_JAIL, CARD_SALOON, CARD_PANIC]);
        $this->attack($attack);

        $this->react(2, $id);

        $this->assertHp(2, 4);
        $this->assertEqualsCanonicalizing(array_slice($deck, 0, $drawn), $this->hand(2));
        $this->assertContains($id, $this->discardPile());
    }

    /** A Dodge draws a card of its own besides [H2] */
    public static function answersFromTheHand(): array
    {
        return [
            'Missed! to a BANG!' => [CARD_BANG, CARD_MISSED, 1],
            'Missed! to a Gatling' => [CARD_GATLING, CARD_MISSED, 1],
            'Missed! to a Punch' => [CARD_PUNCH, CARD_MISSED, 1],
            'BANG! to Indians!' => [CARD_INDIANS, CARD_BANG, 1],
            'Dodge to a BANG!' => [CARD_BANG, CARD_DODGE, 2],
        ];
    }

    public function testTheLogNamesHerAbility(): void
    {
        $this->table([2 => MOLLY_STARK]);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->attack(CARD_BANG);

        $this->react(2, $missed);

        $this->assertLog('draws a card from the deck (Molly Stark ability)');
    }

    #[DataProvider('cardsInPlayWithAMissed')]
    public function testACardInPlayDrawsHerNothing(int $card): void
    {
        $this->table([2 => MOLLY_STARK]);
        [$id] = $this->inPlay(2, $card);
        $this->stackDeck(['QH', CARD_JAIL]);
        $this->attack(CARD_BANG);

        $this->react(2, $id);

        $this->assertHp(2, 4);
        $this->assertSame([], $this->hand(2));
    }

    public static function cardsInPlayWithAMissed(): array
    {
        return ['Barrel' => [CARD_BARREL], 'Sombrero [H2]' => [CARD_SOMBRERO]];
    }

    public function testAHitDrawsHerNothing(): void
    {
        $this->table([2 => MOLLY_STARK]);
        $this->give(2, CARD_MISSED);
        $this->attack(CARD_BANG);

        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertHand(2, CARD_MISSED);
    }

    public function testNobodyElseDraws(): void
    {
        $this->table([3 => MOLLY_STARK]);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->attack(CARD_BANG);

        $this->react(2, $missed);

        $this->assertSame([], $this->hand(2));
        $this->assertSame([], $this->hand(3));
    }

    public function testMollyStarkHasNoAbilityDuringHangover(): void
    {
        $this->table([2 => MOLLY_STARK], CARD_HANGOVER);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->attack(CARD_BANG);

        $this->react(2, $missed);

        $this->assertSame([], $this->hand(2));
    }

    // ── Two Missed! against Slab the Killer ──────────────────────────────────

    #[DataProvider('waysToAnswerWithTwo')]
    public function testMollyStarkDrawsTwoCardsForTwoMissed(bool $isAtOnce): void
    {
        $this->table([1 => SLAB_THE_KILLER, 2 => MOLLY_STARK]);
        [$first, $second] = $this->give(2, CARD_MISSED, CARD_MISSED);
        $deck = $this->stackDeck([CARD_JAIL, CARD_SALOON]);
        $this->attack(CARD_BANG);

        if ($isAtOnce) {
            $this->react(2, $first, $second);
        } else {
            $this->react(2, $first);
            $this->react(2, $second);
        }

        $this->assertHp(2, 4);
        $this->assertEqualsCanonicalizing($deck, $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public static function waysToAnswerWithTwo(): array
    {
        return ['at once' => [true], 'one after the other' => [false]];
    }

    /** [H28] */
    public function testTheCardDrawnForTheFirstMissedCanBeTheSecond(): void
    {
        $this->table([1 => SLAB_THE_KILLER, 2 => MOLLY_STARK]);
        [$first] = $this->give(2, CARD_MISSED);
        [$second, $last] = $this->stackDeck([CARD_MISSED, CARD_JAIL]);
        $this->attack(CARD_BANG);

        $this->react(2, $first);
        $this->assertState('react', seat: 2);
        $this->react(2, $second);

        $this->assertHp(2, 4);
        $this->assertSame([$last], $this->hand(2));
    }

    // ── Duel ─────────────────────────────────────────────────────────────────

    #[DataProvider('losersOfADuel')]
    public function testMollyStarkDrawsForADuelOnceItIsOver(bool $doesMollyLose): void
    {
        $this->table([2 => MOLLY_STARK]);
        $sheriffs = $this->give(1, CARD_BANG, CARD_BANG);
        $mollys = $this->give(2, CARD_BANG, CARD_BANG);
        $deck = $this->stackDeck([CARD_JAIL, CARD_SALOON, CARD_PANIC]);
        $this->attack(CARD_DUEL);

        $this->react(2, $mollys[0]);
        $this->assertSame([$mollys[1]], $this->hand(2));
        $this->react(1, $sheriffs[0]);
        $this->react(2, $mollys[1]);
        $this->assertSame([], $this->hand(2));
        if ($doesMollyLose) {
            // Her hand is empty, so she passes by herself
            $this->react(1, $sheriffs[1]);
        } else {
            $this->pass(1);
        }

        $this->assertHp($doesMollyLose ? 2 : 1, $doesMollyLose ? 3 : 4);
        $this->assertEqualsCanonicalizing(array_slice($deck, 0, 2), $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public static function losersOfADuel(): array
    {
        return ['Molly loses it' => [true], 'the Sheriff loses it' => [false]];
    }

    /** [H28] */
    public function testMollyStarkIsEliminatedByADuelBeforeSheDraws(): void
    {
        $this->table([2 => MOLLY_STARK]);
        $this->hp(2, 1);
        [$sheriffs] = $this->give(1, CARD_BANG);
        [$mollys] = $this->give(2, CARD_BANG);
        $deck = $this->stackDeck([CARD_BEER, CARD_JAIL, CARD_SALOON, CARD_PANIC]);
        $this->attack(CARD_DUEL);
        $this->react(2, $mollys);

        $this->react(1, $sheriffs);

        $this->assertTrue($this->player(2, fn($player) => $player->isEliminated()));
        // The Sheriff's reward for an Outlaw comes from the top of the deck
        $this->assertSame([], array_diff(array_slice($deck, 0, 3), $this->hand(1)));
        $this->assertState('playCard', seat: 1);
    }

    public function testABeerAfterADuelDrawsACardToo(): void
    {
        $this->table([2 => MOLLY_STARK]);
        $this->hp(2, 1);
        [$sheriffs] = $this->give(1, CARD_BANG);
        [$bang, $beer] = $this->give(2, CARD_BANG, CARD_BEER);
        $deck = $this->stackDeck([CARD_JAIL, CARD_SALOON]);
        $this->attack(CARD_DUEL);
        $this->react(2, $bang);
        $this->react(1, $sheriffs);
        $this->pass(2);
        $this->assertState('reactBeer', seat: 2);
        $this->assertSame([$beer], $this->hand(2));

        $this->react(2, $beer);

        $this->assertHp(2, 1);
        $this->assertEqualsCanonicalizing($deck, $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public function testMollyStarkStillDrawsWhenTheOtherQuitsDuringADuel(): void
    {
        $this->table([2 => MOLLY_STARK]);
        $this->endTurn(1);
        $this->endTurn(2);
        $this->emptyHand(3);
        $this->emptyHand(2);
        [$duel] = $this->give(3, CARD_DUEL, CARD_BANG);
        [$bang] = $this->give(2, CARD_BANG);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->play(3, $duel, target: 2);
        $this->react(2, $bang);
        $this->assertState('react', seat: 3);

        $this->h->zombie($this->playerId(3));

        $this->assertSame([$top], $this->hand(2));
        $this->assertState('playCard', seat: 4);
    }

    // ── Her own turn ─────────────────────────────────────────────────────────

    public function testMollyStarkDrawsNothingInHerOwnTurn(): void
    {
        $this->table([1 => MOLLY_STARK]);
        $this->hp(1, 3);
        [$bang, $beer] = $this->give(1, CARD_BANG, CARD_BEER);

        $this->play(1, $bang, target: 2);
        $this->play(1, $beer);

        $this->assertHp(1, 4);
        $this->assertHand(1, CARD_MISSED);
    }

    public function testMollyStarkDrawsNothingInADuelOfHerOwn(): void
    {
        $this->table([1 => MOLLY_STARK]);
        [$sheriffs] = $this->give(1, CARD_BANG);
        [$answer] = $this->give(2, CARD_BANG);
        $this->attack(CARD_DUEL);
        $this->react(2, $answer);

        $this->react(1, $sheriffs);

        $this->assertHp(2, 3);
        $this->assertHand(1, CARD_MISSED);
    }

    // ── Beer ─────────────────────────────────────────────────────────────────

    public function testMollyStarkDrawsACardForTheBeerThatSavesHer(): void
    {
        $this->table([2 => MOLLY_STARK]);
        $this->hp(2, 1);
        [$beer] = $this->give(2, CARD_BEER);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->attack(CARD_BANG);
        $this->pass(2);

        $this->react(2, $beer);

        $this->assertHp(2, 1);
        $this->assertSame([$top], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    // ── Cards she doesn't use herself ────────────────────────────────────────

    #[DataProvider('cardsThatTakeOne')]
    public function testAForcedDiscardDrawsHerNothing(int $card, bool $needsAnother): void
    {
        $this->table([2 => MOLLY_STARK]);
        $this->give(2, CARD_MISSED);
        [$id] = $card === CARD_CAN_CAN ? $this->inPlay(1, $card) : $this->give(1, $card);
        $another = $needsAnother ? $this->give(1, CARD_JAIL)[0] : null;

        $this->play(1, $id, target: $needsAnother ? null : 2, another: $another);

        $this->assertSame([], $this->hand(2));
    }

    public static function cardsThatTakeOne(): array
    {
        return [
            'Cat Balou' => [CARD_CAT_BALOU, false],
            'Panic!' => [CARD_PANIC, false],
            'Can Can' => [CARD_CAN_CAN, false],
            'Brawl' => [CARD_BRAWL, true],
        ];
    }

    #[DataProvider('storeCards')]
    public function testACardFromTheGeneralStoreDrawsHerNothing(int $card): void
    {
        $this->table([2 => MOLLY_STARK]);
        [$store] = $this->give(1, CARD_GENERAL_STORE);
        [$first, $hers] = $this->stackDeck([CARD_JAIL, $card, CARD_SALOON, CARD_PANIC]);
        $this->play(1, $store);
        $this->select(1, $first);

        $this->select(2, $hers);

        $this->assertSame([$hers], $this->hand(2));
    }

    public static function storeCards(): array
    {
        return ['Missed!' => [CARD_MISSED], 'BANG!' => [CARD_BANG], 'Beer' => [CARD_BEER]];
    }

    // ── Russian Roulette, in the Sheriff's turn ──────────────────────────────

    public function testMollyStarkDrawsInTheRussianRoulette(): void
    {
        [, $mollys] = $this->roulette([CARD_MISSED], [CARD_MISSED]);
        [$top] = $this->stackDeck([CARD_JAIL]);

        $this->react(2, $mollys);

        $this->assertSame([$top], $this->hand(2));
    }

    public function testMollyStarkTheSheriffDrawsNothingInTheRussianRoulette(): void
    {
        [$sheriffs] = $this->roulette([CARD_MISSED, CARD_JAIL], [CARD_MISSED], mollysSeat: 1, isSheriffAsked: true);

        $this->react(1, $sheriffs);

        $this->assertHand(1, CARD_JAIL);
    }

    /** Two Beers are needed at 1 life point, and the first may draw the second [H28] */
    #[DataProvider('cardsDrawnForTheFirstBeer')]
    public function testTheCardDrawnForTheFirstBeerCanBeTheSecond(int $drawn, bool $isSaved): void
    {
        [, , $beer] = $this->roulette([CARD_MISSED], [CARD_MISSED, CARD_BEER], hp: 1);
        [$next] = $this->stackDeck([$drawn, CARD_JAIL, CARD_SALOON, CARD_PANIC]);
        $this->actAs(2, 'actPassEndRussianRoulette');
        $this->assertState('reactBeer', seat: 2);

        $this->react(2, $beer);

        $this->assertSame(!$isSaved, $this->player(2, fn($player) => $player->isEliminated()));
        if ($isSaved) {
            $this->assertState('reactBeer', seat: 2);
            $this->react(2, $next);
            $this->assertHp(2, 1);
        }
    }

    public static function cardsDrawnForTheFirstBeer(): array
    {
        return ['a Beer' => [CARD_BEER, true], 'another card' => [CARD_DUEL, false]];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(array $characters, ?int $event = null): void
    {
        $options = $event === null ? [] : [OPTION_EXPANSIONS => $event < CARD_RANCH ? OPTION_HIGH_NOON_ONLY : OPTION_FISTFUL_OF_CARDS_ONLY];
        $plain = [1 => WILLY_THE_KID, 2 => ROSE_DOOLAN, 3 => LUCKY_DUKE, 4 => CALAMITY_JANET];
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options, characters: $characters + $plain);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
        if ($event !== null && $event !== CARD_RUSSIAN_ROULETTE) {
            $this->event($event);
        }
    }

    /** Seat 1 plays the card, at seat 2 if it needs a target */
    private function attack(int $card): void
    {
        [$id] = $this->give(1, $card);
        $this->play(1, $id, target: in_array($card, [CARD_GATLING, CARD_INDIANS], true) ? null : 2);
    }

    /** With these hands and no others; seat 1 has answered already unless asked not to. Returns the ids, seat 1's first */
    private function roulette(array $sheriffs, array $seconds, int $mollysSeat = 2, bool $isSheriffAsked = false, int $hp = 4): array
    {
        $this->table([$mollysSeat => MOLLY_STARK], CARD_RUSSIAN_ROULETTE);
        $ids = [];
        $this->reveal(CARD_RUSSIAN_ROULETTE, function () use ($sheriffs, $seconds, $hp, &$ids): void {
            foreach (range(1, 4) as $seat) {
                $this->emptyHand($seat);
            }
            $ids = [...$this->give(1, ...$sheriffs), ...$this->give(2, ...$seconds)];
            $this->hp(2, $hp);
        });
        $this->assertState('react', seat: 1);
        if (!$isSheriffAsked) {
            $this->react(1, $ids[0]);
            $this->assertState('react', seat: 2);
        }

        return $ids;
    }
}
