<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\EndOfGame;
use Bga\Games\Bang\Rules\Zombie;

class ChooseCharacter extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_CHOOSE_CHARACTER,
      type: StateType::MULTIPLE_ACTIVE_PLAYER,
      name: 'chooseCharacter',
      description: clienttranslate('Some players must still choose a character'),
      descriptionMyTurn: clienttranslate('${you} must choose a character'),
    );
  }

  /**
   * Returns 2 characters to choose from
   * @return array
   */
  public function getArgs(): array
  {
    $players = Players::getAll();
    $characters = [];
    foreach ($players as $player) {
      $charactersIds = $player->getBothCharacters();
      $characters[$player->getId()] = [
        'characters' => array_map(function ($characterId) {
          return Players::getCharacter($characterId)->getUiCharacterSpecificData();
        }, $charactersIds)
      ];
    }
    return [
      '_private' => $characters,
    ];
  }

  public function onEnteringState(): void
  {
    $playersIds = array_map(function ($player) {
      return $player->getId();
    }, Players::getLivingPlayers()->toArray());
    $this->game->gamestate->setPlayersMultiactive($playersIds, ST_CHARACTER_SETUP);
  }

  /**
   * actChooseCharacter: removes multiactive state for a player, sets a character and sends notification about that
   */
  #[PossibleAction]
  public function actChooseCharacter(int $character, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $currentPlayer = Players::getCurrent();
    $currentPlayer->swapCharactersIfNeeded($character);
    $this->game->gamestate->setPlayerNonMultiactive($currentPlayer->getId(), ST_CHARACTER_SETUP);
  }

  /** A player who has quit keeps the first character they were dealt. The game is over without its Sheriff */
  public function zombie(int $playerId): void
  {
    if (Players::get($playerId)->getRole() == SHERIFF) {
      EndOfGame::setWinners(true);
      Stack::finishState();
      return;
    }
    $this->game->gamestate->setPlayerNonMultiactive($playerId, ST_CHARACTER_SETUP);
  }
}
