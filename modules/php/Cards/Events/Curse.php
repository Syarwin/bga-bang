<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Models\AbstractEventCard;

class Curse extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_CURSE;
    $this->name = clienttranslate('Curse');
    $this->text = clienttranslate('The suit of all cards is Spades');
    $this->effect = EFFECT_PERMANENT;
    $this->expansion = HIGH_NOON;
  }

  /**
   * {@inheritDoc}
   */
  public function getSuitOverride(): ?string
  {
    return 'S';
  }
}
