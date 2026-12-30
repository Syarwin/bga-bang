<?php
namespace Bga\Games\Bang\Cards;
use Bga\Games\Bang\Models\Player;

class Indians extends \Bga\Games\Bang\Models\BrownCard
{
  public function __construct($id = null, $copy = '')
  {
    parent::__construct($id, $copy);
    $this->type = CARD_INDIANS;
    $this->name = clienttranslate('Indians!');
    $this->text = clienttranslate('All other players discard a BANG! or lose 1 life point.');
    $this->symbols = [[$this->text]];
    $this->copies = [
      BASE_GAME => ['KD', 'AD'],
      HIGH_NOON => [],
      DODGE_CITY => ['5D'],
    ];
    $this->effect = [
      'type' => OTHER,
      'range' => 0,
      'impacts' => ALL_OTHER,
    ];
  }

  /**
   * @param Player $player
   * @param array $args
   * @return void
   */

  public function play($player, $args)
  {
    parent::play($player, $args);
    $ids = $player->getOrderedOtherPlayers();
    $player->attack($this, $ids);
  }

  public function getReactionOptions($player)
  {
    return $player->getBangCards();
  }

  public function pass($player)
  {
    $player->loseLife();
  }

  public function react($card, $player)
  {
    $player->discardCard($card);
  }
}
