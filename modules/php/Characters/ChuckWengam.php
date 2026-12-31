<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class ChuckWengam extends Player
{
  public function __construct($row = null)
  {
    $this->character = CHUCK_WENGAM;
    $this->character_name = unreleased('Chuck Wengam');
    $this->text = [unreleased('During his turn, he may lose 1 life point to draw 2 cards, but never his last one.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function getHandOptions()
  {
    $options = parent::getHandOptions();
    if ($this->hasLifePointToSpare() && Rules::isAbilityAvailable()) {
      $options['character'] = CHUCK_WENGAM;
    }
    return $options;
  }

  /** A ghost lives without any, so it may lose the last one too [H24] */
  private function hasLifePointToSpare(): bool
  {
    return $this->hp > ($this->livingStatus === LIVING_DEAD ? 0 : 1);
  }

  public function useAbility($args = null)
  {
    $this->loseLife();
    $this->drawCards(2, byAbility: true);
  }
}
