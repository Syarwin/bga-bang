<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;

class Jourdonnais extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = JOURDONNAIS;
    $this->character_name = clienttranslate('Jourdonnais');
    $this->text = [clienttranslate('Whenever he is the target of a BANG!, he may draw!: on a Heart, he is missed.')];
    $this->bullets = 4;
    parent::__construct($row);
  }

  protected function abilityHaveBeenUsed()
  {
    $atom = Stack::top();
    return isset($atom['used']) && in_array($this->character, $atom['used']);
  }

  public function getDefensiveOptions(): array
  {
    $res = parent::getDefensiveOptions();

    if (!$this->abilityHaveBeenUsed() && Rules::isAbilityAvailable()) {
      $res['character'] = $this->character;
    }
    return $res;
  }

  public function useAbility($args = null)
  {
    Cards::drawForLocation(LOCATION_FLIPPED, 1);
    Stack::suspendCtx();
    $this->addResolveFlippedAtom($this);
  }

  public function resolveFlipped($card)
  {
    Notifications::flipCard($this, $card, $this);
    $missedNeeded = Stack::top()['missedNeeded'] ?? 1;

    $suitOverrideInfo = Rules::getSuitOverrideInfo($card, 'H');
    if ($suitOverrideInfo['flipSuccessful']) {
      Notifications::flipResult(
        $suitOverrideInfo,
        clienttranslate('Jourdonnais effect was successful${flipEventMsg}'),
        clienttranslate('Jourdonnais effect was successful because of ${event_name}')
      );
      $missedNeeded -= 1;
    } else {
      Notifications::flipResult(
        $suitOverrideInfo,
        clienttranslate('Jourdonnais effect failed${flipEventMsg}'),
        clienttranslate('Jourdonnais effect failed because of ${event_name}')
      );
    }

    Stack::updateAttackAtomAfterAction($missedNeeded, $this->character);
    $this->notifyAboutAnotherMissed();
  }
}
