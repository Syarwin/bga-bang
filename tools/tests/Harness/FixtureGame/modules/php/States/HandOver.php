<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use BgaTools\FixtureGame\Game;

/** A GAME state that picks who plays next, then hands over to a player state. */
class HandOver extends GameState
{
    use Traced;

    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 15, type: StateType::GAME);
    }

    public function onEnteringState(): string
    {
        $this->trace('hand over');
        $this->game->gamestate->changeActivePlayer(102);

        return Turn::class;
    }
}
