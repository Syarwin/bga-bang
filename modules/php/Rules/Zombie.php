<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Rules;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;

final class Zombie
{
  /** A player who has quit is eliminated, whatever they were asked to do */
  public static function eliminate(int $playerId): void
  {
    if (Players::get($playerId)->isEliminated()) {
      return;
    }
    $ctx = Stack::getCtx();
    // Already dying: whoever brought them down still gets the reward, or pays for the Deputy
    $isDying = in_array($ctx['type'] ?? null, ['beer', 'eliminate']) && $ctx['pId'] == $playerId;
    $atom = Stack::newAtom(ST_ELIMINATE, [
      'type' => 'eliminate',
      'src' => '',
      'attacker' => $isDying ? $ctx['attacker'] ?? null : $playerId,
      'pId' => $playerId,
    ]);
    if ($isDying) {
      Stack::removeCtx();
    }
    Stack::insertOnTop($atom);
    Stack::resolve();
  }
}
