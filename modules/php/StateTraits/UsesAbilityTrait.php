<?php
declare(strict_types=1);

namespace Bga\Games\Bang\StateTraits;

use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;

trait UsesAbilityTrait
{
  abstract public function getArgs(): array;

  #[PossibleAction]
  public function actUseAbility(string $cards = '', int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    if (!isset($this->getArgs()['_private']['active']['character'])) {
      throw new \Bga\GameFramework\VisibleSystemException('You cannot use this ability!');
    }
    if ($player->isCharacter(SID_KETCHUM)) {
      $ids = $this->game->parseIds($cards);
      $this->game->checkOffered($ids, $player->getHand()->getIds(), 2, 2);
      $player->useAbility($ids);
      if ($this->game->gamestate->getCurrentMainStateId() === ST_REACT) {
        // The attack is still to be answered: finishing the state would drop it
        Stack::resolve();
        return;
      }
    } else {
      $player->useAbility();
    }
    Stack::finishState();
  }
}
