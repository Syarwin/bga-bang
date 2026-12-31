<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Models\AbstractEventCard;
use Bga\Games\Bang\Models\Player;

class Thirst extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_THIRST;
    $this->name = clienttranslate('Thirst');
    $this->text = clienttranslate('Each player only draws his first card, not the second one, during phase 1 of his turn');
    $this->effect = EFFECT_PHASE_ONE;
    $this->expansion = HIGH_NOON;
  }

  public function getPhaseOneAmountOfCardsToDraw(Player $player): int
  {
    // Dodge City FAQ Q13: only the second card is lost, those after it are drawn
    return max(1, $player->defaultCardsToDraw() - 1);
  }
}
