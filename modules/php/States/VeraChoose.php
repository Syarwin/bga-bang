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
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Rules\VeraCopy;
use Bga\Games\Bang\Rules\Zombie;

/** [H5] The first thing in Vera Custer's turn, unless an event has taken the abilities away */
class VeraChoose extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_VERA_CHOOSE,
      type: StateType::ACTIVE_PLAYER,
      name: 'veraChoose',
      description: unreleased('${actplayer} must choose a character to have the same ability'),
      descriptionMyTurn: unreleased('${you} must choose a character to have the same ability'),
    );
  }

  public function getArgs(): array
  {
    $characters = [];
    if (Rules::isAbilityAvailable()) {
      foreach (Players::getLivingPlayers(Players::getActive()->getId()) as $player) {
        $characters[] = ['player_id' => $player->getId(), 'characterId' => $player->getCharacter()];
      }
    }
    return ['characters' => $characters];
  }

  public function onEnteringState(): void
  {
    $characters = $this->getOfferedCharacters();
    if (count($characters) > 1) {
      return;
    }
    if ($characters !== []) {
      VeraCopy::choose(Players::getActive(), $characters[0]);
    }
    Stack::finishState();
  }

  #[PossibleAction]
  public function actChooseVeraCharacter(int $character, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->game->checkOffered([$character], $this->getOfferedCharacters());
    VeraCopy::choose(Players::getActive(), $character);
    Stack::finishState();
  }

  private function getOfferedCharacters(): array
  {
    return array_column($this->getArgs()['characters'], 'characterId');
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
