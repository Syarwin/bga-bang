<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Cards;

use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Models\Player;

class Canteen extends \Bga\Games\Bang\Models\GreenCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_CANTEEN;
    $this->name = unreleased('Canteen');
    $this->text = unreleased('Discard to regain one life point');
    $this->symbols = [[SYMBOL_LIFEPOINT]];
    $this->copies = [
      BASE_GAME => [],
      HIGH_NOON => [],
      DODGE_CITY => ['7H'],
    ];
    $this->effect = [
      'type' => LIFE_POINT_MODIFIER,
      'amount' => 1,
      'impacts' => NONE,
    ];
  }

  public function getUseOptions(Player $player): ?array
  {
    $options = parent::getUseOptions($player);
    if ($player->getHp() === $player->getBullets()) {
      $options['confirmationMsg'] = unreleased('You have maximum amount of life points. Using the Canteen would currently have no effect. Do you still want to use it?');
    }
    return $options;
  }

  public function use(Player $player, array $args): void
  {
    if ($player->getHp() === $player->getBullets()) {
      Notifications::tell(unreleased('Canteen had no effect because ${player_name} has maximum amount of life points'), ['player' => $player]);
    }
    parent::use($player, $args);
  }
}
