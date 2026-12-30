<?php
namespace Bga\Games\Bang\Models;

/*
 * BrownCard: class to handle brown card
 */
class BrownCard extends AbstractCard
{
  use CardEffectTrait;

  /** The "discard another card" symbol: it takes another card of the hand to play this one */
  protected bool $needsAnotherCard = false;

  public function getColor()
  {
    return BROWN;
  }
  public function isAction()
  {
    return true;
  }

  public function getPlayOptions(Player $player)
  {
    $options = $this->getEffectOptions($player);
    if (!$this->needsAnotherCard || is_null($options)) {
      return $options;
    }
    $otherCards = array_values(array_diff($player->getHand()->getIds(), [$this->id]));
    return $otherCards === [] ? null : $this->withCardsToTake($player, $options + ['additional_cards' => $otherCards], 2);
  }

  public function play(Player $player, array $args): void
  {
    $this->playEffect($player, $args);
  }
}
