<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Snapshots;

trait ChooseCharacterTrait
{
  /**
   * Returns 2 characters to choose from
   * @return array
   */
  public function argChooseCharacter()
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

  /*
   * stChooseCharacter: first state in the game for a player when they choose a character from 2 random ones
   */
  public function stChooseCharacter()
  {
    $playersIds = array_map(function ($player) {
      return $player->getId();
    }, Players::getLivingPlayers()->toArray());
    $this->gamestate->setPlayersMultiactive($playersIds, ST_CHARACTER_SETUP);
  }

  /**
   * actChooseCharacter: removes multiactive state for a player, sets a character and sends notification about that
   */
  public function actChooseCharacter(int $character, int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $currentPlayer = Players::getCurrent();
    $currentPlayer->swapCharactersIfNeeded($character);
    $this->gamestate->setPlayerNonMultiactive($currentPlayer->getId(), ST_CHARACTER_SETUP);
  }
}
