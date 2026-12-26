<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use PHPUnit\Framework\TestCase;

/** Players, rules and events are kept for the length of a request: a write has to show in the same one. */
final class RequestCacheTest extends TestCase
{
    use PlaysTheGame;

    public function testAWriteIsSeenByTheRequestThatMadeIt(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY]);
        $seen = [];

        $this->h->arrange(function () use (&$seen): void {
            $id = $this->playerId(2);
            $bangs = Rules::getBangsAmountLeft();
            $next = EventCards::getNext()->getId();

            $player = Players::get($id);
            $player->loseLife();
            Rules::bangPlayed();
            EventCards::next();

            $seen['hp'] = [$player->getHp(), Players::get($id)->getHp()];
            $seen['bangs'] = [$bangs - 1, Rules::getBangsAmountLeft()];
            $seen['event'] = [$next, EventCards::getActive()->getId()];
        });

        foreach ($seen as $what => [$expected, $read]) {
            $this->assertSame($expected, $read, $what);
        }
    }

    public function testAnEliminatedPlayerIsNoLongerCountedInTheSameRequest(): void
    {
        $this->newGame();
        $living = [];

        $this->h->arrange(function () use (&$living): void {
            $living[] = count(Players::getLivingPlayers());
            Players::get($this->playerId(2))->eliminate();
            $living[] = count(Players::getLivingPlayers());
        });

        $this->assertSame([4, 3], $living);
    }
}
