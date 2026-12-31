<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;

class PatBrennan extends Player
{
  /** Before the id of a card in play: a bare number is a player for Jesse Jones */
  private const CARD_OPTION = 'card';

  public function __construct($row = null)
  {
    $this->character = PAT_BRENNAN;
    $this->character_name = unreleased('Pat Brennan');
    $this->text = [unreleased('Instead of drawing cards during phase 1 of his turn, he may take one card in play in front of any player.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function getPhaseOneRules($defaultAmount, $isAbilityAvailable = true)
  {
    if (!$isAbilityAvailable) {
      return parent::getPhaseOneRules($defaultAmount);
    }
    return [
      RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => 0,
      RULE_PHASE_ONE_PLAYER_ABILITY_DRAW => true,
      RULE_PHASE_ONE_CARDS_DRAW_END => $defaultAmount,
    ];
  }

  public function drawCardsPhaseOne()
  {
    if ($this->getOwnersOfCardsInPlay() === []) {
      $this->tellLawOfTheWest([]);
      return;
    }
    Stack::insertOnTop(Stack::newAtom(ST_ACTIVE_DRAW_CARD, [
      'pId' => $this->id,
      'storeResult' => Stack::getCtx()['storeResult'] ?? false,
    ]));
  }

  public function argDrawCard()
  {
    $cards = array_map(fn(int $id) => self::CARD_OPTION . $id, array_keys($this->getOwnersOfCardsInPlay()));
    return ['options' => [Rules::getDrawOrDiscardCardsLocation(LOCATION_DECK), ...$cards]];
  }

  public function useAbility($args = null)
  {
    if (in_array($args['selected'], [LOCATION_DECK, LOCATION_DISCARD], true)) {
      // The usual cards come at the end of phase 1
      $this->tellLawOfTheWest([]);
      return;
    }
    $cardId = (int) substr($args['selected'], strlen(self::CARD_OPTION));
    $victim = Players::get($this->getOwnersOfCardsInPlay()[$cardId]);
    $card = Cards::get($cardId);
    Cards::stole($card, $this);
    Notifications::stoleCard($this, $victim, $card, true, byAbility: true);
    Rules::amendRules([RULE_PHASE_ONE_CARDS_DRAW_END => EventCards::getActive()?->getExtraPhaseOneCards() ?? 0]);
    // There is no second card to show
    $this->tellLawOfTheWest([$cardId, 0]);
  }

  /** Returns card id => player id */
  private function getOwnersOfCardsInPlay(): array
  {
    $owners = [];
    foreach (Players::getLivingPlayers() as $player) {
      $owners += array_fill_keys($player->getCardsInPlay()->getIds(), $player->getId());
    }
    return $owners;
  }

  private function tellLawOfTheWest(array $drawnIds): void
  {
    if (Stack::getCtx()['storeResult'] ?? false) {
      Stack::updatePhaseOneAtomAfterAction($drawnIds);
    }
  }
}
