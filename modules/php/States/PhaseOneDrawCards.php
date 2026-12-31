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

class PhaseOneDrawCards extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_PHASE_ONE_DRAW_CARDS, type: StateType::GAME, name: 'phaseOneDrawCards');
  }

  public function onEnteringState(): void
  {
    $ctx = Stack::getCtx();
    $player = Players::get($ctx['pId']);
    $subPhase = $ctx['subPhase'];
    if ($subPhase === RULE_PHASE_ONE_PLAYER_ABILITY_DRAW) {
      $player->drawCardsPhaseOne();
    } else if ($subPhase === RULE_PHASE_ONE_EVENT_SPECIAL_DRAW) {
      EventCards::getActive()->drawCardsPhaseOne($player);
    } else {
      $amount = Rules::getPhaseOneCardsAmount($subPhase);
      $player->drawCards($amount, byAbility: $player->isPhaseOneDrawByAbility());
    }
    Stack::finishState();
  }
}
