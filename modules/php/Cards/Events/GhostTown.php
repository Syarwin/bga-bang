<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\AbstractEventCard;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\VeraCopy;

class GhostTown extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_GHOST_TOWN;
    $this->name = clienttranslate('Ghost Town');
    $this->text = clienttranslate('During their turn, eliminated players return to the game as ghosts. They draw 3 cards instead of 2, and they cannot die. At the end of their turn, they are eliminated again');
    $this->effect = EFFECT_STARTOFTURN;
    $this->expansion = HIGH_NOON;
  }

  public function resolveEffect(?Player $player = null): void
  {
    $stack = [ST_PRE_PHASE_ONE, ST_PHASE_ONE_SETUP, ST_PLAY_CARD, ST_DISCARD_EXCESS, ST_END_OF_TURN];
    $atom = Stack::newAtom(ST_PRE_ELIMINATE_DISCARD, [
      'type' => 'eliminate',
      'src' => '',
      'pId' => Players::getActive()->getId(),
      'forceEliminate' => true,
    ]);
    Stack::setup($stack);
    Stack::insertAfter($atom, 5); // Between ST_DISCARD_EXCESS and ST_END_OF_TURN to ensure death
    VeraCopy::queueChoice($player);
    $player->resurrect();
    Notifications::updateDistances();
  }

  public function getPhaseOneAmountOfCardsToDraw(Player $player): int
  {
    return Players::getActive()->getHp() <= 0 ? max(3, $player->defaultCardsToDraw()) : $player->defaultCardsToDraw();
  }

  public function isResurrectionEffect(?Player $player = null): bool
  {
    return true;
  }
}
