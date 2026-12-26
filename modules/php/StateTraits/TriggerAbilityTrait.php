<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;

trait TriggerAbilityTrait
{
  /*
   * stTriggerAbility: node that was added because of some character passive ability
   */
  public function stTriggerAbility()
  {
    $atom = Stack::top();
    $player = Players::get($atom['pId']);
    // Tables parked at the Sheriff's penalty before the dead Deputy's atoms were removed still hold one
    if (!$player->isUnconscious()) {
      $player->useAbility($atom);
    }
    Stack::finishState();
  }
}
