<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;

class BartCassidy extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = BART_CASSIDY;
    $this->character_name = clienttranslate('Bart Cassidy');
    $this->text = [clienttranslate('Each time he loses a life point, he immediately draws a card from the deck.')];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function loseLife($amount = 1)
  {
    // Queued first, so that dying or saving himself with a Beer comes before the draw
    if (Rules::isAbilityAvailable()) {
      Stack::insertAfterCardResolution(Stack::newAtom(ST_TRIGGER_ABILITY, [
        'pId' => $this->id,
        'amount' => $amount,
      ]), false);
    }
    parent::loseLife($amount);
  }

  public function useAbility($ctx = null)
  {
    $this->drawCards($ctx['amount'], byAbility: true);
  }
}
