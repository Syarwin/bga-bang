<?php
declare(strict_types=1);

namespace BgaTools\Update;

use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\RandomPlayer;

/**
 * What a page loaded before the update would send next: the old code reads a parked table and the bot picks a move from
 * that page. Only for a process that runs old code; nothing of it is kept in the database.
 */
final class FirstMove
{
    /** Sent at any time, so not the answer to the state the table rests in. */
    private const ASIDE = ['actChangePref', 'actAgreedToDisclaimer'];

    public static function write(string $tree, string $name, string $schema, string $into): void
    {
        $side = Park::side($name);
        $h = new Harness($tree, 'BANG', 'prod', $schema);
        Dump::load(Park::dump($name), $schema);
        $h->attachTable();

        [$state, $active] = $h->read(fn($game) => [
            $game->gamestate->getCurrentMainState()->name,
            array_map('intval', $game->gamestate->getActivePlayerList()),
        ]);
        for ($seed = $side['seed']; ; $seed++) {
            $move = (new RandomPlayer($seed))->next($h->stateId(), $active, $h->loadPage(...));
            if (!in_array($move['action'], self::ASIDE, true)) {
                break;
            }
        }
        file_put_contents($into, json_encode(['state' => $h->stateId(), 'name' => $state, 'active' => $active, 'move' => $move], JSON_THROW_ON_ERROR));
    }
}
