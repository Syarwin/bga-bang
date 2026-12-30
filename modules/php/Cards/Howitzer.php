<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Howitzer extends \Bga\Games\Bang\Models\GreenBangCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_HOWITZER;
    $this->name = unreleased('Howitzer');
    $this->text = unreleased('Discard for a Bang to all other players');
    $this->symbols = [[SYMBOL_BANG, SYMBOL_OTHER]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['9S'],
    ];
    $this->effect = [
      'type' => BASIC_ATTACK,
      'range' => 0,
      'impacts' => ALL_OTHER,
    ];
  }
}
