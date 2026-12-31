<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;

class MollyStark extends Player
{
  public function __construct($row = null)
  {
    $this->character = MOLLY_STARK;
    $this->character_name = unreleased('Molly Stark');
    $this->text = [
      unreleased('Each time she plays or discards a Missed!, Beer or BANG! when it is not her turn, she draws a card.'),
      unreleased('In a Duel, she draws them when it is over.'),
    ];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  /** Any card of her hand counts, a Dodge too [H2] */
  public function onHandCardUsedToReact(AbstractCard $card): void
  {
    if ($this->id === Rules::getCurrentPlayerId() || !Rules::isAbilityAvailable()) {
      return;
    }
    if ((Stack::getCtx()['type'] ?? null) === REACT_TYPE_DUEL) {
      Stack::insertAfterCardResolution(Stack::newAtom(ST_TRIGGER_ABILITY, ['pId' => $this->id, 'amount' => 1]));
    } else {
      $this->drawCards(1, byAbility: true);
    }
  }

  public function useAbility($args = null)
  {
    $this->drawCards($args['amount'], byAbility: true);
  }
}
