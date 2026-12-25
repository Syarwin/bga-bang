<?php
namespace Bga\Games\Bang\Core;
use Bga\Games\Bang\Game;

class Stats
{
  protected static function init($type, $name, $value = 0)
  {
    Game::get()->initStat($type, $name, $value);
  }

  public static function inc($name, $player = null, $value = 1, $log = true)
  {
    $pId = is_null($player) ? null : ($player instanceof \Bga\Games\Bang\Models\Player ? $player->getId() : $player);
    Game::get()->incStat($value, $name, $pId);
  }

  protected static function get($name, $player = null)
  {
    Game::get()->getStat($name, $player);
  }

  protected static function set($value, $name, $player = null)
  {
    $pId = is_null($player) ? null : ($player instanceof \Bga\Games\Bang\Models\Player ? $player->getId() : $player);
    Game::get()->setStat($value, $name, $pId);
  }

  public static function setupNewGame()
  {
    /*
    self::init('table', 'turns_number');
    self::init('table', 'ending', 0);

    $stats = Game::get()->getStatTypes();
    foreach ($stats['player'] as $key => $value) {
      if($value['id'] > 10 && $value['type'] == 'int')
        self::init('player', $key);
    }
    */
  }

  /*
  public static function newTurn(){
    self::set(Globals::getCurrentTurn(), 'turns_number');
  }
*/
}

?>
