<?php
namespace Bga\Games\Bang\Managers;

use Bga\Games\Bang\Helpers\Utils;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Helpers\QueryBuilder;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Helpers\Collection;
use Bga\Games\Bang\Rules\VeraCopy;
use Bga\Games\Bang\Game;

/*
 * Players manager : allows to easily access players ...
 *  a player is an instance of Player class
 */
class Players extends \Bga\Games\Bang\Helpers\DB_Manager
{
  protected static function getGame()
  {
    return Game::get();
  }
  protected static $table = 'player';
  protected static $primary = 'player_id';
  protected static function cast($row)
  {
    if ((int) $row['player_character_chosen'] === 0) {
      return new Player($row);
    } else {
      $cId = (int) $row['player_character'];
      $copiedId = $cId === VERA_CUSTER ? VeraCopy::get((int) $row['player_id']) : null;
      return self::getCharacter($copiedId ?? $cId, $row);
    }
  }

  public static function setupNewGame($players, $expansions, $options)
  {
    // Create players
    $gameInfos = self::getGame()->getGameinfos();
    $query = self::DB()->multipleInsert([
      'player_id',
      'player_color',
      'player_canal',
      'player_name',
      'player_avatar',
      'player_bullets',
      'player_hp',
      'player_role',
      'player_character',
      'player_alt_character',
      'player_character_chosen',
      'player_autopick_general_store',
    ]);

    // Compute roles and shuffle them
    $roles = array_slice([SHERIFF, OUTLAW, OUTLAW, RENEGADE, DEPUTY, OUTLAW, DEPUTY], 0, count($players));
    $roles = Utils::shuffle($roles);

    // Handle forced characters
    $characters = self::getAvailableCharacters($expansions);
    $charactersToChoice = [];
    $optionIds = [
      OPTION_CHAR_1,
      OPTION_CHAR_2,
      OPTION_CHAR_3,
      OPTION_CHAR_4,
      OPTION_CHAR_5,
      OPTION_CHAR_6,
      OPTION_CHAR_7,
    ];
    foreach ($optionIds as $oId) {
      $c = $options[$oId];
      if ($c != 100 && in_array($c, $characters) && !in_array($c, $charactersToChoice)) {
        $charactersToChoice[] = (int) $c;
      }
    }

    // Fill with random characters
    $characters = array_diff($characters, $charactersToChoice);
    $characters = Utils::shuffle($characters);

    $playersCount = count($players);
    $needed = $playersCount * 2 - count($charactersToChoice);
    for ($i = 0; $i < $needed; $i++) {
      $charactersToChoice[] = array_pop($characters);
    }
    // slice extra characters
    $charactersToChoice = array_slice($charactersToChoice, 0, $playersCount * 2);
    // slice first choices
    $firstChoices = array_slice($charactersToChoice, 0, $playersCount);
    $firstChoices = Utils::shuffle($firstChoices);
    // slice alternative choices
    $secondChoices = array_slice($charactersToChoice, $playersCount);
    $secondChoices = Utils::shuffle($secondChoices);

    $values = [];
    $i = 0;
    foreach ($players as $pId => $player) {
      $color = $gameInfos['player_colors'][$i];
      $canal = $player['player_canal'];
      $avatar = addslashes($player['player_avatar']);
      $name = addslashes($player['player_name']);
      $role = $roles[$i];
      $characterId = array_pop($firstChoices);
      $altCharacterId = array_pop($secondChoices);
      $charChosen = !GameOptions::chooseCharactersManually();
      $bullets = $charChosen ? self::getCharacterBullets($characterId) : null;
      if ($role == SHERIFF) {
        if ($charChosen) {
          $bullets++;
        }
        $sheriff = $pId;
      }
      $values[] = [$pId, $color, $canal, $name, $avatar, $bullets, $bullets, $role, $characterId, $altCharacterId, $charChosen, 0];
      // BangDebug: leave 1 HP on game start
//      $values[] = [$pId, $color, $canal, $name, $avatar, $bullets, 1, $role, $characterId, $altCharacterId, $charChosen, 0];
      if ($charChosen) {
        Cards::deal($pId, $bullets);
      }
      $i++;
    }
    $query->values($values);
    self::getGame()->reattributeColorsBasedOnPreferences($players, $gameInfos['player_colors']);
    self::getGame()->reloadPlayersBasicInfos();
    self::getGame()->bga->playerStats->init('role', 0);

    // BangDebug: on game start Sheriff would be the second player
    // $sheriff = Players::getPreviousId(Players::get($sheriff));
    return $sheriff;
  }

