<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Models\AbstractEventCard;

class Judge extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_JUDGE;
    $this->name = clienttranslate('The Judge');
    $this->text = clienttranslate('You cannot play cards in front of you or any other player.');
    $this->effect = EFFECT_PERMANENT;
    $this->expansion = FISTFUL_OF_CARDS;
  }

  public function isCanPlayBlueGreenCards(): bool
  {
    return false;
  }
}
