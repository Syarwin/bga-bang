<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;

class TriggerAbility extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_TRIGGER_ABILITY, type: StateType::GAME, name: 'triggerAbility');
  }

  public function onEnteringState(): void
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
