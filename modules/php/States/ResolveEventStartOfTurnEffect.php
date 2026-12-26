<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

class ResolveEventStartOfTurnEffect extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_RESOLVE_START_OF_TURN_EVENT_EFFECT, type: StateType::GAME, name: 'resolveEventStartOfTurnEffect');
  }

  public function onEnteringState(): void
  {
    $eventCard = EventCards::getActive();
    if ($eventCard && $eventCard->getEffect() === EFFECT_STARTOFTURN) {
      $ctx = Stack::getCtx();
      $player = Players::get($ctx['pId']);
      if ($eventCard->isResurrectionEffect() === $player->isUnconscious()) { // resurrect + dead or normal effect + alive
        $eventCard->resolveEffect($player);
      } elseif ($player->isUnconscious()) { // dead but this is not a resurrection
        Stack::removePlayerAtoms($ctx['pId']);
      } // do not resolve any effects when resurrection is combined with alive player
    }
    Stack::finishState();
  }
}
