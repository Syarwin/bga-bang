<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\Player;

class Brawl extends \Bga\Games\Bang\Models\BrownCard
{
  protected bool $needsAnotherCard = true;

  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_BRAWL;
    $this->name = unreleased('Brawl');
    $this->text = unreleased('Discard another card with it to make each other player discard a card of your choice');
    $this->symbols = [[SYMBOL_ADDITIONAL_CARD, SYMBOL_DISCARD, SYMBOL_OTHER]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['JS'],
    ];
    $this->effect = [
      'type' => DISCARD,
      'amount' => 1,
      'impacts' => ALL_OTHER,
    ];
  }

  protected function getEffectOptions(Player $player): ?array
  {
    foreach (Players::getLivingPlayers($player->getId()) as $other) {
      if ($other->countHand() + $other->getCardsInPlay()->count() > 0) {
        return ['target_types' => [TARGET_NONE]];
      }
    }
    return null;
  }

  public function play(Player $player, array $args): void
  {
    $this->discardPlayed($player, $args);
    foreach (array_reverse($player->getOrderedOtherPlayers()) as $victimId) {
      Stack::insertOnTop(Stack::newAtom(ST_BRAWL_CHOOSE, [
        'pId' => $player->getId(),
        'src' => $this->jsonSerialize(),
        'victimId' => $victimId,
      ]));
    }
  }
}
