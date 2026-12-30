<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Sombrero extends \Bga\Games\Bang\Models\GreenCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_SOMBRERO;
    $this->name = unreleased('Sombrero');
    $this->text = unreleased('Discard to avoid an attack');
    $this->symbols = [[SYMBOL_MISSED]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['7C'],
    ];
    $this->effect = ['type' => DEFENSIVE];
  }
}
