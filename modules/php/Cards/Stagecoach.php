<?php
namespace Bga\Games\Bang\Cards;

class Stagecoach extends \Bga\Games\Bang\Models\BrownCard
{
  public function __construct($id = null, $copy = '')
  {
    parent::__construct($id, $copy);
    $this->type = CARD_STAGECOACH;
    $this->name = clienttranslate('Stagecoach!');
    $this->text = clienttranslate('Draw 2 cards.');
    $this->symbols = [[SYMBOL_DRAW, SYMBOL_DRAW]];
    $this->copies = [
      BASE_GAME => ['9S', '9S'],
      HIGH_NOON => [],
      DODGE_CITY => [],
    ];
    $this->effect = [
      'type' => DRAW,
      'amount' => 2,
      'impacts' => NONE,
    ];
  }
}
