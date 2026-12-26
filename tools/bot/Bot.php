<?php
declare(strict_types=1);

namespace BgaTools\Bot;

use Random\Randomizer;

/**
 * What picks the moves. The game's `RandomPlayer` extends it and ports the
 * **client's** rules, not the server's: a move the client offers and the server
 * refuses is a bug in the game.
 */
abstract class Bot
{
    protected readonly Randomizer $random;

    public function __construct(int $seed)
    {
        // Not the seed itself: the bot would draw the same numbers as the game
        $this->random = Share::random('bot', $seed, []);
    }

    /**
     * One move, by any player who could click it: usually an active one.
     *
     * @param list<int> $active who is to move
     * @param \Closure(int): array{gamedatas: array, args: ?array, private: ?array} $page a player's page, as F5 gives it
     * @return array{player: int, action: string, args: array<string, mixed>}
     */
    abstract public function next(int $stateId, array $active, \Closure $page): array;

    /**
     * @template T
     * @param array<T> $from
     * @param string $what for the failure when there is nothing to pick
     * @return T
     */
    protected function pick(array $from, string $what): mixed
    {
        if ($from === []) {
            throw new \LogicException("The client offers no move: not {$what}");
        }

        return array_values($from)[$this->random->getInt(0, count($from) - 1)];
    }

    protected function chance(float $share): bool
    {
        return $this->random->nextFloat() < $share;
    }
}
