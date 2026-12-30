<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class BuffaloRifle extends \Bga\Games\Bang\Models\GreenBangCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_BUFFALO_RIFLE;
    $this->name = unreleased('Buffalo Rifle');
    $this->text = unreleased('Discard for a Bang to any other player');
    $this->symbols = [[SYMBOL_BANG, SYMBOL_ANY]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['QC'],
    ];
    $this->effect = [
      'type' => BASIC_ATTACK,
      'range' => 0,
      'impacts' => ANY,
    ];
  }
}
