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
  use CardEffectTrait;

  public function getColor()
  {
    return GREEN;
  }

  public function getUIData(): array
  {
    return parent::getUIData() + ['isGreen' => true];
  }

  public function isEquipment()
  {
    return true;
  }

  public function getPlayOptions(Player $player)
  {
    $isPlayable = Rules::isCanPlayBlueGreenCards() && !$player->hasCardCopyInPlay($this);
    return $isPlayable ? ['target_types' => [TARGET_NONE]] : null;
  }

  public function play(Player $player, array $args): void
  {
    Cards::equip($this->id, $player->getId());
    GreenCards::markPlayed($this->id);
  }

  /** The options of the card once it is in play and ready, null if it can't be used in its owner's turn */
  public function getUseOptions(Player $player): ?array
  {
    $options = $this->getEffectOptions($player);
    return is_null($options) ? null : $this->withCardsToTake($player, $options, 1);
  }

  public function use(Player $player, array $args): void
  {
    $this->playEffect($player, $args);
  }
}
