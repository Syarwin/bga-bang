<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

trait BeforePlayCardTrait
{
  public function stResolveBeforePlayCardEffect()
  {
    $activeEvent = EventCards::getActive();
    if ($activeEvent && $activeEvent->getEffect() === EFFECT_BEFORE_EACH_PLAY_CARD) {
      $activeEvent->resolveEffect(Players::getActive());
    }
    Stack::finishState();
  }
}
