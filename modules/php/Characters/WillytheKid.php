<?php
namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;

class WillytheKid extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = WILLY_THE_KID;
    $this->character_name = clienttranslate('Willy the Kid');
    $this->text = [clienttranslate('He can play any number of BANG! during his turn.')];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function hasUnlimitedBangs()
  {
    return Rules::isAbilityAvailable() || parent::hasUnlimitedBangs();
  }
}
