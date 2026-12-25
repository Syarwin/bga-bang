<?php
namespace Bga\Games\Bang\Helpers;
use Bga\Games\Bang\Game;

abstract class Utils
{
  public static function filter(&$data, $filter)
  {
    if (\is_array($data)) {
      $data = array_values(array_filter($data, $filter));
    } else {
      $data = $data->filter($filter);
    }
  }

  public static function die($args = null)
  {
    if (is_null($args)) {
      throw new \BgaVisibleSystemException(implode('<br>', self::$logmsg));
    }
    throw new \BgaVisibleSystemException(json_encode($args));
  }

  public static $logmsg = [];

  public static function log($msg)
  {
    self::$logmsg[] = $msg;
  }

  public static function getStateName()
  {
    return Game::get()->gamestate->state()['name'];
  }

  public static function getCopyValue($copy)
  {
    return substr($copy, 0, -1);
  }
  public static function getCopyColor($copy)
  {
    return substr($copy, -1);
  }

  public static function shuffle(array $array): array
  {
    $array = array_values($array);
    for ($i = count($array) - 1; $i > 0; $i--) {
      $j = bga_rand(0, $i);
      [$array[$i], $array[$j]] = [$array[$j], $array[$i]];
    }
    return $array;
  }
}
