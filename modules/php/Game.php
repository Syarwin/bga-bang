<?php
/**
 *------
 * BGA framework: © Gregory Isabelli <gisabelli@boardgamearena.com> & Emmanuel Colin <ecolin@boardgamearena.com>
 * Bang implementation : © <Your name here> <Your email address here>
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * Game.php
 *
 * This is the main file for your game logic.
 *
 * In this PHP file, you are going to defines the rules of the game.
 *
 */

namespace Bga\Games\Bang;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Table;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Log;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Rules\GreenCards;

require_once __DIR__ . '/constants.inc.php';

class Game extends Table
{
  use Core\DebugTrait;

  public static $instance = null;
  public function __construct()
  {
    parent::__construct();
    self::$instance = $this;
    $this->bSelectGlobalsForUpdate = true;
    $this->initGameStateLabels([
      'optionCharacters' => OPTION_CHOOSE_CHARACTERS,
      'optionExpansions' => OPTION_EXPANSIONS,
      'optionHighNoon' => OPTION_HIGH_NOON_EXPANSION,
      'optionFistful' => OPTION_FISTFUL_OF_CARDS_EXPANSION,
      'optionHighNoonAndFistful' => OPTION_HIGH_NOON_AND_FOC_EXPANSION,
      'optionDodgeCity' => OPTION_DODGE_CITY,
    ]);
  }
  public static function get(): Game
  {
    return self::$instance;
  }

  /*
   * setupNewGame:
   *  This method is called only once, when a new game is launched.
   * params:
   *  - array $bplayers
   *  - mixed $options
   */
  protected function setupNewGame($bplayers, $options = [])
  {
    // Initialize board and cards
    $expansions = array_merge([BASE_GAME], GameOptions::getExpansions());
    Cards::setupNewGame($expansions);
    if (GameOptions::isEvents()) {
      EventCards::setupNewGame($expansions);
    }

    // Initialize players
    $sheriff = Players::setupNewGame($bplayers, $expansions, $options);

    // Initialize round counter
    Globals::setRoundNumber(0);
    Globals::setGreenPlayedThisTurn([]);
    $this->gamestate->changeActivePlayer($sheriff);
    return ST_PRE_CHOOSE_CHARACTER;
  }

  /*
   * getAllDatas:
   *  Gather all information about current game situation (visible by the current player).
   *  The method is called each time the game interface is displayed to a player, ie: when the game starts and when a player refreshes the game page (F5)
   */
  public function getAllDatas(): array
  {
    $pId = $this->getCurrentPlayerId();
    $result = [];
    $cards = Cards::getUIData();
    if (GameOptions::isEvents()) {
      $result = array_merge($result, [
        'eventsDeckCount' => EventCards::getDeckCount(),
        'eventActive' => EventCards::getActive(),
        'eventNext' => EventCards::getNext(),
        'notAgreedToDisclaimer' => EventCards::isResurrectionPossible() ? Players::getNotAgreedToDisclaimerList() : null,
      ]);
      $cards = array_merge($cards, EventCards::getUiData());
    }
    $expansions = GameOptions::getExpansions();
    if (in_array(DODGE_CITY, $expansions)) {
      $result['greenNotReady'] = GreenCards::getNotReadyInPlay();
    }
    return array_merge($result,[
      'players' => Players::getUiData($pId),
      'deckCount' => Cards::getDeckCount(),
      'discard' => Cards::getLastDiscarded(),
      'playerTurn' => Rules::getCurrentPlayerId(),
      'cards' => $cards,
      'distances' => Players::getDistances(),
      'roundNumber' => Globals::getRoundNumber(),
      'expansions' => $expansions,
    ]);
  }

  public function checkClientVersion(int $clientVersion): void
  {
    // BGA_ANY_CLIENT is the tests': they send actions as no page does
    if ($clientVersion !== CLIENT_VERSION && !defined('BGA_ANY_CLIENT')) {
      // 806: BGA's client shows "Update needed!", and its button reloads the page
      throw new \BgaVisibleSystemException(clienttranslate('The game was updated, please reload the page (F5)'), 806);
    }
  }

