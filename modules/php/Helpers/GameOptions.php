<?php
namespace Bga\Games\Bang\Helpers;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\EventCards;

class GameOptions
{
  public static function chooseCharactersManually()
  {
    return (int) Game::get()->getGameStateValue('optionCharacters') === CHARACTERS_CHOOSE;
  }

  public static function getExpansions(): array
  {
    return array_merge(self::getEventExpansions(), self::isDodgeCity() ? [DODGE_CITY] : []);
  }

  private static function isDodgeCity(): bool
  {
    if (DODGE_CITY_ON_STUDIO && Game::getBgaEnvironment() === 'studio') {
      return true;
    }

    // Tables created before the option have no value for it
    return (int) Game::get()->getGameStateValue('optionDodgeCity', 0) === 1;
  }

  public static function getEventExpansions(): array
  {
    switch ((int) Game::get()->getGameStateValue('optionExpansions')) {
      case OPTION_HIGH_NOON_ONLY:
        return [HIGH_NOON];
      case OPTION_FISTFUL_OF_CARDS_ONLY:
        return [FISTFUL_OF_CARDS];
      case OPTION_HIGH_NOON_AND_FOC:
        return [HIGH_NOON, FISTFUL_OF_CARDS];
      case OPTION_HIGH_NOON_OR_FOC:
        return self::getChosenExpansions();
      default:
        return [];
    }
  }

  private static function getChosenExpansions(): array
  {
    $chosen = Globals::getEventExpansions();
    if (empty($chosen)) {
      // Tables set up before the choice was stored have it in their event cards
      $chosen = EventCards::getExpansionsInGame() ?: [[HIGH_NOON, FISTFUL_OF_CARDS][bga_rand(0, 1)]];
      Globals::setEventExpansions($chosen);
    }

    return $chosen;
  }

  /**
   * Are we playing with events which resurrect players at some point?
   * @return boolean
   */
  public static function isResurrection()
  {
    $highNoonWithGhosts = self::getOption('optionExpansions') === OPTION_HIGH_NOON_ONLY &&
      self::getOption('optionHighNoon') === OPTION_HIGH_NOON_WITH_GHOST_TOWN;
    $fistfulWithGhosts = self::getOption('optionExpansions') === OPTION_FISTFUL_OF_CARDS_ONLY &&
      self::getOption('optionFistful') === OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN;
    $bothWithGhosts = self::getOption('optionExpansions') === OPTION_HIGH_NOON_AND_FOC &&
      self::getOption('optionHighNoonAndFistful') === OPTION_BOTH_EVENTS_WITH_GHOSTS;
    $singleWithGhosts = self::getOption('optionExpansions') === OPTION_HIGH_NOON_OR_FOC &&
      self::getOption('optionHighNoonAndFistful') === OPTION_BOTH_EVENTS_WITH_GHOSTS;
    return $highNoonWithGhosts || $fistfulWithGhosts || $bothWithGhosts || $singleWithGhosts;
  }

  private static function getOption($optionName)
  {
    return (int) Game::get()->getGameStateValue($optionName);
  }

  /**
   * isEvents: are events enabled for this game?
   * @return string
   */
  public static function isEvents()
  {
    return count(self::getEventExpansions()) > 0;
  }
}
