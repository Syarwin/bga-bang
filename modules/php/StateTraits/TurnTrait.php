<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Cards\Events\Vendetta;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Core\Log;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Core\Snapshots;

trait TurnTrait
{
  /*
   * stNextPlayer: go to next player
   */
  public function stNextPlayer()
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
    $this->gamestate->changeActivePlayer($pId);


    if (Players::get($pId)->isEliminated()) {
      $this->stNextPlayer();
      return;
    }

    if(Players::get($pId)->isZombie()){
      Players::get($pId)->eliminate();
      if (Players::isEndOfGame()) {
        // eliminate() has already called setWinners() which left only ST_GAME_END in the Stack after current ctx
        Stack::finishState();
        return;
      }
      $this->stNextPlayer();
      return;
    }

    $this->giveExtraTime($pId);
    $this->gamestate->nextState('start');
  }

  /*
   * stStartOfTurn: called at the beginning of each player turn
   */
  public function stStartOfTurn()
  {
    Log::startTurn();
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
    if (GameOptions::isEvents() && !$isAdditionalTurn) {
      array_unshift($stack, ST_RESOLVE_START_OF_TURN_EVENT_EFFECT);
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

  public function stResolveStack()
  {
  }

  /*****************************************
   **** endOfTurn / discardExcess state ****
   ****************************************/
  public function actEndTurn(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    Players::getActive()->forgetLostMustPlayCard();
    if (Globals::getIsMustPlayCard()) {
      throw new \Bga\GameFramework\UserException(clienttranslate('You must play the highlighted card before ending your turn'));
    }
    Stack::unsuspendNext(ST_PLAY_CARD);
    Stack::finishState();
  }

  public function stDiscardExcess()
  {
    Stack::unsuspendNext(ST_DISCARD_EXCESS);
    $player = Players::getActive();
    if ($player->countHand() <= $player->getHp()) {
      Stack::finishState();
    }
  }

  public function argDiscardExcess()
  {
    $player = Players::getActive();
    return [
      'amount' => $player->countHand() - $player->getHp(),
      '_private' => [
        'active' => $player->getHand()->toArray(),
      ],
    ];
  }

  public function actCancelEndTurn(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    Stack::suspendCtx();
    Stack::insertOnTop(Stack::newAtom(ST_PLAY_CARD, [
      'pId' => Players::getActiveId(),
      'suspended' => true,
    ]));
    Stack::finishState();
  }

  public function actDiscardExcess(string $cards = '', int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $cardIds = $this->parseIds($cards);
    $args = $this->argDiscardExcess();
    $this->checkOffered($cardIds, $this->idsOf($args['_private']['active']), $args['amount'], $args['amount']);
    $destination = Rules::getDrawOrDiscardCardsLocation(LOCATION_DISCARD);
    if ($destination === LOCATION_DECK) {
      Cards::putManyOnDeck($cardIds);
    } else {
      Cards::discardMany($cardIds);
    }
    Notifications::discardedCards($player, $cardIds, false, $destination);
    Stack::finishState();
  }

  /*
   * stEndOfTurn: called at the end of each player turn
   */
  public function stEndOfTurn()
  {
    // To make sure we will switch to next player after this one.
    // We had a bug when Suzy Lafayette was drawing a card and "capturing" active player status while real active player was dying
    Game::get()->gamestate->changeActivePlayer(Rules::getCurrentPlayerId());
    $this->gamestate->nextState('next');
  }
}
