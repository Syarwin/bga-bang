<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Pepperbox extends \Bga\Games\Bang\Models\GreenBangCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_PEPPERBOX;
    $this->name = unreleased('Pepperbox');
    $this->text = unreleased('Discard for a Bang to a player in range');
    $this->symbols = [[SYMBOL_BANG, SYMBOL_INRANGE]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['AH'],
    ];
    $this->effect = [
      'type' => BASIC_ATTACK,
      'range' => 0,
      'impacts' => INRANGE,
    ];
  }
}
