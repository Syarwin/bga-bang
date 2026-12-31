<?php
namespace Bga\Games\Bang\Managers;
use Bga\Games\Bang\Helpers\Collection;
use Bga\Games\Bang\Helpers\Utils;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Game;

/*
 * Cards: all utility functions concerning cards are here
 */
class Cards extends \Bga\Games\Bang\Helpers\Pieces
{
  protected static $table = 'card';
  protected static $prefix = 'card_';
  protected static $customFields = ['type', 'color', 'value'];
  protected static $autoreshuffle = true;
  protected static $autoreshuffleCustom = ['deck' => 'discard'];
  protected static $autoreshuffleListener = [
    'obj' => 'Bga\Games\Bang\Managers\Cards',
    'method' => 'reshuffleListener',
  ];
  protected static function cast($card)
  {
    return self::getCardByType($card['type'], $card);
  }

  public static function setupNewGame($expansions)
  {
    $cards = [];
    foreach (self::$classes as $type => $name) {
      $card = self::getCardByType($type);
      foreach ($expansions as $exp) {
        $copies = $card->getCopies();
        if (array_key_exists($exp, $copies)) {
          foreach ($copies[$exp] as $copy) {
            $value = Utils::getCopyValue($copy);
            $color = Utils::getCopyColor($copy);

            $cards[] = [
              'type' => $type,
              'value' => $value,
              'color' => $color,
            ];
          }
        }
      }
    }

    // Ids follow the creation order: they must not tell what the card is
    self::create(Utils::shuffle($cards), LOCATION_DECK);
    self::shuffle(LOCATION_DECK);
  }

  /***************************
   ******* CARDS ASSOC *******
   **************************/

  /*
   * cardClasses : for each card Id, the corresponding class name
   */
  public static $classes = [
    CARD_SCHOFIELD => 'Schofield',
    CARD_VOLCANIC => 'Volcanic',
    CARD_REMINGTON => 'Remington',
    CARD_REV_CARABINE => 'RevCarabine',
    CARD_WINCHESTER => 'Winchester',
    CARD_BANG => 'Bang',
    CARD_MISSED => 'Missed',
    CARD_STAGECOACH => 'Stagecoach',
    CARD_WELLS_FARGO => 'WellsFargo',
    CARD_BEER => 'Beer',
    CARD_GATLING => 'Gatling',
    CARD_PANIC => 'Panic',
    CARD_CAT_BALOU => 'CatBalou',
    CARD_SALOON => 'Saloon',
    CARD_DUEL => 'Duel',
    CARD_GENERAL_STORE => 'GeneralStore',
    CARD_INDIANS => 'Indians',
    CARD_JAIL => 'Jail',
    CARD_DYNAMITE => 'Dynamite',
    CARD_BARREL => 'Barrel',
    CARD_SCOPE => 'Scope',
    CARD_MUSTANG => 'Mustang',
    CARD_PUNCH => 'Punch',
    CARD_HOWITZER => 'Howitzer',
    CARD_BINOCULAR => 'Binocular',
    CARD_HIDEOUT => 'Hideout',
    CARD_SOMBRERO => 'Sombrero',
    CARD_IRON_PLATE => 'IronPlate',
    CARD_TEN_GALLON_HAT => 'TenGallonHat',
    CARD_CANTEEN => 'Canteen',
    CARD_PONY_EXPRESS => 'PonyExpress',
    CARD_KNIFE => 'Knife',
    CARD_PEPPERBOX => 'Pepperbox',
    CARD_BUFFALO_RIFLE => 'BuffaloRifle',
    CARD_DERRINGER => 'Derringer',
    CARD_DODGE => 'Dodge',
    CARD_BIBLE => 'Bible',
    CARD_WHISKY => 'Whisky',
    CARD_TEQUILA => 'Tequila',
    CARD_SPRINGFIELD => 'Springfield',
    CARD_RAG_TIME => 'RagTime',
    CARD_CONESTOGA => 'Conestoga',
    CARD_CAN_CAN => 'CanCan',
    CARD_BRAWL => 'Brawl',
  ];

