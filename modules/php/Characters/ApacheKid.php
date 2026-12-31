<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;

class ApacheKid extends Player
{
  public function __construct($row = null)
  {
    $this->character = APACHE_KID;
    $this->character_name = unreleased('Apache Kid');
    $this->text = [unreleased('Diamonds played by other players have no effect on him, except during a Duel.')];
    $this->bullets = 3;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function isAffectedBy(AbstractCard $card, Player $by): bool
  {
    return $by->getId() === $this->id || !Rules::isAbilityAvailable() || Rules::getSuit($card) !== 'D';
  }
}
