<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;

class DiscardBlueCard extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_DISCARD_BLUE_CARD, type: StateType::GAME, name: 'discardBlueCard');
  }

  public function onEnteringState(): void
  {
    $activePlayer = Players::getActive();
    $blueCards = $activePlayer->getBlueCardsInPlay();
    if ($blueCards->count() > 1) {
      $atom = Stack::newSimpleAtom(ST_CHOOSE_AND_DISCARD_BLUE_CARD, $activePlayer->getId());
      Stack::insertOnTop($atom);
    } else {
      $activePlayer->discardCard($blueCards->first());
    }
    Stack::finishState();
  }
}
