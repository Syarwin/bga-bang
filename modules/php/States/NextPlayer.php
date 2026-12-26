<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

class NextPlayer extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_NEXT_PLAYER, type: StateType::GAME, name: 'nextPlayer', updateGameProgression: true);
  }

  public function onEnteringState(): ?int
  {
    $activeEvent = EventCards::getActive();
    $activePlayer = Players::getActive();

    if ($activeEvent && $activeEvent->nextPlayerCounterClockwise()) {
      $pId = Players::getPreviousId($activePlayer, true);
    } else if (Globals::getVendettaWasUsed() && !$activePlayer->isEliminated() && !$activePlayer->isUnconscious()) {
      $pId = $activePlayer->getId();
    } else {
      // Player could die during their Vendetta extra turn, so the flag was never reset by the event
      Globals::setVendettaWasUsed(false);
      $pId = Players::getNextId($activePlayer, true);
    }
    $this->game->gamestate->changeActivePlayer((int) $pId);

    if (Players::get($pId)->isEliminated()) {
      return $this->onEnteringState();
    }

    if (Players::get($pId)->isZombie()) {
      Players::get($pId)->eliminate();
      if (Players::isEndOfGame()) {
        // eliminate() has already called setWinners() which left only ST_GAME_END in the Stack after current ctx
        Stack::finishState();
        return null;
      }
      return $this->onEnteringState();
    }

    $this->game->giveExtraTime((int) $pId);
    return ST_START_OF_TURN;
  }
}
