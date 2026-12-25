<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame\States;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use BgaTools\FixtureGame\Game;

class Turn extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 30, type: StateType::ACTIVE_PLAYER);
    }

    #[PossibleAction]
    public function actEnd(): string
    {
        return Finish::class;
    }

    /** Anyone's, active or not: writes who called and re-enters this state. */
    #[PossibleAction]
    #[CheckAction(false)]
    public function actAnytime(): string
    {
        $this->game->bga->globals->set('anytime', (int) $this->game->getCurrentPlayerId());

        return self::class;
    }

    public function zombie(int $playerId): string
    {
        $this->game->bga->globals->set('zombie', [$playerId, $this->game->getCurrentPlayerId(true) === null]);

        return Finish::class;
    }
}
