<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class PixiePete extends Player
{
  public function __construct($row = null)
  {
    $this->character = PIXIE_PETE;
    $this->character_name = unreleased('Pixie Pete');
    $this->text = [unreleased('During phase 1 of his turn, he draws 3 cards instead of 2.')];
    $this->bullets = 3;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function defaultCardsToDraw(): int
  {
    return 3;
  }

  public function isPhaseOneDrawByAbility(): bool
  {
    return Rules::isAbilityAvailable();
  }
}
