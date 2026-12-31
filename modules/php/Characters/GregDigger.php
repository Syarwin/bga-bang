<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class GregDigger extends Player
{
  public function __construct($row = null)
  {
    $this->character = GREG_DIGGER;
    $this->character_name = unreleased('Greg Digger');
    $this->text = [unreleased('Each time another character is eliminated, he regains 2 life points.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function onPlayerEliminated(Player $player): void
  {
    if (Rules::isAbilityAvailable() && !$this->isDying()) {
      $this->gainLife(2, byAbility: true);
    }
  }
}
