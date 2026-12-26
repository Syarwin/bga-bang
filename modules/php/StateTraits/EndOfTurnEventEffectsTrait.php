<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

trait EndOfTurnEventEffectsTrait
{
  public function stResolveEndOfTurnEventEffects()
  {
    $activeEvent = EventCards::getActive();
    if ($activeEvent && $activeEvent->getEffect() === EFFECT_END_OF_TURN) {
      $activeEvent->resolveEffect(Players::getActive());
    }
    Stack::finishState();
  }
}
