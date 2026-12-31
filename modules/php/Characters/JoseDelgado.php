<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\AbilityUses;

class JoseDelgado extends Player
{
  private const USES_PER_TURN = 2;

  public function __construct($row = null)
  {
    $this->character = JOSE_DELGADO;
    $this->character_name = unreleased('José Delgado');
    $this->text = [unreleased('Up to twice in his turn, he may discard a blue card from his hand to draw 2 cards.')];
    $this->bullets = 4;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function getHandOptions()
  {
    $options = parent::getHandOptions();
    $blueCards = $this->getHand()->filter(fn($card) => $card->getColor() === BLUE);
    if (!$blueCards->empty() && Rules::isAbilityAvailable() && AbilityUses::count($this->id) < self::USES_PER_TURN) {
      $options['character'] = JOSE_DELGADO;
      $options['ability'] = ['card_ids' => array_values($blueCards->getIds()), 'amount' => 1];
    }
    return $options;
  }

  public function useAbility($args = null)
  {
    AbilityUses::add($this->id);
    $this->discardCard(Cards::get($args['cards'][0]));
    $this->drawCards(2, byAbility: true);
  }
}
