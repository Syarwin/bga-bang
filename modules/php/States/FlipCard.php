<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\SourceCard;

class FlipCard extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_FLIP_CARD, type: StateType::GAME, name: 'flipCard');
  }

  public function onEnteringState(): void
  {
    $atom = Stack::top();
    $player = Players::get($atom['pId']);
    $src = SourceCard::of($atom['src']);
    $player->flip($src);
    Stack::finishState();
  }
}
