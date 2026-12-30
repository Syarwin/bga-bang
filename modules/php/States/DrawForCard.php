<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;

/** The second effect of a card that attacks, "then draw a card": the attack has been answered by now */
class DrawForCard extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_DRAW_FOR_CARD, type: StateType::GAME, name: 'drawForCard');
  }

  public function onEnteringState(): void
  {
    $atom = Stack::top();
    Players::get($atom['pId'])->drawCards($atom['amount']);
    Stack::finishState();
  }
}
