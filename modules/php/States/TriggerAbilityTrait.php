<?php
namespace Bga\Games\Bang\States;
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
    $player->useAbility($atom);
    Stack::finishState();
  }
}
