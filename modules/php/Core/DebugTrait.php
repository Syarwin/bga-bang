<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Core;

use Bga\GameFramework\VisibleSystemException;

/* `debug_*` functions of Game, run from the Studio debug toolbar */
trait DebugTrait
{
  /** Takes back the last $steps player actions. The log keeps its lines and statistics their values. */
  public function debug_undo(int $steps = 1): void
  {
    $this->checkStudio();
    $taken = Snapshots::restore($steps);
    if ($taken === 0) {
      Notifications::tell('DEBUG undo: nothing to take back');
      return;
    }
    Notifications::tell('DEBUG undo: actions taken back: ${n}', ['n' => $taken]);
    Notifications::studioReload();
  }

  /** From the Studio stop of a finished game on to BGA's own end, for its result screen. No undo after it. */
  public function debug_endGame(): void
  {
    $this->checkStudio();
    if ($this->gamestate->getCurrentMainStateId() !== ST_STUDIO_GAME_OVER) {
      throw new VisibleSystemException('debug_endGame works only once the game is over');
    }
    $this->gamestate->jumpToState(ST_GAME_END);
  }

  private function checkStudio(): void
  {
    if (self::getBgaEnvironment() !== 'studio') {
      throw new VisibleSystemException('Debug functions are only available in Studio');
    }
  }
}
