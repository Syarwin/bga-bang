<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Core\Snapshots;

trait RanchTrait
{
  public function argRanch()
  {
    $player = Players::getActive();
    return [
      '_private' => [
        'active' => [ 'cards' => $player->getHand()->toArray() ],
      ],
    ];
  }

  public function actDiscardCardsRanch(string $cardIds = '', int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $currentPlayer = Players::getCurrent();
    $ids = $this->parseIds($cardIds);
    $handIds = $this->idsOf($this->argRanch()['_private']['active']['cards']);
    $this->checkOffered($ids, $handIds, 0, count($handIds));
    Cards::discardMany($ids);
    Notifications::discardedCards($currentPlayer, $ids);
    $currentPlayer->drawCards(count($ids));
    Stack::finishState();
  }

  public function actIgnoreRanch(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    Stack::finishState();
  }

}
