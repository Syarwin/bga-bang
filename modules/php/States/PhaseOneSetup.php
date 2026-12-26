<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;

class PhaseOneSetup extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_PHASE_ONE_SETUP, type: StateType::GAME, name: 'phaseOneSetup');
  }

  public function onEnteringState(): void
  {
    $player = Players::getActive();

    $eventCard = EventCards::getActive();
    if ($eventCard && $eventCard->getEffect() === EFFECT_ENDOFPHASEONE) {
      $eventCard->resolveEffect($player);
    }
    Stack::insertOnTop($this->phaseOneAtom($player, RULE_PHASE_ONE_CARDS_DRAW_END));
    if (Rules::isPhaseOneEventSpecialDraw()) {
      Stack::insertOnTop($this->phaseOneAtom($player, RULE_PHASE_ONE_EVENT_SPECIAL_DRAW));
    }
    if (Rules::isPhaseOnePlayerSpecialDraw()) {
      Stack::insertOnTop($this->phaseOneAtom($player, RULE_PHASE_ONE_PLAYER_ABILITY_DRAW,
        ['storeResult' => Rules::isPhaseOneEventSpecialDraw()]));
    }
    Stack::insertOnTop($this->phaseOneAtom($player, RULE_PHASE_ONE_CARDS_DRAW_BEGINNING));
    Stack::finishState();
  }

  private function phaseOneAtom($player, $drawCards, $additionalData = [])
  {
    return Stack::newAtom(ST_PHASE_ONE_DRAW_CARDS, array_merge($additionalData, [
      'pId' => $player->getId(),
      'subPhase' => $drawCards
    ]));
  }
}
