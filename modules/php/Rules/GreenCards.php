<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Rules;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Cards;

/** A green card can't be used in the turn it was put in front of its player */
final class GreenCards
{
  public static function markPlayed(int $cardId): void
  {
    Globals::setGreenPlayedThisTurn(array_values(array_unique([...Globals::getGreenPlayedThisTurn(), $cardId])));
  }

  public static function isReady(int $cardId): bool
  {
    return !in_array($cardId, Globals::getGreenPlayedThisTurn(), true);
  }

  /**
   * Only those still in play: one taken or discarded since may be hidden by now
   * @return int[]
   */
  public static function getNotReadyInPlay(): array
  {
    return array_values(array_intersect(Globals::getGreenPlayedThisTurn(), Cards::getInPlay()->getIds()));
  }

  public static function startTurn(): void
  {
    if (Globals::getGreenPlayedThisTurn() === []) {
      return;
    }
    Globals::setGreenPlayedThisTurn([]);
    Notifications::greenCardsReady();
  }
}
