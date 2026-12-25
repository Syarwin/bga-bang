<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame;

/** What the fixture game did, in order, kept in a global so it outlives the request. */
final class Trace
{
    public static function add(string $entry): void
    {
        $globals = Game::get()->bga->globals;
        $globals->set('trace', [...$globals->get('trace', []), $entry]);
    }
}
