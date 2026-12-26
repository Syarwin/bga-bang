<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;

class NewEvent extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_NEW_EVENT, type: StateType::GAME, name: 'newEvent');
  }

  public function onEnteringState(): void
  {
    $ctx = Stack::getCtx();
    $player = Players::get($ctx['pId']);
    $eventCard = EventCards::next();
    Notifications::newEvent($eventCard, EventCards::getNext());
    Rules::setNewTurnRules($player, $eventCard);

    if ($eventCard->getEffect() === EFFECT_INSTANT) {
      $eventCard->resolveEffect($player);
    }
    // Maybe Suzy has no cards in hand? Checked last, so that she draws before the new card takes effect
    Players::getLivingPlayers()->map(function ($player) {
      $player->checkHand();
    });
    Notifications::updateDistances();
    Stack::finishState();
  }
}
