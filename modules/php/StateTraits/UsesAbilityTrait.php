<?php
declare(strict_types=1);

namespace Bga\Games\Bang\StateTraits;

use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\MustPlayCard;

trait UsesAbilityTrait
{
  abstract public function getArgs(): array;

  #[PossibleAction]
  public function actUseAbility(string $cards = '', ?int $player = null, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $targetId = $player;
    $player = Players::getActive();
    $options = $this->getArgs()['_private']['active'];
    if (!isset($options['character'])) {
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
      $args = $this->checkAbilityArgs($options['ability'] ?? [], $this->game->parseIds($cards), $targetId);
      MustPlayCard::reconsider($player);
      $player->useAbility($args);
    }
    Stack::finishState();
  }

  /** $offered is what the character asks for, empty for an ability without a choice */
  private function checkAbilityArgs(array $offered, array $cardIds, ?int $targetId): array
  {
    if (isset($offered['card_ids'])) {
      $this->game->checkOffered($cardIds, $offered['card_ids'], $offered['amount'], $offered['amount']);
    }
    if (isset($offered['targets'])) {
      $this->game->checkOffered(array_filter([$targetId]), $offered['targets']);
      if (array_diff($cardIds, $offered['unaffected_by'][$targetId] ?? []) === []) {
        throw new \Bga\GameFramework\VisibleSystemException('You cannot make this choice!');
      }
    }
    return ['cards' => $cardIds, 'player' => $targetId];
  }
}
