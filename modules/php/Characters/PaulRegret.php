<?php
namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class PaulRegret extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = PAUL_REGRET;
    $this->character_name = clienttranslate('Paul Regret');
    $this->text = [clienttranslate('All players see him at a distance +1')];
    $this->bullets = 3;
    parent::__construct($row);
  }

  public function getDistanceTo(Player $enemy): int
  {
    return parent::getDistanceTo($enemy) + (Rules::isAbilityAvailable() ? 1 : 0);
  }
}
