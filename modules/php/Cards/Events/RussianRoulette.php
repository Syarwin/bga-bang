<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Cards\Bang;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractEventCard;
use Bga\Games\Bang\Models\Player;

class RussianRoulette extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_RUSSIAN_ROULETTE;
    $this->name = clienttranslate('Russian Roulette');
    $this->text = clienttranslate('When Russian Roulette enters play, starting from the Sheriff each player discards a Missed!, until one player does not: he loses 2 life points and the Roulette stops.');
    $this->effect = EFFECT_INSTANT;
    $this->expansion = FISTFUL_OF_CARDS;
  }

  public function resolveEffect(?Player $player = null): void
  {
    self::queueRound($player, 0);
  }

  /** Called whenever a player is asked: the last one of a round brings the next, so the Roulette can't run out of rounds */
  public static function queueNextRound(): void
  {
    if ((Stack::getNextState()['type'] ?? null) !== REACT_TYPE_RUSSIAN_ROULETTE) {
      self::queueRound(Players::get(Rules::getCurrentPlayerId()), 1);
    }
  }

  private static function queueRound(Player $first, int $position): void
  {
    foreach (array_reverse(Players::getLivingPlayersStartingWith($first)->toArray()) as $player) {
      $atom = Stack::newAtom(ST_REACT, [
        'pId' => $player->getId(),
        'type' => REACT_TYPE_RUSSIAN_ROULETTE,
        'msgActive' => clienttranslate('${you} must react to a Russian Roulette event with a Missed! or lose 2 life points'),
        'msgInactive' => clienttranslate('${actplayer} must react to a Russian Roulette event with a Missed! or lose 2 life points'),
        'src_name' => (new self())->name,
        // We need this fake id to insert Bart Cassidy (maybe other) effects after RR resolution
        'src' => (new Bang(['id' => 999]))->jsonSerialize(),
        'missedNeeded' => 1,
        'suspended' => true,
      ]);
      Stack::insertAfter($atom, $position);
    }
  }
}
