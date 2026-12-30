<?php
namespace Bga\Games\Bang\Cards;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Models\Player;

class GeneralStore extends \Bga\Games\Bang\Models\BrownCard
{
  public function __construct($id = null, $copy = '')
  {
    parent::__construct($id, $copy);
    $this->type = CARD_GENERAL_STORE;
    $this->name = clienttranslate('General Store');
    $this->text = clienttranslate('Reveal as many cards as players left. Each player chooses one, starting with you');
    $this->symbols = [[clienttranslate('Reveal as many card as players. Each player draws one.')]];
    $this->copies = [
      BASE_GAME => ['9C', 'QS'],
      HIGH_NOON => [],
      DODGE_CITY => ['AS'],
    ];
    $this->effect = ['type' => OTHER];
  }

  public function play(Player $player, array $args): void
  {
    parent::play($player, $args);
    $players = Players::getLivingPlayerIdsStartingWith($player);
    Cards::drawForLocation(LOCATION_SELECTION, count($players));
    $player->prepareSelection($this, $players, false, 1);
  }

  public function react($card, $player)
  {
    Cards::move($card->getId(), LOCATION_HAND, $player->getId());
    Notifications::chooseCard($player, $card);
  }
}
