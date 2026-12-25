<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use BgaTools\FixtureGame\Game;
use BgaTools\FixtureGame\States\Own\OwnChoice;

/** Everyone active, each in a private state of their own. */
class Apart extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 40, type: StateType::MULTIPLE_ACTIVE_PLAYER, initialPrivate: OwnChoice::class);
    }

    public function onEnteringState(): void
    {
        $this->game->gamestate->setAllPlayersMultiactive();
        $this->game->gamestate->initializePrivateStateForAllActivePlayers();
    }
}
