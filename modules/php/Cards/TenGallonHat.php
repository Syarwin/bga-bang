<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class TenGallonHat extends \Bga\Games\Bang\Models\GreenCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_TEN_GALLON_HAT;
    $this->name = unreleased('Ten Gallon Hat');
    $this->text = unreleased('Discard to avoid an attack');
    $this->symbols = [[SYMBOL_MISSED]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['JD'],
    ];
    $this->effect = ['type' => DEFENSIVE];
  }
}
