<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Snapshots;

trait EndOfLifeTrait
{
  /**
   * BEER saving mode
   */
  public function argReactBeer()
  {
    $player = Players::getActive();

    $needed = 1 - $player->getHp();
    //  TODO auto kill if not enough cards
    //    if (count($hand) >= $needed) {
    return [
      'n' => $needed,
      '_private' => [
        'active' => $player->getBeerOptions(),
      ],
    ];
  }

  private function doReactBeer(?array $ids): void
  {
    // Play the beer cards picked by player
    $player = Players::getActive();
    if (empty($ids)) {
      $player->addAtomAfterCardResolution(ST_PRE_ELIMINATE_DISCARD, 'eliminate');
    } else {
      foreach (Cards::getMany($ids) as $card) {
        $player->playCard($card, []);
      }
      $player->addRevivalAtomOrEliminate();
    }
  }

  public function argDiscardEliminate()
  {
    $player = Players::getActive();
    $cards = $player->getCardsInPlay()->merge($player->getHand());
    return [
      'amount' => $cards->count(),
      '_private' => [
        'active' => $cards->toArray(),
      ],
    ];
  }

  /**
   * @param int[] $ids in the order chosen by the player
   */
  private function checkDiscardsEverything(array $ids): void
  {
    $args = $this->argDiscardEliminate();
    $this->checkOffered($ids, $this->idsOf($args['_private']['active']), $args['amount'], $args['amount']);
  }

  public function actDiscardEliminate(string $cards = '', int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $cardIds = $this->parseIds($cards);
    $this->checkDiscardsEverything($cardIds);
    Cards::discardMany($cardIds);
    Notifications::discardedCards($player, $cardIds);
    $this->gamestate->jumpToState(ST_ELIMINATE);
  }

  public function actDefautDiscardExcess(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->gamestate->jumpToState(ST_ELIMINATE);
  }

  public function stPreEliminateDiscard()
  {
    $player = Players::getActive();
    // Let characters react => mostly Vulture
    foreach (Players::getLivingPlayers($player->getId()) as $opp) {
      $opp->onPlayerPreEliminated($player);
    }

    $cards = $player->getCardsInPlay()->merge($player->getHand());
    $currentEvent = EventCards::getActive();
    $nextIsPedro = Players::getNext($player, $currentEvent && $currentEvent->isResurrectionEffect())->getCharacter() === PEDRO_RAMIREZ;
    // The order of the pile no longer matters once the game is over, and the game would wait for it
    if ($cards->count() > 1 && $nextIsPedro && !Players::isEndOfGameWithout($player)) {
      $this->gamestate->jumpToState(ST_PRE_ELIMINATE);
    } else {
      $this->gamestate->jumpToState(ST_ELIMINATE);
    }
  }

  /**
   * Eliminate a player
   */
  public function stEliminate()
  {
    $ctx = Stack::getCtx();
    $player = Players::get($ctx['pId']);
    $pId = $player->eliminate();
    if ($pId === true) {
      Stack::finishState();
    } else {
      $this->gamestate->changeActivePlayer($pId);
      $this->gamestate->jumpToState(ST_VICE_PENALTY);
    }
  }

  public function actDiscardVicePenalty(string $cards = '', int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $cardIds = $this->parseIds($cards);
    $this->checkDiscardsEverything($cardIds);
    Cards::discardMany($cardIds);
    Notifications::discardedCards($player, $cardIds);
    $player->onChangeHand();
    Stack::finishState();
  }

  public function actDefautDiscardVicePenalty(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $player->discardAllCards();
    Stack::finishState();
  }
}
