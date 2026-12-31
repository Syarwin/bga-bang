<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Managers\Rules;

class VultureSam extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = VULTURE_SAM;
    $this->character_name = clienttranslate('Vulture Sam');
    $this->text = [
      clienttranslate('Whenever a character is eliminated from the play, he takes all the cards of that player.'),
    ];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function onPlayerPreEliminated($player)
  {
    if (Rules::isAbilityAvailable()) {
      // TODO send a single notification?
      foreach ($player->getHand() as $card) {
        $this->takeByAbility($player, $card, false);
      }
      foreach ($player->getCardsInPlay() as $card) {
        $this->takeByAbility($player, $card, true);
      }
    }
  }
}
