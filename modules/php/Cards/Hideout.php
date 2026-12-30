<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class Hideout extends \Bga\Games\Bang\Models\BlueCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_HIDEOUT;
    $this->name = unreleased('Hideout');
    $this->text = unreleased('Others view you at distance +1');
    $this->symbols = [[$this->text]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['KD'],
    ];
    $this->effect = ['type' => RANGE_INCREASE];
  }
}
