<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Rules;

class EndOfTurn extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_END_OF_TURN, type: StateType::GAME, name: 'endOfTurn');
  }

  public function onEnteringState(): int
  {
    // To make sure we will switch to next player after this one.
    // We had a bug when Suzy Lafayette was drawing a card and "capturing" active player status while real active player was dying
    $this->game->gamestate->changeActivePlayer(Rules::getCurrentPlayerId());
    return ST_NEXT_PLAYER;
  }
}
