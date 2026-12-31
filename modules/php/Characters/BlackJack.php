<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;

class BlackJack extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = BLACK_JACK;
    $this->character_name = clienttranslate('Black Jack');
    $this->text = [
      clienttranslate(
        'During phase 1 of his turn, he must show the second card he draws: if it’s Heart or Diamonds, he draws one additional card.'
      ),
    ];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function drawCardsPhaseOne()
  {
    // Draw one visible
    $cards = $this->drawCards(1, true, byAbility: true);

    // If heart or diamond => draw again a private one
    $card = $cards->first();
    $suitOverrideInfo = Rules::getSuitOverrideInfo($card, ['H', 'D']);
    if ($suitOverrideInfo['eventChangedResult']) {
      $msg = $suitOverrideInfo['flipSuccessful']
        ? clienttranslate('Black Jack effect was successful because of ${event_name}')
        : clienttranslate('Black Jack effect failed because of ${event_name}');
      Notifications::tell($msg, $suitOverrideInfo);
    }

    if ($suitOverrideInfo['flipSuccessful']) {
      $this->drawCards(1, byAbility: true);
    }
    $this->onChangeHand();

    $ctx = Stack::getCtx();
    if (isset($ctx['storeResult']) && $ctx['storeResult']) {
      // We put 0 as a first id because we know the only card which needs this is Law Of The West,
      // and it won't care about the first one but just a second. If this ever changes - we need a real first card id
      Stack::updatePhaseOneAtomAfterAction([0, $card->getId()]);
    }
  }

  public function getPhaseOneRules($defaultAmount, $isAbilityAvailable = true)
  {
    if ($defaultAmount === 1 || !$isAbilityAvailable) {
      return parent::getPhaseOneRules($defaultAmount);
    } else {
      return [
        RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => 1,
        RULE_PHASE_ONE_PLAYER_ABILITY_DRAW => true,
        RULE_PHASE_ONE_CARDS_DRAW_END => $defaultAmount - 2
      ];
    }
  }
}
