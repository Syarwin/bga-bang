<?php
namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Models\Player;

/** While she copies somebody she is an instance of that character's class: Players::cast() */
class VeraCuster extends Player
{
  public function __construct($row = null)
  {
    $this->character = VERA_CUSTER;
    $this->character_name = unreleased('Vera Custer');
    $this->text = [unreleased('At the beginning of her turn, she chooses another character in play and has the same ability until her next turn.')];
    $this->bullets = 3;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }
}
