<?php
declare(strict_types=1);

namespace BgaTools\Client;

use Bga\Games\Bang\Managers\EventCards;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\PlaysTheGame;
use PHPUnit\Framework\Assert;

/**
 * The PHP tests' table helpers ({@see PlaysTheGame}) for the browser tests: a
 * spec describes a table, this arranges it. Players are named by seat, from 1
 * in turn order; cards, characters and roles by their constants' names, a card
 * also by value and suit (`'QH'`).
 */
final class Arranger extends Assert
{
    use PlaysTheGame;

    public function __construct(private readonly Harness $server) {}

    protected function openHarness(): Harness
    {
        return $this->server;
    }

    /**
     * The Sheriff's first turn, as `newGame()` leaves it, then each seat's cards.
     * A seat named in `hands` holds exactly those, else what it was dealt.
     *
     * $table's keys, all optional: players, seed, options, characters, roles, hands, inPlay, hp, deck, discard, event,
     * nextEvent (revealed at the start of the Sheriff's next turn)
     */
    public function arrange(array $table): array
    {
        $count = (int) ($table['players'] ?? 4);
        $this->newGame(
            $count,
            array_map('intval', $table['options'] ?? []),
            array_map(self::value(...), $table['characters'] ?? []),
            array_map(self::value(...), $table['roles'] ?? []),
            (int) ($table['seed'] ?? 1),
        );
        foreach (array_keys($table['hands'] ?? []) as $seat) {
            $this->emptyHand((int) $seat);
        }
        $made = ['players' => array_map($this->playerId(...), range(1, $count)), 'hands' => [], 'inPlay' => [], 'deck' => []];
        foreach ($table['inPlay'] ?? [] as $seat => $cards) {
            $made['inPlay'][$seat] = $this->inPlay((int) $seat, ...array_map(self::value(...), $cards));
        }
        foreach ($table['hands'] ?? [] as $seat => $cards) {
            $made['hands'][$seat] = $this->give((int) $seat, ...array_map(self::value(...), $cards));
        }
        if (isset($table['discard'])) {
            $this->discard(...array_map(self::value(...), $table['discard']));
        }
        if (isset($table['deck'])) {
            $made['deck'] = $this->stackDeck(array_map(self::value(...), $table['deck']));
        }
        foreach ($table['hp'] ?? [] as $seat => $hp) {
            $this->hp((int) $seat, (int) $hp);
        }
        if (isset($table['nextEvent'])) {
            $this->event((int) self::value($table['nextEvent']));
            $this->h->arrange(fn() => EventCards::insertOnTop(EventCards::getActive()->getId(), LOCATION_EVENTS_DECK));
        }
        if (isset($table['event'])) {
            $this->event((int) self::value($table['event']));
        }

        return $made;
    }

    private static function value(string $name): int|string
    {
        return defined($name) ? constant($name) : $name;
    }
}