  /*
   * getCardByType: factory function to create a card given its type
   */
  public static function getCardByType($cardType, $data = null)
  {
    if (!isset(self::$classes[$cardType])) {
      throw new \Bga\GameFramework\VisibleSystemException("getCardByType: Unknown card $cardType");
    }
    $name = 'Bga\Games\Bang\Cards\\' . self::$classes[$cardType];
    return new $name($data);
  }

  /*****************************
   ******* BASIC GETTERS *******
   ****************************/
  public static function getAll()
  {
    return array_map(function ($type) {
      return self::getCardByType($type);
    }, array_keys(self::$classes));
  }

  /** What is printed on the cards of these expansions */
  public static function getUiData(array $expansions): array
  {
    $inGame = array_filter(self::getAll(), fn($card) => array_any($expansions, fn(int $exp) => !empty($card->getCopies()[$exp])));
    return array_map(fn($card) => $card->getUiData(), array_values($inGame));
  }

  /*****************************
   ******* BASIC METHOD ********
   ****************************/
  public static function deal($pId, $amount, $fromLocation = LOCATION_DECK)
  {
    $lastCardState = self::getExtremePosition(true, [LOCATION_HAND, $pId]);
    return self::pickForLocation($amount, $fromLocation, [LOCATION_HAND, $pId], $lastCardState + 1);
  }

  public static function getHand($pId)
  {
    return self::getInLocation([LOCATION_HAND, $pId], null, 'card_state');
  }

  public static function countHand($pId)
  {
    return self::countInLocation([LOCATION_HAND, $pId]);
  }

  public static function getDeckCount()
  {
    return self::countInLocation(LOCATION_DECK);
  }

  public static function getLastDiscarded()
  {
    $card = self::getTopOf(LOCATION_DISCARD);
    return $card;
  }

  public static function getInPlay($pId = null)
  {
    return self::getInLocation([LOCATION_INPLAY, $pId ?? '%']);
  }

  public static function play($id)
  {
    self::insertOnTop($id, LOCATION_DISCARD);
  }

  public static function discard($mixed)
  {
    $id = is_int($mixed) ? $mixed : $mixed->getId();
    self::play($id);
  }

  public static function discardMany($arr)
  {
    foreach ($arr as $card) {
      self::discard($card);
    }
  }

  public static function equip($cardId, $pId)
  {
    self::move($cardId, LOCATION_INPLAY, $pId);
  }

  public static function stole($mixed, $player)
  {
    $cId = is_int($mixed) ? $mixed : $mixed->getId();
    Cards::move($cId, [LOCATION_HAND, $player->getId()]);
  }

  public static function drawForLocation(string $name, int $nbr, string $fromLocation = LOCATION_DECK, bool $discardBeforeDraw = true): Collection
  {
    if ($discardBeforeDraw) {
      $cards = Cards::getInLocation($name);
      foreach ($cards as $card) {
        Cards::discard($card);
      }
    }

    return self::pickForLocation($nbr, $fromLocation, $name);
  }

  public static function getSelection()
  {
    return self::getInLocation(LOCATION_SELECTION, null, 'state');
  }

  public static function putOnDeck($cId)
  {
    self::insertOnTop($cId, LOCATION_DECK);
  }

  public static function putManyOnDeck(array $cardsIds): void
  {
    foreach ($cardsIds as $cardId) {
      self::insertOnTop($cardId, LOCATION_DECK);
    }
  }

  public static function dealFromDiscard($pId, $amount)
  {
    return self::deal($pId, $amount, LOCATION_DISCARD);
  }

  public static function reshuffleListener()
  {
    Notifications::reshuffle();
  }


  // Only for testing
  public static function dealCard($player, $type, $playerOffset = 0)
  {
    //$cards = self::getDeck()->getCardsOfType($type);
    if ($playerOffset > 0) {
      $no = Game::get()->getUniqueValueFromDB("SELECT player_no FROM player WHERE player_id=$player");
      $count = Game::get()->getUniqueValueFromDB('SELECT COUNT(*) FROM player');
      $no += $playerOffset;
      if ($no > $count) {
        $no -= $count;
      }
      $player = Game::get()->getUniqueValueFromDB("SELECT player_id FROM player WHERE player_no=$no");
    }
    $cards = Game::get()->getObjectListFromDB("SELECT card_id FROM card WHERE type=$type AND card_location='deck'", true);
    self::move($cards[0], [LOCATION_HAND, $player]);
  }
}
