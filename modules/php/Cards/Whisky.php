<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Models\Player;

class Whisky extends \Bga\Games\Bang\Models\BrownCard
{
  protected bool $needsAnotherCard = true;

  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_WHISKY;
    $this->name = unreleased('Whisky');
    $this->text = unreleased('Discard another card with it to regain two life points');
    $this->symbols = [[SYMBOL_ADDITIONAL_CARD, SYMBOL_LIFEPOINT, SYMBOL_LIFEPOINT]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['QD'],
    ];
    $this->effect = [
      'type' => LIFE_POINT_MODIFIER,
      'amount' => 2,
      'impacts' => NONE,
    ];
  }

  public function getPlayOptions(Player $player)
  {
    $options = parent::getPlayOptions($player);
    if (!is_null($options) && $player->getHp() === $player->getBullets()) {
      $options['confirmationMsg'] = unreleased('You have maximum amount of life points. Drinking a Whisky would currently have no effect. Do you still want to drink it?');
    }
    return $options;
  }

  public function play(Player $player, array $args): void
  {
    if ($player->getHp() === $player->getBullets()) {
      Notifications::tell(unreleased('Whisky had no effect because ${player_name} has maximum amount of life points'), ['player' => $player]);
    }
    parent::play($player, $args);
  }
}
