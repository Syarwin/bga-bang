<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

class ResolveEndOfTurnEventEffects extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_RESOLVE_END_OF_TURN_EVENTS, type: StateType::GAME, name: 'resolveEndOfTurnEventEffects');
  }

  public function onEnteringState(): void
  {
    $activeEvent = EventCards::getActive();
    if ($activeEvent && $activeEvent->getEffect() === EFFECT_END_OF_TURN) {
      $activeEvent->resolveEffect(Players::getActive());
    }
    Stack::finishState();
  }
}
