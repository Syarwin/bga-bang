<?php
namespace Bga\Games\Bang\Cards;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Rules;

class Barrel extends \Bga\Games\Bang\Models\BlueCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_BARREL;
    $this->name = clienttranslate('Barrel');
    $this->text = clienttranslate("Reveal top card from the deck when you're attacked. If it's a heart it's a miss.");
    $this->symbols = [[SYMBOL_DRAW_HEART, SYMBOL_MISSED]];
    $this->copies = [
      BASE_GAME => ['QS', 'KS'],
      HIGH_NOON => [],
      DODGE_CITY => ['AC'],
    ];
    $this->effect = ['type' => DEFENSIVE];
  }

  public function wasPlayed()
  {
    $atom = Stack::top();
    return isset($atom['used']) && in_array($this->type, $atom['used']);
  }

  public function activate($player, $args = [])
  {
    Notifications::useCard($player, $this);
    Stack::suspendCtx();
    $player->addFlipAtom($this);
  }

  public function resolveFlipped($card, $player)
  {
    $missedNeeded = Stack::top()['missedNeeded'] ?? 1;

    $suitOverrideInfo = Rules::getSuitOverrideInfo($card, 'H');
    if ($suitOverrideInfo['flipSuccessful']) {
      Notifications::flipResult(
        $suitOverrideInfo,
        clienttranslate('Barrel was successful${flipEventMsg}'),
        clienttranslate('Barrel was successful because of ${event_name}')
      );
      $missedNeeded -= 1;
    } else {
      Notifications::flipResult(
        $suitOverrideInfo,
        clienttranslate('Barrel failed${flipEventMsg}'),
        clienttranslate('Barrel failed because of ${event_name}')
      );
    }
    Stack::updateAttackAtomAfterAction($missedNeeded, $this->type);
  }
}
