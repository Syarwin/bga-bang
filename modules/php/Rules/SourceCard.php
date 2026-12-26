<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Rules;

use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;

final class SourceCard
{
  /** The card or event card an atom of the Stack comes from */
  public static function of(array $src): object
  {
    return $src['type'] >= CARD_BLESSING ? EventCards::get($src['id']) : Cards::get($src['id']);
  }
}
