<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Core\Snapshots;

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

  public function actHardLiquorGainHP(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    Players::getActive()->gainLife();
    Rules::amendRules([RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => 0]);
    Stack::finishState();
  }

  public function actDeclineHardLiquor(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    Rules::amendRules(Players::getActive()->getPhaseOneRules(2));
    Stack::finishState();
  }

}
