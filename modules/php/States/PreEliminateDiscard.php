<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;

class PreEliminateDiscard extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_PRE_ELIMINATE_DISCARD, type: StateType::GAME, name: 'preEliminateDiscard');
  }

  public function onEnteringState(): int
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
      return ST_PRE_ELIMINATE;
    } else {
      return ST_ELIMINATE;
    }
  }
}
