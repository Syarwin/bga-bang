<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Cards\Events\Vendetta;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Log;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Rules\AbilityUses;
use Bga\Games\Bang\Rules\GreenCards;
use Bga\Games\Bang\Rules\VeraCopy;

class StartOfTurn extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_START_OF_TURN, type: StateType::GAME, name: 'startOfTurn');
  }

  public function onEnteringState(): void
  {
    Log::startTurn();
    GreenCards::startTurn();
    AbilityUses::startTurn();
    $wasBelleStarsTurn = Rules::isBelleStarsTurn();
    $isCopyGone = VeraCopy::forget(Players::getActive());
    $player = Players::getActive();
    $isSheriff = $player->getRole() === SHERIFF;
    $roundNumber = Globals::getRoundNumber();
    if ($isSheriff) {
      $roundNumber++;
      Globals::setRoundNumber($roundNumber);
    }

    $eventCard = EventCards::getActive();
    $nextEventCard = EventCards::getNext();
    // TODO: we call this method twice if it's Sheriff's 2+ turn, this should be fixed (check setNewTurnRules usages)
    Rules::setNewTurnRules($player, $eventCard);
    if ($isCopyGone || $wasBelleStarsTurn !== Rules::isBelleStarsTurn()) {
      Notifications::updateDistances();
    }
    $stack = [
      ST_PHASE_ONE_SETUP,
      ST_RESOLVE_BEFORE_PLAY_CARD_EFFECT,
      ST_PLAY_CARD,
      ST_DISCARD_EXCESS,
      ST_RESOLVE_END_OF_TURN_EVENTS,
      ST_END_OF_TURN
    ];
    $isAdditionalTurn = $eventCard && $eventCard instanceof Vendetta && Globals::getVendettaWasUsed();
    array_unshift($stack, ST_RESOLVE_BEFORE_PHASE_ONE_EVENT_EFFECT);
    array_unshift($stack, ST_PRE_PHASE_ONE);
    $hasEventEffects = GameOptions::isEvents() && !$isAdditionalTurn;
    if ($hasEventEffects) {
      array_unshift($stack, ST_RESOLVE_START_OF_TURN_EVENT_EFFECT);
    }
    // Whoever is brought back by an event chooses after that
    if ($player->getCharacter() === VERA_CUSTER && !$player->isUnconscious()) {
      array_unshift($stack, ST_VERA_CHOOSE);
    }
    if ($hasEventEffects) {
      // BangDebug: First event card would be drawn on Sheriff's first turn, not second if you change 1 to 0
      if ($player->getRole() === SHERIFF && $nextEventCard && $roundNumber > 1) {
        array_unshift($stack, ST_NEW_EVENT);
      }

      if ($player->isUnconscious() && (!$eventCard || !$eventCard->isResurrectionEffect($player))) {
        $stack = [ST_END_OF_TURN];
      }
    }
    Stack::setup($stack);
    Stack::finishState();
  }
}
