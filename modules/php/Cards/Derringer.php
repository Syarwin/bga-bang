<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Models\Player;

class Derringer extends \Bga\Games\Bang\Models\GreenBangCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_DERRINGER;
    $this->name = unreleased('Derringer');
    $this->text = unreleased('Discard for a Bang to a player at distance 1, then draw a card');
    $this->symbols = [[SYMBOL_BANG, SYMBOL_RANGE1], [SYMBOL_DRAW]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['7S'],
    ];
    $this->effect = [
      'type' => BASIC_ATTACK,
      'range' => 1,
      'impacts' => SPECIFIC_RANGE,
    ];
  }

  public function use(Player $player, array $args): void
  {
    // Under the attack and with its source, so the draw comes once that is answered and before what the hit sets off
    Stack::insertOnTop(Stack::newAtom(ST_DRAW_FOR_CARD, ['pId' => $player->getId(), 'src' => $this->jsonSerialize(), 'amount' => 1]));
    parent::use($player, $args);
  }
}
