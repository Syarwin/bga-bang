<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use BgaTools\FixtureGame\Game;
use BgaTools\FixtureGame\Trace;

/** Jumps to Ask from the middle of its own entry: is the jump nested? */
class Start extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 2, type: StateType::GAME);
    }

    public function onEnteringState(): void
    {
        Trace::add('before jump');
        $this->game->gamestate->jumpToState(10);
        Trace::add('after jump');
    }
}
