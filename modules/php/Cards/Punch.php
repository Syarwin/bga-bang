<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Punch extends \Bga\Games\Bang\Models\BangActionCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_PUNCH;
    $this->name = unreleased('Punch');
    $this->text = unreleased('A Bang to a player at distance 1');
    $this->symbols = [[SYMBOL_BANG, SYMBOL_RANGE1]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['10S'],
    ];
    $this->effect = [
      'type' => BASIC_ATTACK,
      'range' => 1,
      'impacts' => SPECIFIC_RANGE,
    ];
  }
}
