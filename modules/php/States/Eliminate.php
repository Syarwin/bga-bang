<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;

class Eliminate extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_ELIMINATE, type: StateType::GAME, name: 'eliminate', updateGameProgression: true);
  }

  public function onEnteringState(): ?int
  {
    $ctx = Stack::getCtx();
    $player = Players::get($ctx['pId']);
    $pId = $player->eliminate();
    if ($pId === true) {
      Stack::finishState();
      return null;
    }
    $this->game->gamestate->changeActivePlayer((int) $pId);
    return ST_VICE_PENALTY;
  }
}
