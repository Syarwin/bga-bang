<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class PonyExpress extends \Bga\Games\Bang\Models\GreenCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_PONY_EXPRESS;
    $this->name = unreleased('Pony Express');
    $this->text = unreleased('Discard to draw 3 cards');
    $this->symbols = [[SYMBOL_DRAW, SYMBOL_DRAW, SYMBOL_DRAW]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['QD'],
    ];
    $this->effect = [
      'type' => DRAW,
      'amount' => 3,
      'impacts' => NONE,
    ];
  }
}
