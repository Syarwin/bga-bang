<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Models\AbstractEventCard;

class Reverend extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_REVEREND;
    $this->name = clienttranslate('The Reverend');
    $this->text = clienttranslate('Players cannot play any Beer cards');
    $this->effect = EFFECT_PERMANENT;
    $this->expansion = HIGH_NOON;
  }

  public function isBeerAvailable()
  {
    return false;
  }
}
