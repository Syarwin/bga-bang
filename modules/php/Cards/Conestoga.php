<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Conestoga extends \Bga\Games\Bang\Models\GreenCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_CONESTOGA;
    $this->name = unreleased('Conestoga');
    $this->text = unreleased('Discard to take a card from any player');
    $this->symbols = [[SYMBOL_DRAW, SYMBOL_ANY]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['9D'],
    ];
    $this->effect = [
      'type' => DRAW,
      'amount' => 1,
      'impacts' => ANY,
    ];
  }
}
