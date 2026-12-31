<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class SeanMallory extends Player
{
  public function __construct($row = null)
  {
    $this->character = SEAN_MALLORY;
    $this->character_name = unreleased('Sean Mallory');
    $this->text = [unreleased('In phase 3 of his turn, he can hold up to 10 cards in his hand.')];
    $this->bullets = 3;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function getMaxCards(): int
  {
    return Rules::isAbilityAvailable() ? 10 : parent::getMaxCards();
  }
}
