<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Rules;

use Bga\Games\Bang\Core\Globals;

/** How many times players have used an ability in the current turn, for those with a limit */
final class AbilityUses
{
  public static function count(int $playerId): int
  {
    return Globals::getAbilityUses()[$playerId] ?? 0;
  }

  public static function add(int $playerId): void
  {
    Globals::setAbilityUses([$playerId => self::count($playerId) + 1] + Globals::getAbilityUses());
  }

  public static function startTurn(): void
  {
    if (Globals::getAbilityUses() !== []) {
      Globals::setAbilityUses([]);
    }
  }
}
