<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class BillNoface extends Player
{
  public function __construct($row = null)
  {
    $this->character = BILL_NOFACE;
    $this->character_name = unreleased('Bill Noface');
    $this->text = [unreleased('During phase 1 of his turn, he draws 1 card, plus 1 card for each life point he has lost.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function defaultCardsToDraw(): int
  {
    return 1 + $this->bullets - $this->hp;
  }

  public function isPhaseOneDrawByAbility(): bool
  {
    return Rules::isAbilityAvailable();
  }

  /** The cards are counted only when he draws them: a Dynamite or an event can hurt him before that */
  public function getPhaseOneRules($defaultAmount, $isAbilityAvailable = true)
  {
    if (!$isAbilityAvailable) {
      return parent::getPhaseOneRules($defaultAmount);
    }
    return [
      RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => 0,
      RULE_PHASE_ONE_PLAYER_ABILITY_DRAW => true,
      RULE_PHASE_ONE_CARDS_DRAW_END => 0,
    ];
  }

  public function drawCardsPhaseOne()
  {
    if (Stack::getCtx()['storeResult'] ?? false) {
      // Law Of The West shows the second card and sees to the rest
      Stack::updatePhaseOneAtomAfterAction($this->drawCards(1, byAbility: true)->getIds());
      return;
    }
    $eventCard = EventCards::getActive();
    $this->drawCards($eventCard ? $eventCard->getPhaseOneAmountOfCardsToDraw($this) : $this->defaultCardsToDraw(), byAbility: true);
  }
}
