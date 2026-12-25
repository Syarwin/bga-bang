<?php
declare(strict_types=1);

namespace BgaTools\LegacyFixtureGame\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use BgaTools\LegacyFixtureGame\Game;

/** A class beside the arrays, as while a game is moved from one to the other. */
class Classy extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 40, type: StateType::ACTIVE_PLAYER);
    }

    #[PossibleAction]
    public function actBack(): int
    {
        return 30;
    }
}