  /******************************
   ******* GENERIC GETTERS *******
   ******************************/
  public static function getActiveId()
  {
    return self::getGame()->getActivePlayerId();
  }

  public static function getCurrentId()
  {
    return self::getGame()->getCurrentPId();
  }

  public static function getAll()
  {
    return self::DB()->get(false);
  }

  public static function get(int|string|null $pId = null): Player
  {
    $pId = $pId ?: self::getActiveId();
    return self::DB()
      ->where($pId)
      ->getSingle();
  }

  public static function getActive(): Player
  {
    return self::get();
  }

  public static function getCurrent()
  {
    return self::get(self::getCurrentId());
  }

  public static function count()
  {
    return self::DB()->count();
  }

  public static function getUiData($pId)
  {
    return self::getAll()->map(function ($player) use ($pId) {
      return $player->getUiData($pId);
    });
  }

  public static function getDistances()
  {
    return self::getLivingPlayers()->map(function (Player $player) {
      return $player->getDistances();
    });
  }

  /*******************************
   ******* CHARACTERS ASSOC ******
   ******************************/
  /*
   * characterClasses : for each character Id, the corresponding class name
   */
  public static $classes = [
    LUCKY_DUKE => 'LuckyDuke',
    EL_GRINGO => 'ElGringo',
    SID_KETCHUM => 'SidKetchum',
    BART_CASSIDY => 'BartCassidy',
    JOURDONNAIS => 'Jourdonnais',
    PAUL_REGRET => 'PaulRegret',
    BLACK_JACK => 'BlackJack',
    PEDRO_RAMIREZ => 'PedroRamirez',
    SUZY_LAFAYETTE => 'SuzyLafayette',
    KIT_CARLSON => 'KitCarlson',
    VULTURE_SAM => 'VultureSam',
    JESSE_JONES => 'JesseJones',
    CALAMITY_JANET => 'CalamityJanet',
    SLAB_THE_KILLER => 'SlabtheKiller',
    WILLY_THE_KID => 'WillytheKid',
    ROSE_DOOLAN => 'RoseDoolan',
    ELENA_FUENTE => 'ElenaFuente',
    TEQUILA_JOE => 'TequilaJoe',
    BILL_NOFACE => 'BillNoface',
    HERB_HUNTER => 'HerbHunter',
    PIXIE_PETE => 'PixiePete',
    SEAN_MALLORY => 'SeanMallory',
    GREG_DIGGER => 'GregDigger',
    JOSE_DELGADO => 'JoseDelgado',
    CHUCK_WENGAM => 'ChuckWengam',
    DOC_HOLYDAY => 'DocHolyday',
    PAT_BRENNAN => 'PatBrennan',
    BELLE_STAR => 'BelleStar',
    APACHE_KID => 'ApacheKid',
    MOLLY_STARK => 'MollyStark',
    VERA_CUSTER => 'VeraCuster',
  ];

  public static function getAvailableCharacters($expansions)
  {
    $result = [];
    foreach (self::$classes as $cId => $className) {
      $char = self::getCharacter($cId);
      if ($char->isAvailable($expansions)) {
        $result[] = $cId;
      }
    }
    return $result;
  }

  public static function getCharacter($cId, $row = null)
  {
    $className = 'Bga\Games\Bang\Characters\\' . self::$classes[$cId];
    return new $className($row);
  }

  public static function getCharacterBullets($cId)
  {
    $char = self::getCharacter($cId);
    return $char->getBullets();
  }

  /****************************
   ******* BASIC GETTERS *******
   ****************************/
  protected static function qFilterLiving()
  {
    return self::DB()->whereIn('player_unconscious', [0, 2]);
  }

  public static function countRoles($roles)
  {
    if (!is_array($roles)) {
      $roles = [$roles];
    }
    return self::qFilterLiving()
      ->whereIn('player_role', $roles)
      ->count();
  }

  public static function isEndOfGame()
  {
    return self::countRoles([SHERIFF]) == 0 || self::countRoles([OUTLAW, RENEGADE]) == 0;
  }

  public static function isEndOfGameWithout(Player $player): bool
  {
    $enemies = [OUTLAW, RENEGADE];

    return $player->getRole() == SHERIFF || (in_array($player->getRole(), $enemies) && self::countRoles($enemies) == 1);
  }

