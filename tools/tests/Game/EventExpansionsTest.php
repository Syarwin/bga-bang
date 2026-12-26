<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Managers\EventCards;
use PHPUnit\Framework\TestCase;

/** "High Noon or A Fistful of Cards": the table has one of them, the same for as long as it lasts. */
final class EventExpansionsTest extends TestCase
{
    use PlaysTheGame;

    public function testTheChosenExpansionIsTheOneOfTheEventCards(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_HIGH_NOON_OR_FOC]);

        $this->assertSame($this->inTheDeck(), $this->chosenEveryTime());
    }

    public function testARunningTableReadsItFromItsEventCards(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_HIGH_NOON_OR_FOC]);
        $this->h->arrange(fn() => Globals::DB()->delete('eventExpansions'));

        $this->assertSame($this->inTheDeck(), $this->chosenEveryTime());
    }

    /** @return list<int> */
    private function inTheDeck(): array
    {
        return $this->h->read(fn() => EventCards::getExpansionsInGame());
    }

    /** @return list<int> */
    private function chosenEveryTime(): array
    {
        $chosen = [];
        foreach (range(1, 10) as $request) {
            $chosen[] = $this->h->read(fn() => GameOptions::getExpansions());
        }
        $this->assertCount(1, array_unique($chosen, SORT_REGULAR));

        return $chosen[0];
    }
}
