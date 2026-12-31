<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class TequilaJoe extends Player
{
  public function __construct($row = null)
  {
    $this->character = TEQUILA_JOE;
    $this->character_name = unreleased('Tequila Joe');
    $this->text = [unreleased('Each time he plays a Beer, he regains 2 life points instead of 1.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function getBeerLifePoints(): int
  {
    return Rules::isAbilityAvailable() ? 2 : parent::getBeerLifePoints();
  }
}
