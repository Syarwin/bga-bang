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

  /**
   * @param int[] $cardIds
   * @return void
   */
  public function actDiscardCardsRanch($cardIds)
  {
    $this->checkAction('actDiscardCardsRanch');
    $currentPlayer = Players::getCurrent();
    $cardIds = $this->ownCardIds($cardIds, $currentPlayer);
    Cards::discardMany($cardIds);
    Notifications::discardedCards($currentPlayer, $cardIds);
    $currentPlayer->drawCards(count($cardIds));
    Stack::finishState();
  }

  public function actIgnoreRanch()
  {
    $this->checkAction('actIgnoreRanch');
    Stack::finishState();
  }

}
