<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\AbilityUses;
use BgaTools\Harness\Db;
use PHPUnit\Framework\TestCase;

/** What the abilities of all characters are built on. Seat 1 is the Sheriff. */
final class AbilitiesTest extends TestCase
{
    use PlaysTheGame;

    public function testAPlayerIsNobodyButTheirCharacter(): void
    {
        $this->newGame(characters: [1 => PAUL_REGRET, 2 => JOURDONNAIS]);
        $characters = array_keys(Players::$classes);
        $matching = fn(int $seat): array => $this->player($seat, fn($player) => array_values(array_filter($characters, $player->isCharacter(...))));

        $this->assertSame([PAUL_REGRET], $matching(1));
        $this->assertSame([JOURDONNAIS], $matching(2));
    }

    public function testUsesOfAnAbilityAreCountedUntilTheTurnEnds(): void
    {
        $this->newGame();
        $this->useTwice(1);

        $this->assertSame([2, 0], [$this->uses(1), $this->uses(2)]);

        $this->emptyHand(1);
        $this->endTurn(1);

        $this->assertSame([0, 0], [$this->uses(1), $this->uses(2)]);
    }

    public function testTheExtraTurnOfAVendettaCountsAnew(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY]);
        $this->event(CARD_VENDETTA);
        $this->useTwice(1);
        $this->emptyHand(1);
        $this->stackDeck(['6H']);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 1);
        $this->assertSame(0, $this->uses(1));
    }

    public function testATableFromBeforeTheCounterGoesOn(): void
    {
        $this->newGame();
        Db::query("DELETE FROM `global_variables` WHERE `name` = 'abilityUses'");

        $this->assertSame(0, $this->uses(1));
        $this->useTwice(1);
        $this->assertSame(2, $this->uses(1));
    }

    private function useTwice(int $seat): void
    {
        foreach (range(1, 2) as $ignored) {
            $this->h->arrange(fn() => AbilityUses::add($this->playerId($seat)));
        }
    }

    private function uses(int $seat): int
    {
        return $this->h->read(fn() => AbilityUses::count($this->playerId($seat)));
    }
}