  /*
   * getGameProgression:
   *  Compute and return the current game progression approximation
   *  This method is called each time we are in a game state with the "updateGameProgression" property set to true
   */
  public function getGameProgression()
  {
    $someCharactersNeedToBeChosen = !empty($this->getObjectListFromDB('SELECT `player_character_chosen` FROM `player` WHERE `player_character_chosen` = 0'));
    if ($someCharactersNeedToBeChosen) {
      return 0;
    } else {
      $bulletsSum = (int)$this->getUniqueValueFromDB('SELECT SUM(player_bullets) FROM player');
      $currentHpSum = (int)$this->getUniqueValueFromDB('SELECT SUM(GREATEST(player_hp, 0)) FROM player');
      $lostBullets = $bulletsSum - $currentHpSum;
      return $lostBullets / $bulletsSum * 100;
    }
  }


  /////////////////////////////////////
  ///////   Sent from any state   /////
  /////////////////////////////////////
  #[CheckAction(false)]
  public function actAgreedToDisclaimer(int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Players::getCurrent()->agreeToDisclaimer();
  }

  #[CheckAction(false)]
  public function actChangePref(int $pref, int $value, bool $silent = false, int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    $player = Players::getCurrent();
    switch ($pref) {
      case OPTION_GENERAL_STORE_LAST_CARD:
        $player->setGeneralStorePref($value);
        if (!$silent) {
          Notifications::showMessage((int) $player->getId(), clienttranslate('Preference is successfully updated'));
        }
        break;
      default:
        throw new \Bga\GameFramework\VisibleSystemException(
          "Unexpected preference '$pref' with value '$value'"
        );
    }
  }

  /////////////////////////////////////
  //////////   DB upgrade   ///////////
  /////////////////////////////////////
  // You don't have to care about this until your game has been published on BGA.
  // Once your game is on BGA, this method is called everytime the system detects a game running with your old Database scheme.
  // In this case, if you change your Database scheme, you just have to apply the needed changes in order to
  //   update the game database and allow the game to continue to run with your new version.
  /////////////////////////////////////
  /*
   * upgradeTableDb
   *  - int $from_version : current version of this game database, in numerical form.
   *      For example, if the game was running with a release of your game named "140430-1345", $from_version is equal to 1404301345
   */
  public function upgradeTableDb($from_version)
  {
    $this->applyDbUpgradeToAllDB('CREATE TABLE IF NOT EXISTS DBPREFIX_bang_snapshot (
      `snapshot_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
      `data` mediumtext NOT NULL,
      PRIMARY KEY (`snapshot_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8');
  }

  /**
   * @return int[]
   */
  public function parseIds(string $ids): array
  {
    return array_map('intval', array_values(array_filter(explode(';', $ids), fn($id) => $id !== '')));
  }

  /**
   * @param AbstractCard[] $cards
   * @return int[]
   */
  public function idsOf(array $cards): array
  {
    return array_values(array_map(fn($card) => $card->getId(), $cards));
  }

  /**
   * Validates a choice sent by a client: all distinct, all among the options it was offered, as many as allowed
   * @param array<int|string> $chosen
   * @param array<int|string> $offered
   */
  public function checkOffered(array $chosen, array $offered, int $min = 1, ?int $max = 1): void
  {
    $chosen = array_map('strval', $chosen);
    $count = count($chosen);
    if (
      $count < $min ||
      (!is_null($max) && $count > $max) ||
      count(array_unique($chosen)) !== $count ||
      !empty(array_diff($chosen, array_map('strval', $offered)))
    ) {
      throw new \Bga\GameFramework\VisibleSystemException('You cannot make this choice!');
    }
  }

  /////////////////////////////////////////////////////////////
  // Exposing protected methods, please use at your own risk //
  /////////////////////////////////////////////////////////////

  // Exposing protected method getCurrentPlayerId
  public static function getCurrentPId()
  {
    return self::get()->getCurrentPlayerId();
  }
}
