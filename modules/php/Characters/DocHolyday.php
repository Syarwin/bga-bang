<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\AbilityUses;

class DocHolyday extends Player
{
  private const CARDS_TO_DISCARD = 2;

  public function __construct($row = null)
  {
    $this->character = DOC_HOLYDAY;
    $this->character_name = unreleased('Doc Holyday');
    $this->text = [unreleased('Once in his turn, he may discard 2 cards from his hand for a Bang to a player in range.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function getHandOptions()
  {
    $options = parent::getHandOptions();
    $cardIds = array_values($this->getHand()->getIds());
    $unaffectedBy = $this->getCardsWithoutEffect(array_diff($this->getPlayersInRange(), [$this->id]));
    $targets = array_keys(array_filter($unaffectedBy, fn(array $ids) => count($ids) < count($cardIds)));
    $isPossible = count($cardIds) >= self::CARDS_TO_DISCARD && $targets !== [];
    if ($isPossible && Rules::isAbilityAvailable() && AbilityUses::count($this->id) === 0) {
      $options['character'] = DOC_HOLYDAY;
      $options['ability'] = ['card_ids' => $cardIds, 'amount' => self::CARDS_TO_DISCARD, 'targets' => $targets];
      $unaffectedBy = array_filter(array_intersect_key($unaffectedBy, array_flip($targets)));
      if ($unaffectedBy !== []) {
        $options['ability']['unaffected_by'] = $unaffectedBy;
      }
    }
    return $options;
  }

  /** Returns player id => ids of the hand cards that don't work on that player */
  private function getCardsWithoutEffect(array $playerIds): array
  {
    $result = [];
    foreach ($playerIds as $pId) {
      $target = Players::get($pId);
      $cards = $this->getHand()->filter(fn(AbstractCard $card) => !$target->isAffectedBy($card, $this));
      $result[$pId] = array_values($cards->getIds());
    }
    return $result;
  }

  public function useAbility($args = null)
  {
    AbilityUses::add($this->id);
    Notifications::tell(unreleased('${player_name} uses the ability of Doc Holyday to shoot at ${player_name2}'), [
      'player' => $this,
      'player2' => Players::get($args['player']),
    ]);
    $cards = array_map(fn(int $id) => Cards::get($id), $args['cards']);
    Cards::discardMany($args['cards']);
    Notifications::discardedCards($this, $args['cards']);
    $this->onChangeHand();
    Stack::insertOnTop(['pId' => $args['player']] + $this->getAtomForTheShot($cards));
  }

  private function getAtomForTheShot(array $cards): array
  {
    // The rulebook lets one card that is not a Diamond do for Apache Kid
    $source = array_find($cards, fn(AbstractCard $card) => $card->getSuit() !== 'D') ?? $cards[0];
    $atom = $this->getReactAtomForAttack($source, null, false);
    // Whatever the card is, it is answered like a BANG!
    $atom['src']['type'] = CARD_BANG;
    $atom['src_name'] = unreleased('the ability of Doc Holyday');
    return $atom;
  }
}
