<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Game;

class ResolveStack extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct($game, id: ST_RESOLVE_STACK, type: StateType::GAME, name: 'resolveStack');
  }

  /** Where Stack::resolve() passes through, so that the active player can change */
  public function onEnteringState(): void
  {
  }
}
