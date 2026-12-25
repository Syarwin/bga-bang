<?php
namespace Bga\Games\Bang\States;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;

trait DrawCardsTrait
{
  /************************
   **** drawCard state ****
   ***********************/
  // Only happens for specific character that can draw in hand of other player for instance
  public function argDrawCard()
  {
    $player = Players::getActive();
    return [
      '_private' => [
        'active' => $player->argDrawCard(),
      ],
    ];
  }

  public function draw($selected)
  {
    $this->checkAction('actDraw');
    Players::getActive()->useAbility(['selected' => $selected]);
    Stack::finishState();
  }
}
