<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Springfield extends \Bga\Games\Bang\Models\BangActionCard
{
  protected bool $needsAnotherCard = true;

  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_SPRINGFIELD;
    $this->name = unreleased('Springfield');
    $this->text = unreleased('Discard another card with it for a Bang to any other player');
    $this->symbols = [[SYMBOL_ADDITIONAL_CARD, SYMBOL_BANG, SYMBOL_ANY]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['KS'],
    ];
    $this->effect = [
      'type' => BASIC_ATTACK,
      'range' => 0,
      'impacts' => ANY,
    ];
  }
}
