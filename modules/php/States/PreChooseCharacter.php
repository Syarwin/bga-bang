<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;

class PreChooseCharacter extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_PRE_CHOOSE_CHARACTER, type: StateType::GAME, name: 'preChooseCharacter');
  }

  public function onEnteringState(): int
  {
    $allCharactersChosen = !Players::getAll()->map(function ($player) {
      return $player->isCharacterChosen();
    })->contains(false);
    if ($allCharactersChosen) {
      return ST_START_OF_TURN;
    } else {
      return ST_CHOOSE_CHARACTER;
    }
  }
}
