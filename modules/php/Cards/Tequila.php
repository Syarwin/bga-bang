<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Players;

class Tequila extends \Bga\Games\Bang\Models\BrownCard
{
  protected bool $needsAnotherCard = true;

  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_TEQUILA;
    $this->name = unreleased('Tequila');
    $this->text = unreleased('Discard another card with it: any player regains one life point');
    $this->symbols = [[SYMBOL_ADDITIONAL_CARD, SYMBOL_LIFEPOINT, SYMBOL_ANY]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['9C'],
    ];
    $this->effect = [
      'type' => LIFE_POINT_MODIFIER,
      'amount' => 1,
      'impacts' => ANY,
    ];
  }

  public function play($player, $args)
  {
    $target = Players::get($args['player']);
    if ($target->getHp() === $target->getBullets()) {
      Notifications::tell(unreleased('Tequila had no effect because ${player_name} has maximum amount of life points'), ['player' => $target]);
    }
    parent::play($player, $args);
  }
}
