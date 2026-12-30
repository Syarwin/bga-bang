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
    if ($card->getType() != CARD_BARREL) {
      // Barrel knows how to handle this
      $missedNeeded = Stack::top()['missedNeeded'] - 1;
      if ($missedNeeded > 0) {
        Stack::suspendCtx();
      }
      Stack::updateAttackAtomAfterAction($missedNeeded, $card->getType());
    }
    parent::react($card, $player);
  }
}
