<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\GameFramework\Actions\CheckAction;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;

trait EventTrait
{
  /*
   * stNewEvent: Activate new event and add resolveEffect atom if needed
   */
  public function stNewEvent()
  {
    $ctx = Stack::getCtx();
    $player = Players::get($ctx['pId']);
    $eventCard = EventCards::next();
    Notifications::newEvent($eventCard, EventCards::getNext());
    Rules::setNewTurnRules($player, $eventCard);

    if ($eventCard->getEffect() === EFFECT_INSTANT) {
      $eventCard->resolveEffect($player);
    }
    // Maybe Suzy has no cards in hand? Checked last, so that she draws before the new card takes effect
    Players::getLivingPlayers()->map(function ($player) {
      $player->checkHand();
    });
    Notifications::updateDistances();
    Stack::finishState();
  }

  /*
   * stResolveEventEffect: Resolves start-of-turn event effect
   * This applies to resurrection effects and all others which might happen before Jail/Dynamite
   */
  public function stResolveEventStartOfTurnEffect()
  {
    $eventCard = EventCards::getActive();
    if ($eventCard && $eventCard->getEffect() === EFFECT_STARTOFTURN) {
      $ctx = Stack::getCtx();
      $player = Players::get($ctx['pId']);
      if ($eventCard->isResurrectionEffect() === $player->isUnconscious()) { // resurrect + dead or normal effect + alive
        $eventCard->resolveEffect($player);
      } elseif ($player->isUnconscious()) { // dead but this is not a resurrection
        Stack::removePlayerAtoms($ctx['pId']);
      } // do not resolve any effects when resurrection is combined with alive player
    }
    Stack::finishState();
  }

  /*
   * stResolveEventBeforePhaseOneEffect: Resolves start-of-turn event effect before phase one (after Jail/Dynamite)
   */
  public function stResolveEventBeforePhaseOneEffect()
  {
    $eventCard = EventCards::getActive();
    if ($eventCard && $eventCard->getEffect() === EFFECT_BEFORE_PHASE_ONE) {
      $ctx = Stack::getCtx();
      $player = Players::get($ctx['pId']);
      $eventCard->resolveEffect($player);
    }
    Stack::finishState();
  }

  #[CheckAction(false)]
  public function actAgreedToDisclaimer(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Players::getCurrent()->agreeToDisclaimer();
  }
}