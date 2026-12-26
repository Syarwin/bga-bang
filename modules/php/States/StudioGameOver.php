<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Game;

// The finished game stays open, so that its last moves can be taken back
class StudioGameOver extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_STUDIO_GAME_OVER,
      type: StateType::ACTIVE_PLAYER,
      name: 'studioGameOver',
      description: 'The game is over (Studio only)',
      descriptionMyTurn: 'The game is over (Studio only)',
    );
  }

  public function zombie(int $playerId): int
  {
    return ST_GAME_END;
  }
}
