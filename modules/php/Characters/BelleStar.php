<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Models\Player;

/** Her ability is about the others' cards: Player::areCardsInPlayActive() */
class BelleStar extends Player
{
  public function __construct($row = null)
  {
    $this->character = BELLE_STAR;
    $this->character_name = unreleased('Belle Star');
    $this->text = [unreleased('During her turn, cards in play in front of other players have no effect.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }
}
