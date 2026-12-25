<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use BgaTools\FixtureGame\Game;
use BgaTools\FixtureGame\Trace;

class Finish extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 20, type: StateType::GAME);
    }

    public function onEnteringState(): int
    {
        Trace::add('finish');

        return 99;
    }
}
