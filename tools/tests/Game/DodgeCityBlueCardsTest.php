<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Binocular, Hideout and the second Dynamite (DC p.3; publisher's FAQ Q05 and Q06, doc/rules/DODGE_CITY.md). At a table
 * of four the distance from seat 1 to seat 3 is 2, to seats 2 and 4 it is 1; of seven, seat 4 is at distance 3.
 */
final class DodgeCityBlueCardsTest extends TestCase
{
    use PlaysTheGame;

    // ── Binocular and Hideout ────────────────────────────────────────────────

    public function testBinocularBringsTheOthersOneCloser(): void
    {
        $this->table();
        [$binocular, $bang] = $this->give(1, CARD_BINOCULAR, CARD_BANG);
        $this->assertNotContains($this->playerId(3), $this->offeredTargets(1, $bang));

        $this->play(1, $binocular);

        $this->assertSame([$binocular], $this->cardsInPlay(1));
        $this->assertContains($this->playerId(3), $this->offeredTargets(1, $bang));
        $this->assertSame(1, $this->distance(1, 3));
        $this->assertSame(2, $this->distance(3, 1));
    }

    public function testHideoutTakesItsOwnerOneFurtherFromTheOthers(): void
    {
        $this->table();
        [$hideout] = $this->give(1, CARD_HIDEOUT);

        $this->play(1, $hideout);

        $this->assertSame([$hideout], $this->cardsInPlay(1));
        $this->assertSame(2, $this->distance(2, 1));
        $this->assertSame(1, $this->distance(1, 2));
    }

    public function testBinocularAddsUpWithScope(): void
    {
        $this->table(7);
        $this->assertSame(3, $this->distance(1, 4));
        [$scope, $binocular, $bang] = $this->give(1, CARD_SCOPE, CARD_BINOCULAR, CARD_BANG);

        $this->play(1, $scope);
        $this->play(1, $binocular);

        $this->assertEqualsCanonicalizing([$scope, $binocular], $this->cardsInPlay(1));
        $this->assertSame(1, $this->distance(1, 4));
        $this->assertContains($this->playerId(4), $this->offeredTargets(1, $bang));
    }

    public function testHideoutAddsUpWithMustang(): void
    {
        $this->table();
        [$mustang, $hideout] = $this->give(1, CARD_MUSTANG, CARD_HIDEOUT);

        $this->play(1, $mustang);
        $this->play(1, $hideout);

        $this->assertEqualsCanonicalizing([$mustang, $hideout], $this->cardsInPlay(1));
        $this->assertSame(3, $this->distance(2, 1));
    }

    // ── Two Dynamites ────────────────────────────────────────────────────────

    public function testASecondDynamiteIsNotPutInFrontOfTheSamePlayer(): void
    {
        $this->table();
        $this->inPlay(1, CARD_DYNAMITE);
        [$second] = $this->give(1, CARD_DYNAMITE);

        $this->assertNotOffered(1, $second);
    }

    /**
     * @param list<int> $out seats of players who are out
     */
    #[DataProvider('tablesWithSomebodyWithoutADynamite')]
    public function testDynamitePassesOverWhoHasOne(int $players, array $out, int $other, int $receiver): void
    {
        $this->table($players);
        foreach ($out as $seat) {
            $this->eliminate($seat);
        }
        [$dynamite] = $this->inPlay(2, CARD_DYNAMITE);
        [$waiting] = $this->inPlay($other, CARD_DYNAMITE);
        $this->stackDeck(['2C']);

        $this->endTurn(1);

        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertSame([$waiting], $this->cardsInPlay($other));
        $this->assertSame([$dynamite], $this->cardsInPlay($receiver));
        $this->assertState('playCard', seat: 2);
    }

    public static function tablesWithSomebodyWithoutADynamite(): array
    {
        return [
            'the next player has one' => [4, [], 3, 4],
            'the next player has none' => [4, [], 4, 3],
            'one out between the two Dynamites' => [5, [3], 4, 5],
            'one out behind the other Dynamite' => [4, [4], 3, 1],
        ];
    }

    public function testBetweenTwoPlayersWithADynamiteEachItStaysAndIsDrawnForAgain(): void
    {
        $this->table();
        $this->eliminate(3);
        $this->eliminate(4);
        [$first] = $this->inPlay(1, CARD_DYNAMITE);
        [$second] = $this->inPlay(2, CARD_DYNAMITE);
        $this->give(2, CARD_MISSED);
        $this->stackDeck(['2C', CARD_BEER, CARD_BEER, '3C', CARD_BEER, CARD_BEER, '2S']);

        $this->endTurn(1);
        $this->assertLog('Dynamite stays in front of');
        $this->assertSame([$second], $this->cardsInPlay(2));
        $this->endTurn(2);
        $this->assertSame([$first], $this->cardsInPlay(1));
        $this->assertHp(1, 5);
        $this->endTurn(1);

        $this->assertHp(2, 1);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertSame([$first], $this->cardsInPlay(1));
    }

    public function testBothExplodeInTurnsThatFollow(): void
    {
        $this->table();
        $dynamites = [...$this->inPlay(2, CARD_DYNAMITE), ...$this->inPlay(3, CARD_DYNAMITE)];
        $drawn = $this->stackDeck(['2S', CARD_BEER, CARD_BEER, '3S']);

        $this->endTurn(1);
        $this->assertHp(2, 1);
        $this->assertSame([$dynamites[1]], $this->cardsInPlay(3));
        $this->endTurn(2);
        $this->discardExcess(2, $drawn[1]);

        $this->assertHp(3, 1);
        $this->assertSame([], array_diff($dynamites, $this->discardPile()));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(int $players = 4): void
    {
        $this->newGame($players, options: [OPTION_DODGE_CITY => 1], characters: [
            1 => VULTURE_SAM, 2 => WILLY_THE_KID, 3 => SLAB_THE_KILLER, 4 => CALAMITY_JANET,
        ]);
        foreach (range(1, $players) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** As the player sees it on the board. */
    private function distance(int $from, int $to): int
    {
        return $this->player($from, fn($player) => $player->getDistances())[$this->playerId($to)];
    }
}
