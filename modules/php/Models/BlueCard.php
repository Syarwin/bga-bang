<?php
namespace Bga\Games\Bang\Models;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;

/*
 * BlueCard:  class to handle blue cards
 */
class BlueCard extends AbstractCard
{
  public function getColor()
  {
    return BLUE;
  }

  public function isEquipment()
  {
    return true;
  }

  public function getPlayOptions(Player $player)
  {
    foreach ($player->getCardsInPlay() as $card) {
      if ($card->type == $this->type) {
        return null;
      }
    }
    return Rules::isCanPlayBlueGreenCards() ? ['target_types' => [TARGET_NONE]] : null;
  }

  public function play(Player $player, array $args): void
  {
    Cards::equip($this->id, $player->getId());
  }
}
