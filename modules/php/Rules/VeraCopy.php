<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Rules;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

/** The character whose ability Vera Custer has until her next turn. Players::cast() makes her a player of that class */
final class VeraCopy
{
  /** Paul Regret is 0, so only null means nobody */
  public static function get(int $playerId): ?int
  {
    return Globals::getVeraCopy()[$playerId] ?? null;
  }

  public static function choose(Player $vera, int $character): void
  {
    Globals::setVeraCopy([$vera->getId() => $character]);
    $vera = Players::get($vera->getId());
    Notifications::characterCopied($vera, $character);
    // How many cards she draws, and how, was set for a player without an ability
    Rules::setNewTurnRules($vera, EventCards::getActive());
    Notifications::updateDistances();
    // Suzy Lafayette may have an empty hand
    $vera->checkHand();
  }

  /** Returns whether there was a copy */
  public static function forget(Player $player): bool
  {
    if ($player->getCharacter() !== VERA_CUSTER || self::get($player->getId()) === null) {
      return false;
    }
    Globals::setVeraCopy([]);
    Notifications::characterCopied($player, null);
    return true;
  }

  /** For a player who comes back in their turn: nothing of it has happened yet */
  public static function queueChoice(Player $player): void
  {
    if ($player->getCharacter() === VERA_CUSTER) {
      Stack::insertAfter(Stack::newSimpleAtom(ST_VERA_CHOOSE, $player));
    }
  }
}
