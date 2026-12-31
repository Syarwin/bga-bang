<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Helpers\Collection;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class PreEliminateDiscard extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_PRE_ELIMINATE_DISCARD, type: StateType::GAME, name: 'preEliminateDiscard');
  }

  public function onEnteringState(): ?int
  {
    $player = Players::getActive();
    $isGameOver = Players::isEndOfGameWithout($player);
    $takerIds = $this->getTakerIds($player);
    if (count($takerIds) > 1 && !$isGameOver && $this->getCardsOf($player)->count() > 0) {
      // This state comes again once the cards are shared
      ShareCards::start($player, $takerIds);
      return null;
    }

    // Let characters react => mostly Vulture
    foreach (Players::getLivingPlayers($player->getId()) as $opp) {
      $opp->onPlayerPreEliminated($player);
    }

    $cards = $this->getCardsOf($player);
    $currentEvent = EventCards::getActive();
    $nextIsPedro = Players::getNext($player, $currentEvent && $currentEvent->isResurrectionEffect())->isCharacter(PEDRO_RAMIREZ);
    // The order of the pile no longer matters once the game is over, and the game would wait for it
    if ($cards->count() > 1 && $nextIsPedro && !$isGameOver) {
      return ST_PRE_ELIMINATE;
    } else {
      return ST_ELIMINATE;
    }
  }

  private function getCardsOf(Player $player): Collection
  {
    return $player->getCardsInPlay()->merge($player->getHand());
  }

  /** Vulture Sam and Vera Custer with his ability, clockwise from the player */
  private function getTakerIds(Player $player): array
  {
    if (!Rules::isAbilityAvailable()) {
      return [];
    }
    return array_values(array_filter($player->getOrderedOtherPlayers(), fn(int $pId) => Players::get($pId)->isCharacter(VULTURE_SAM)));
  }
}
