<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class HerbHunter extends Player
{
  public function __construct($row = null)
  {
    $this->character = HERB_HUNTER;
    $this->character_name = unreleased('Herb Hunter');
    $this->text = [unreleased('Each time another character is eliminated, he draws 2 extra cards.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function onPlayerEliminated(Player $player): void
  {
    if (Rules::isAbilityAvailable() && !$this->isDying()) {
      $this->drawCards(2, byAbility: true);
    }
  }
}
