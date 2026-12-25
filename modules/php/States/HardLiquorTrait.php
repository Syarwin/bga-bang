<?php
namespace Bga\Games\Bang\States;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;

trait HardLiquorTrait
{
  public function argHardLiquor()
  {
    return [
      'options' => [
        clienttranslate('Skip drawing phase and regain 1 life point'), clienttranslate('Draw cards normally')
      ],
    ];
  }

  public function actHardLiquorGainHP()
  {
    $this->checkAction('actHardLiquorGainHP');
    Players::getActive()->gainLife();
    Rules::amendRules([RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => 0]);
    Stack::finishState();
  }

  public function actDeclineHardLiquor()
  {
    $this->checkAction('actDeclineHardLiquor');
    Rules::amendRules(Players::getActive()->getPhaseOneRules(2));
    Stack::finishState();
  }

}
