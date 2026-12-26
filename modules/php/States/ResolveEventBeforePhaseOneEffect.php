<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

class ResolveEventBeforePhaseOneEffect extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_RESOLVE_BEFORE_PHASE_ONE_EVENT_EFFECT, type: StateType::GAME, name: 'resolveEventBeforePhaseOneEffect');
  }

  public function onEnteringState(): void
  {
    $eventCard = EventCards::getActive();
    if ($eventCard && $eventCard->getEffect() === EFFECT_BEFORE_PHASE_ONE) {
      $ctx = Stack::getCtx();
      $player = Players::get($ctx['pId']);
      $eventCard->resolveEffect($player);
    }
    Stack::finishState();
  }
}
