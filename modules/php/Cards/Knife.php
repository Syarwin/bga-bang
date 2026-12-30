<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Knife extends \Bga\Games\Bang\Models\GreenBangCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_KNIFE;
    $this->name = unreleased('Knife');
    $this->text = unreleased('Discard for a Bang to a player at distance 1');
    $this->symbols = [[SYMBOL_BANG, SYMBOL_RANGE1]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['8H'],
    ];
    $this->effect = [
      'type' => BASIC_ATTACK,
      'range' => 1,
      'impacts' => SPECIFIC_RANGE,
    ];
  }
}
