<?php
declare(strict_types=1);

namespace BgaTools\Tests\Bot;

use BgaTools\Bot\Bot;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\RandomPlayTest;
use Random\Randomizer;

/** The game's bot, with a fault to find. Not a `*Test.php`: {@see BotTestCaseTest} runs it. */
final class SabotagedPlay extends RandomPlayTest
{
    public string $fault = '';
    private int $requests = 0;

    protected function newHarness(): Harness
    {
        $h     = parent::newHarness();
        $check = $h->afterRequest;
        $h->afterRequest = function (string $request) use ($check): void {
            $check($request);
            if ($this->fault === 'rule' && ++$this->requests >= 5) {
                $this->assertSame([], ['P9: 3 cards too many', 'P1: another'], "Validate after {$request}");
            }
        };

        return $h;
    }

    protected function newBot(int $seed): Bot
    {
        if ($this->fault !== 'refused') {
            return parent::newBot($seed);
        }

        return new class($seed) extends Bot {
            public function next(int $stateId, array $active, \Closure $page): array
            {
                $page($active[0]);

                return ['player' => $active[0], 'action' => 'actEndTurn', 'args' => []];
            }
        };
    }

    protected function maxMoves(array $game): int
    {
        return $this->fault === 'endless' ? 5 : parent::maxMoves($game);
    }

    protected function arrangeTable(array $game, Randomizer $random): ?string
    {
        return $this->fault === 'arranged' ? 'four of a kind' : parent::arrangeTable($game, $random);
    }
}
