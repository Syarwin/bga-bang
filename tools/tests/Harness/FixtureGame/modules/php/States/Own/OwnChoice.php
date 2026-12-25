<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame\States\Own;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use BgaTools\FixtureGame\Game;
use BgaTools\FixtureGame\States\Finish;

/** One player's private state, in a subfolder of States/. */
class OwnChoice extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct($game, id: 41, type: StateType::PRIVATE);
    }

    public function getArgs(int $playerId): array
    {
        return ['for' => $playerId];
    }

    #[PossibleAction]
    public function actOwn(int $currentPlayerId): void
    {
        $this->game->gamestate->setPlayerNonMultiactive($currentPlayerId, Finish::class);
    }
}
