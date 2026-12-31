<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Models;

use Bga\Games\Bang\Core\Stack;

/**
 * How cards with a BANG! symbol are answered: with any Missed! symbol, counted until there are enough of them
 *
 * @mixin AbstractCard
 */
trait BangSymbolTrait
{
  public function react($card, $player)
  {
    $isUsedAsMissed = $player->isUsedAsMissed($card);
    if ($card->getType() != CARD_BARREL || $isUsedAsMissed) {
      // Barrel knows how to handle this
      $atom = Stack::top();
      // A Ricochet is over once the card it is aimed at has been used
      $missedNeeded = $card->getId() === ($atom['targetCardId'] ?? null) ? 0 : $atom['missedNeeded'] - 1;
      if ($missedNeeded > 0) {
        Stack::suspendCtx();
      }
      Stack::updateAttackAtomAfterAction($missedNeeded, $isUsedAsMissed ? CARD_MISSED : $card->getType());
    }
    parent::react($card, $player);
  }
}
