<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Models;

use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Rules\GreenCards;

/*
 * GreenCard: put in front of its player like a blue card, discarded from there for its effect in a later turn
 */
class GreenCard extends AbstractCard
{
  public function getColor()
  {
    return GREEN;
  }

  public function isEquipment()
  {
    return true;
  }

  public function getPlayOptions($player)
  {
    $isPlayable = Rules::isCanPlayBlueGreenCards() && !$player->hasCardCopyInPlay($this);
    return $isPlayable ? ['target_types' => [TARGET_NONE]] : null;
  }

  public function play($player, $args)
  {
    Cards::equip($this->id, $player->getId());
    GreenCards::markPlayed($this->id);
  }
}