  private static function getSheriffId()
  {
    return self::getGame()->getUniqueValueFromDB('SELECT player_id FROM player WHERE player_role = ' . SHERIFF);
  }

  /** The Sheriff who has quit the table and is still in the game */
  public static function getQuitSheriffId(): ?int
  {
    $ids = QueryBuilder::cachedColumn(
      'player',
      'SELECT player_id FROM player WHERE player_zombie = 1 AND player_eliminated = 0 AND player_unconscious != 1 AND player_role = ' . SHERIFF
    );

    return empty($ids) ? null : (int) $ids[0];
  }

  public static function getSheriff()
  {
    return self::get(self::getSheriffId());
  }

  /*
   * returns an array with positions of all living players . the values won't always be the same as player_no, but a complete sequence [0,#numberOflivingplayers)
   */
  public static function getPlayerPositions()
  {
    return array_flip(
      QueryBuilder::cachedColumn('player', "SELECT player_id from player WHERE player_eliminated = 0 AND player_unconscious != 1 ORDER BY player_no")
    );
  }

  /**
   * returns all living players by id
   */
  public static function getLivingPlayers(?int $exceptId = null): Collection
  {
    $playerIds = self::getLivingPlayerIdsStartingWith(null, false, $exceptId);
    return self::idsArrayToCollection($playerIds);
  }

  public static function getLivingPlayerIdsStartingWith(?Player $player, bool $includeGhosts = false, ?int $exceptId = null): array
  {
    $and = '';
    if ($exceptId !== null) {
      $and = " AND player_id NOT IN ('" . implode("','", [$exceptId]) . "')";
    }
    $orderByPlayer = $player ? "player_no < {$player->getNo()}, " : '';
    $includeGhostsSqlString = $includeGhosts ? '' : ' AND `player_unconscious` != 1';
    $playerIds = QueryBuilder::cachedColumn(
      'player',
      "SELECT player_id FROM player WHERE player_eliminated = 0{$includeGhostsSqlString}{$and} ORDER BY {$orderByPlayer}player_no"
    );
    return array_map(function ($pId) {
      return (int) $pId;
    }, $playerIds);
  }

  public static function getLivingPlayersStartingWith(?Player $player, bool $includeGhosts = false, ?int $exceptId = null): Collection
  {
    $playerIds = self::getLivingPlayerIdsStartingWith($player, $includeGhosts, $exceptId);
    return self::idsArrayToCollection($playerIds);
  }

  private static function idsArrayToCollection(array $playerIds): Collection
  {
    $playersAssoc = [];
    foreach($playerIds as $playerId) {
      $playersAssoc[$playerId] = self::get($playerId);
    }
    return new Collection($playersAssoc);
  }

  public static function getNextId(Player $player, bool $includeGhosts = false): int
  {
    $playersIds = self::getLivingPlayerIdsStartingWith($player, $includeGhosts);
    // But current player might not be alive already... Let's find them
    $currentIndex = array_search($player->getId(), $playersIds);
    if (!is_int($currentIndex)) {
      $currentIndex = -1;
    }
    return $playersIds[$currentIndex + 1];
  }

  public static function getNext(Player $player, bool $includeGhosts = false): Player
  {
    return self::get(self::getNextId($player, $includeGhosts));
  }

  public static function getPreviousId(Player $player, bool $includeGhosts = false): int
  {
    $players = self::getLivingPlayerIdsStartingWith($player, $includeGhosts);
    return $players[count($players)-1];
  }

  /**
   * Returns a whole list of all players who agreed to Ghost Town/resurrection possibility disclaimer
   */
  public static function getNotAgreedToDisclaimerList(): array
  {
    $notAgreedToDisclaimer = self::getLivingPlayers()->map(function ($player) {
      return !$player->isAgreedToDisclaimer();
    });
    return array_keys(array_filter($notAgreedToDisclaimer->toAssoc(), 'strlen'));
  }

  /***********************
   ******* SETTERS *******
   ***********************/
  public static function setWinners($winningRoles)
  {
    $bga = self::getGame()->bga;
    foreach (self::getAll() as $player) {
      $bga->playerScore->set($player->getId(), in_array($player->getRole(), $winningRoles) ? 1 : 0, null);
      // The role is secret, so it goes into the statistics only now
      $bga->playerStats->set('role', $player->getRole(), $player->getId());
    }
  }
}
