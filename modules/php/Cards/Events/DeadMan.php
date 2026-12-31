<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Models\AbstractEventCard;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\VeraCopy;

class DeadMan extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_DEAD_MAN;
    $this->name = clienttranslate('Dead Man');
    $this->text = clienttranslate('During his turn, the player who has been eliminated first comes back in play with 2 life points and 2 cards.');
    $this->effect = EFFECT_STARTOFTURN;
    $this->expansion = FISTFUL_OF_CARDS;
  }

  public function resolveEffect(?Player $player = null): void
  {
    if ($player->getId() === Globals::getEliminatedFirstPId()) {
      $stack = [ST_PRE_PHASE_ONE, ST_PHASE_ONE_SETUP, ST_PLAY_CARD, ST_DISCARD_EXCESS, ST_END_OF_TURN];
      Stack::setup($stack);
      VeraCopy::queueChoice($player);
      $player->resurrect(2);
      Notifications::gainedLife($player, 2);
      Notifications::updateDistances();
      $player->drawCards(2);
    }
  }

  public function isResurrectionEffect(?Player $player = null): bool
  {
    if (is_null($player)) return true;
    $eliminatedFirstPId = Globals::getEliminatedFirstPId();
    return $eliminatedFirstPId === 0 || $player->getId() === $eliminatedFirstPId;
  }
}
