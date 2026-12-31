<?php
namespace Bga\Games\Bang\Models;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\EventCards;

/**
 * AbstractCard: base class to handle actions cards
 *
 * @property-read $id
 * @property-read $color
 * @property-read int $value
 * @property-read $type
 * @property-read string $name
 * @property-read string $text
 * @property-read array $symbols
 * @property-read array $effect array with type, impact and sometimes range
 * @property-read array $copies
 */
class AbstractCard implements \JsonSerializable
{
  public function __construct($params = null)
  {
    if ($params != null) {
      $this->id = (int) $params['id'];
      if (array_key_exists('value', $params) && array_key_exists('color', $params)) {
        $this->value = $params['value'];
        $this->color = $params['color'];
      }
    }
  }

  /*
   * Attributes
   */
  protected $id;
  protected $color;
  protected $value;

  // Static information about cards
  protected $type;
  protected $name;
  protected $text;
  protected $symbols;
  protected $effect; // array with type, impact and sometimes range
  protected $copies = [];

  /**
   * getUiData: used in frontend to display cards
   */
  public function getUIData(): array
  {
    return [
      'type' => $this->type,
      'name' => $this->name,
      'text' => $this->text,
    ];
  }

  /*
   * jsonSerialize: used in frontend to manipulate cards
   */
  public function jsonSerialize(): mixed
  {
    return [
      'id' => $this->id,
      'type' => $this->type,
      'color' => $this->color,
      'value' => $this->value,
    ];
  }

  /*
   * Getters
   */
  public function getId()
  {
    return $this->id;
  }

  public function getType()
  {
    return $this->type;
  }

  public function getName()
  {
    return $this->name;
  }

  public function getText()
  {
    return $this->text;
  }

  public function getEffect()
  {
    return $this->effect;
  }

  public function getSymbols()
  {
    return $this->symbols;
  }

  public function getCopies()
  {
    return $this->copies;
  }

  public function getColor()
  {
    return null; // Will be overwrite by Blue/Brown class
  }

  public function getSuit()
  {
    return $this->color;
  }

  public function getCopyValue()
  {
    return $this->value;
  }

  public function getEffectType()
  {
    return $this->effect['type'];
  }

  public function isEquipment()
  {
    return false;
  }

  public function isAction()
  {
    return false;
  }

  public function isWeapon()
  {
    return false;
  }
  public function getNameAndValue()
  {
    $colors = [
      'H' => clienttranslate('Hearts'),
      'C' => clienttranslate('Clubs'),
      'D' => clienttranslate('Diamonds'),
      'S' => clienttranslate('Spades'),
    ];
    return $this->name . ' (' . $colors[$this->color] . ' ' . $this->value . ')';
  }

  public function wasPlayed()
  {
  }

  public function discard()
  {
    Cards::discard($this);
  }

  /**
   * getPlayOption : default function to know which card can be played by $player
   * return: type of option and targets if any
   */
  public function getPlayOptions(Player $player)
  {
    return [];
  }

  /**
   * play : default function to play a card that. Can be used for cards that have only symbols
   */
  public function play(Player $player, array $args): void
  {
  }

  /**
   * getReactionOptions: default function to handle possible reaction (attack => defense)
   * return: list of options (cards/abilities) that can be used
   */
  public function getReactionOptions(Player $player)
  {
    return $player->getDefensiveOptions();
  }

  /**
   * react: default function to handle reaction using a card
   */
  public function react($card, $player)
  {
    if (($this->effect['type'] ?? null) == BASIC_ATTACK) {
      if ($player->isUsedAsMissed($card)) {
        Cards::play($card->id);
        Notifications::cardUsedAsMissed($player, $card);
        return;
      }
      if ($card->getColor() == BROWN) {
        Cards::play($card->id);
        Notifications::cardPlayed($player, $card);
      } elseif ($card->getColor() == GREEN) {
        Cards::play($card->id);
        Notifications::greenCardUsed($player, $card);
      } else {
        // E.g. reacting to Bang! using a barrel
        $card->activate($player);
        return;
      }
      $card->afterReaction($player);
    }
  }

  /**
   * afterReaction: the second effect of a card that has just been used against an attack
   */
  public function afterReaction(Player $player): void
  {
  }

  /**
   * pass: default function to handle reaction by clicking "pass" button
   */
  public function pass(Player $player)
  {
    if ($this->effect['type'] === BASIC_ATTACK) {
      Stack::unsuspendNext(ST_REACT);
      $targetCardId = Stack::getCtx()['targetCardId'] ?? null;
      if ($targetCardId) {
        $player->discardCard(Cards::get($targetCardId));
      } else {
        $player->loseLife();
      }
    }
  }

  /**
   * function to overwrite by blue cards like barrel, jail, dynamite
   */
  public function activate($player, $args = [])
  {
  }

  public function startOfTurn($player)
  {
  }
}
