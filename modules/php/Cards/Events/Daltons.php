<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\AbstractEventCard;
use Bga\Games\Bang\Models\Player;

class Daltons extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_DALTONS;
    $this->name = clienttranslate('The Daltons');
    $this->text = clienttranslate('When The Daltons enter play, each player who has any blue cards in front of him, chooses one of them and discards it');
    $this->effect = EFFECT_INSTANT;
    $this->expansion = HIGH_NOON;
  }

  public function resolveEffect(?Player $player = null): void
  {
    $players = Players::getLivingPlayersStartingWith($player);
    $playersWithBlueCards = $players->filter(function ($player) {
      return !$player->getBlueCardsInPlay()->empty();
    });

    foreach (array_reverse($playersWithBlueCards->toArray()) as $player) {
      $atom = Stack::newSimpleAtom(ST_DISCARD_BLUE_CARD, $player->getId());
      Stack::insertOnTop($atom);
    }
  }
}
