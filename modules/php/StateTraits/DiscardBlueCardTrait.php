<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Core\Snapshots;

trait DiscardBlueCardTrait
{
  public function argChooseAndDiscardBlueCard()
  {
    return [
      'amount' => 1,
      '_private' => [
        'active' => [
          'cards' => Players::getActive()->getBlueCardsInPlay()->toArray(),
          ]
      ],
    ];
  }

  public function actDiscardBlue(int $card, int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $cardIds = array_map(function ($blueCard) {
      return $blueCard->getId();
    }, $this->argChooseAndDiscardBlueCard()['_private']['active']['cards']);
    if (!in_array($card, $cardIds)) {
      throw new \Bga\GameFramework\VisibleSystemException('You cannot discard this card!');
    }

    Players::getActive()->discardCard(Cards::get($card));

    Stack::finishState();
  }
}
