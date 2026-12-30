<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

use Bga\Games\Bang\Models\Player;

class Bible extends \Bga\Games\Bang\Models\GreenCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_BIBLE;
    $this->name = unreleased('Bible');
    $this->text = unreleased('Discard to avoid an attack, then draw a card');
    $this->symbols = [[SYMBOL_MISSED], [SYMBOL_DRAW]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['10H'],
    ];
    $this->effect = ['type' => DEFENSIVE];
  }

  public function afterReaction(Player $player): void
  {
    $player->drawCards(1);
  }
}
