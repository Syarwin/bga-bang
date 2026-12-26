<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

class ResolveBeforePlayCardEffect extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_RESOLVE_BEFORE_PLAY_CARD_EFFECT, type: StateType::GAME, name: 'resolveBeforePlayCardEffect');
  }

  public function onEnteringState(): void
  {
    $activeEvent = EventCards::getActive();
    if ($activeEvent && $activeEvent->getEffect() === EFFECT_BEFORE_EACH_PLAY_CARD) {
      $activeEvent->resolveEffect(Players::getActive());
    }
    Stack::finishState();
  }
}
