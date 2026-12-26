<?php
declare(strict_types=1);

namespace Bga\Games\Bang\StateTraits;

use Bga\Games\Bang\Managers\Players;

trait DiscardsEverythingTrait
{
  public function getArgs(): array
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
    $args = $this->getArgs();
    $this->game->checkOffered($ids, $this->game->idsOf($args['_private']['active']), $args['amount'], $args['amount']);
  }
}
