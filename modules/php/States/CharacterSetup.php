<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;

class CharacterSetup extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_CHARACTER_SETUP, type: StateType::GAME, name: 'characterSetup');
  }

  public function onEnteringState(): int
  {
    foreach (Players::getLivingPlayers()->toArray() as $player) {
      $player->setupChosenCharacter();
    }
    // After setup, we need to re-fetch them from DB to get the updated information
    foreach (Players::getLivingPlayers()->toArray() as $player) {
      Notifications::characterChosen($player);
      $cards = Cards::deal($player->getId(), $player->getBullets());
      Notifications::drawCards($player, $cards);
      Notifications::updateHand($player);
    }
    Notifications::updateDistances();
    return ST_START_OF_TURN;
  }
}
