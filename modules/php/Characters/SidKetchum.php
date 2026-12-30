<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;

class SidKetchum extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = SID_KETCHUM;
    $this->character_name = clienttranslate('Sid Ketchum');
    $this->text = [clienttranslate('He may discard 2 cards to regain 1 life point')];
    $this->bullets = 4;
    parent::__construct($row);
  }

  protected function addAbility($t)
  {
    if ($this->countHand() > 1 && Rules::isAbilityAvailable()) {
      $t['character'] = SID_KETCHUM;
    }
    return $t;
  }

  private function addAbilityWhenHurt($t)
  {
    return $this->hp < $this->bullets ? $this->addAbility($t) : $t;
  }

  public function getHandOptions($lastCardOnly = false)
  {
    return $this->addAbility(parent::getHandOptions());
  }

  public function getBeerOptions()
  {
    return $this->addAbility(parent::getBeerOptions());
  }

  public function getDefensiveOptions(): array
  {
    return $this->addAbilityWhenHurt(parent::getDefensiveOptions());
  }

  public function getBangCards($options = [])
  {
    return $this->addAbilityWhenHurt(parent::getBangCards($options));
  }

  public function useAbility($args = null)
  {
    Notifications::tell(
      clienttranslate('${player_name} uses the ability of Sid Ketchum by discarding 2 cards to regain 1 life point'),
      ['player_name' => $this->name]
    );

    Cards::discardMany($args);
    if (Globals::getIsMustPlayCard() && in_array(Globals::getMustPlayCardId(), $args)) {
      Globals::setIsMustPlayCard(false);
      Globals::setMustPlayCardId(0);
    }
    Notifications::discardedCards($this, $args);
    $this->gainLife();
    $this->addRevivalAtomOrEliminate();
  }
}
