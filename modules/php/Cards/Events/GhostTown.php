<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\AbstractEventCard;
use Bga\Games\Bang\Models\Player;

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

  public function resolveEffect($player = null)
  {
    $stack = [ST_PRE_PHASE_ONE, ST_PHASE_ONE_SETUP, ST_PLAY_CARD, ST_DISCARD_EXCESS, ST_END_OF_TURN];
    Stack::setup($stack);
    $atom = Stack::newAtom(ST_PRE_ELIMINATE_DISCARD, [
      'type' => 'eliminate',
      'src' => '',
      'pId' => Players::getActive()->getId(),
      'forceEliminate' => true,
    ]);
    Stack::setup($stack);
    Stack::insertAfter($atom, 5); // Between ST_DISCARD_EXCESS and ST_END_OF_TURN to ensure death
    $player->resurrect();
    Notifications::updateDistances();
  }

  /**
   * @param Player $player
   * @return int
   */
  public function getPhaseOneAmountOfCardsToDraw($player)
  {
    return Players::getActive()->getHp() <= 0 ? 3 : $player->defaultCardsToDraw();
  }

  /**
   * @param null $player
   * @return boolean
   */
  public function isResurrectionEffect($player = null)
  {
    return true;
  }
}
