<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

class RagTime extends \Bga\Games\Bang\Models\BrownCard
{
  protected bool $needsAnotherCard = true;

  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_RAG_TIME;
    $this->name = unreleased('Rag Time');
    $this->text = unreleased('Discard another card with it to take a card from any player');
    $this->symbols = [[SYMBOL_ADDITIONAL_CARD, SYMBOL_DRAW, SYMBOL_ANY]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['9H'],
    ];
    $this->effect = [
      'type' => DRAW,
      'amount' => 1,
      'impacts' => ANY,
    ];
  }
}
