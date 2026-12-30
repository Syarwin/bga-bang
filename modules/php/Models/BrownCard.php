<?php
namespace Bga\Games\Bang\Models;

/*
 * BrownCard: class to handle brown card
 */
class BrownCard extends AbstractCard
{
  use CardEffectTrait;

  public function getColor()
  {
    return BROWN;
  }
  public function isAction()
  {
    return true;
  }

  public function getPlayOptions($player)
  {
    return $this->getEffectOptions($player);
  }

  public function play($player, $args)
  {
    $this->playEffect($player, $args);
  }
}
