<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Models\AbstractEventCard;
use Bga\Games\Bang\Models\Player;

class Hangover extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_HANGOVER;
    $this->name = clienttranslate('Hangover');
    $this->text = clienttranslate('All characters lose their special abilities');
    $this->effect = EFFECT_PERMANENT;
    $this->expansion = HIGH_NOON;
  }

  public function getPhaseOneAmountOfCardsToDraw(Player $player): int
  {
    return 2;
  }

  public function isAbilityAvailable()
  {
    return false;
  }
}
