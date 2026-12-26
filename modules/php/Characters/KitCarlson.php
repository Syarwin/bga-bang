<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Rules;

class KitCarlson extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = KIT_CARLSON;
    $this->character_name = clienttranslate('Kit Carlson');
    $this->text = [
      clienttranslate(
        'During phase 1 of his turn, he looks at the top three cards of the deck: he chooses 2 to draw, and puts the other one back on the top of the deck, face down.'
      ),
    ];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function drawCardsPhaseOne()
  {
    $location = Rules::getDrawOrDiscardCardsLocation(LOCATION_DECK);
    $cards = Cards::drawForLocation(LOCATION_SELECTION, 3, $location);
    Notifications::drawCards($this, $cards, $location === LOCATION_DISCARD, $location, true, true);
    if ($location === LOCATION_DISCARD && $cards->count() < 3) {
      // No more cards in discard, draw others from the deck
      $deckCards = Cards::drawForLocation(LOCATION_SELECTION, 3 - $cards->count(), LOCATION_DECK, false);
      Notifications::drawCards($this, $deckCards, false, LOCATION_DECK, true, true);
    }
    $eventCard = EventCards::getActive();
    $amountToDraw = $eventCard ? $eventCard->getPhaseOneAmountOfCardsToDraw($this) : $this->defaultCardsToDraw();
    $this->prepareSelection($this, [$this->id], true, $amountToDraw);
  }

  public function useAbility($args = null)
  {
    $location = Rules::getDrawOrDiscardCardsLocation(LOCATION_DECK);

    // Put remaining cards on deck
    $rest = Cards::getSelection()->filter(function ($card) use ($args) {
      return !in_array($card->getId(), $args);
    });
    if ($rest) {
      $this->putCardsBack(array_reverse($rest->toArray()), $location);
    }
    $this->putCardsBack(Cards::getMany($args)->toArray(), $location);

    $ctx = Stack::getCtx();
    if (isset($ctx['storeResult']) && $ctx['storeResult']) {
      Stack::updatePhaseOneAtomAfterAction([]);
    }
  }

  public function abandonSelection(array $ctx): void
  {
    if (($ctx['src']['characterId'] ?? null) !== KIT_CARLSON) {
      parent::abandonSelection($ctx);
      return;
    }
    $cards = array_reverse(Cards::getSelection()->toArray());
    $this->putCardsBack($cards, Rules::getDrawOrDiscardCardsLocation(LOCATION_DECK));
  }

  private function putCardsBack($cards, $location)
  {
    foreach ($cards as $card) {
      if ($location === LOCATION_DECK) {
        Cards::putOnDeck($card->getId());
        Notifications::discardedCardToDeck($this, $card, true);
      } else {
        Cards::play($card->getId());
        Notifications::discardedCard($this, $card, true);
      }
    }
  }

  public function getPhaseOneRules($defaultAmount, $isAbilityAvailable = true)
  {
    if ($isAbilityAvailable) {
      return [
        RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => 0,
        RULE_PHASE_ONE_PLAYER_ABILITY_DRAW => true,
        RULE_PHASE_ONE_CARDS_DRAW_END => $defaultAmount
      ];
    } else {
      return parent::getPhaseOneRules($defaultAmount);
    }
  }
}
