<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;

class PrePhaseOne extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_PRE_PHASE_ONE, type: StateType::GAME, name: 'prePhaseOne');
  }

  public function onEnteringState(): void
  {
    Players::getActive()->startOfTurn();
    Stack::finishState();
  }
}
