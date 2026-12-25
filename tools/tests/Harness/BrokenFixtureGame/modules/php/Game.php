<?php
declare(strict_types=1);

namespace BgaTools\BrokenFixtureGame;

use Bga\GameFramework\Table;

/** Its States/ holds an interface, which BGA refuses at table load. */
class Game extends Table
{
    protected function setupNewGame($players, $options = [])
    {
        return 2;
    }
}
