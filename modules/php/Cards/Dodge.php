<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

use Bga\Games\Bang\Models\Player;

class Dodge extends \Bga\Games\Bang\Models\BrownCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_DODGE;
    $this->name = unreleased('Dodge');
    $this->text = unreleased('Discard to avoid an attack, then draw a card');
    $this->symbols = [[SYMBOL_MISSED], [SYMBOL_DRAW]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['7D', 'KH'],
    ];
    $this->effect = ['type' => DEFENSIVE];
  }

  public function afterReaction(Player $player): void
  {
    $player->drawCards(1);
  }
}
