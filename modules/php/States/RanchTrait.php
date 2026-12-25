<?php
namespace Bga\Games\Bang\States;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;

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

  public function actDiscardCardsRanch(string $cardIds = ''): void
  {
    $currentPlayer = Players::getCurrent();
    $ids = $this->ownCardIds($this->parseIds($cardIds), $currentPlayer);
    Cards::discardMany($ids);
    Notifications::discardedCards($currentPlayer, $ids);
    $currentPlayer->drawCards(count($ids));
    Stack::finishState();
  }

  public function actIgnoreRanch(): void
  {
    Stack::finishState();
  }

}
