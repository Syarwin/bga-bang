<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Core\Snapshots;

trait TurnTrait
{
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
}
