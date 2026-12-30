<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class CanCan extends \Bga\Games\Bang\Models\GreenCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_CAN_CAN;
    $this->name = unreleased('Can Can');
    $this->text = unreleased('Discard to make any player discard a card of your choice');
    $this->symbols = [[SYMBOL_DISCARD, SYMBOL_ANY]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['JC'],
    ];
    $this->effect = [
      'type' => DISCARD,
      'amount' => 1,
      'impacts' => ANY,
    ];
  }
}
