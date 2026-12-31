<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;

class SuzyLafayette extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = SUZY_LAFAYETTE;
    $this->character_name = clienttranslate('Suzy Lafayette');
    $this->text = [clienttranslate('As soon as she has no cards in her hand, she draws a card from the draw pile.')];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function checkHand()
  {
    if ($this->getHand()->count() == 0 && Rules::isAbilityAvailable() && $this->hp > 0) {
      $ctx = Stack::getCtx();
      $newAtom = Stack::newSimpleAtom(ST_TRIGGER_ABILITY, $this);
      $needsSecondMissed = $ctx['state'] === ST_REACT && isset($ctx['missedNeeded']) && $ctx['missedNeeded'] > 1;
      if ($needsSecondMissed || $ctx['state'] === ST_NEW_EVENT) {
        Stack::insertOnTop($newAtom);
      } else {
        Stack::insertAfterCardResolution($newAtom, false);
      }
    }
  }

  public function useAbility($args = null)
  {
    if ($this->getHand()->count() == 0) {
      $this->drawCards(1, byAbility: true);
    }
  }

  /**
   * {{@inheritDoc}}
   */
  public function getDefensiveOptions(): array
  {
    $options = parent::getDefensiveOptions();
    $hand = $this->getHand()->getIds();
    if (count($hand) == 1 && in_array($options['cards'][0]['id'] ?? null, $hand)) {
      $options['cards'][0]['amount'] = 1;
    }

    return $options;
  }
}
