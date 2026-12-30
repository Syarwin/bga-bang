<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Binocular extends \Bga\Games\Bang\Models\BlueCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_BINOCULAR;
    $this->name = unreleased('Binocular');
    $this->text = unreleased('You view others at distance -1');
    $this->symbols = [[$this->text]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['10D'],
    ];
    $this->effect = ['type' => RANGE_DECREASE];
  }
}
