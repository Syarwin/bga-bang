<?php
namespace Bga\Games\Bang\Models;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Helpers\Collection;
use Bga\Games\Bang\Helpers\GameOptions;
use Bga\Games\Bang\Helpers\QueryBuilder;
use Bga\Games\Bang\Helpers\Utils;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Rules\EndOfGame;
use Bga\Games\Bang\Rules\GreenCards;
use Bga\Games\Bang\Rules\MustPlayCard;
use Bga\Games\Bang\Rules\VeraCopy;
use Bga\Games\Bang\Game;

/*
 * Player: all utility functions concerning a player
 */
class Player extends \Bga\Games\Bang\Helpers\DB_Manager
{
  protected static $table = 'player';
  protected static $primary = 'player_id';

  protected $id;
  protected $no; // natural order
  protected $name; // player name
  protected $color;
  protected $eliminated = false;
  protected $hp;
  protected $zombie = false;
  protected $role;
  protected $generalStore;

  // --character properties
  protected $character; //the int-constant
  protected $altCharacter;
  protected $character_name;
  protected $text;
  // Whose ability it is: another character's when Vera Custer copies one
  private ?int $abilityCharacter = null;
  private ?string $abilityName = null;
  protected $bullets;
  protected $expansion = BASE_GAME;
  protected $characterChosen;
  // see constants for player's living status from constants.inc.php
  protected $livingStatus;
  protected $agreedToDisclaimer;

  public function __construct($row)
  {
    $this->abilityCharacter = $this->character;
    $this->abilityName = $this->character_name;
    if ($row != null) {
      $this->characterChosen = !(array_key_exists('player_character_chosen', $row) && (int)$row['player_character_chosen'] === 0);
      $this->id = (int)$row['player_id'];
      $this->no = (int)$row['player_no'];
      $this->name = $row['player_name'];
      $this->color = $row['player_color'];
      $this->eliminated = $row['player_eliminated'] == 1;
      $this->hp = $this->characterChosen ? (int)$row['player_hp'] : null;
      $this->zombie = $row['player_zombie'] == 1;
      $this->role = (int)$row['player_role'];
      $this->bullets = $this->characterChosen ? (int)$row['player_bullets'] : null;
      $this->generalStore = (int)$row['player_autopick_general_store'];
      $this->character = (int)$row['player_character'];
      $this->altCharacter = (int) $row['player_alt_character'];
      $this->livingStatus = (int) $row['player_unconscious'];
      $this->agreedToDisclaimer = isset($row['player_agreed_to_disclaimer']) ? (int) $row['player_agreed_to_disclaimer'] === 1 : null;
      if ($this->isCopying()) {
        $printed = Players::getCharacter($this->character);
        $this->character_name = $printed->getCharName();
        $this->text = $printed->getText();
      }
    }
  }

  private function isCopying(): bool
  {
    return $this->abilityCharacter !== null && $this->abilityCharacter !== $this->character;
  }

  /*
   * Getters
   */
  public function getId()
  {
    return $this->id;
  }

  public function getNo()
  {
    return $this->no;
  }

  public function getName()
  {
    return $this->name;
  }

  public function getColor()
  {
    return $this->color;
  }

  public function getHp()
  {
    return $this->hp;
  }

  public function getRole()
  {
    return $this->role;
  }

  public function getCharacter()
  {
    return $this->character;
  }

  /**
   * isCharacter: whether the player has the ability of this character, be it their own or a copied one
   */
  public function isCharacter(int $character): bool
  {
    return ($this->abilityCharacter ?? $this->character) === $character;
  }

  public function getCharName()
  {
    return $this->character_name;
  }

  public function getAbilityName(): ?string
  {
    return $this->abilityName;
  }

  public function isEliminated()
  {
    return $this->eliminated;
  }

  public function isZombie()
  {
    return $this->zombie;
  }

  public function isAvailable($expansions)
  {
    return in_array($this->expansion, $expansions);
  }

  public function getPosition()
  {
    return Players::getPlayerPositions()[$this->id];
  }

  public function getText()
  {
    return $this->text;
  }

  public function getExpansion()
  {
    return $this->expansion;
  }

  public function getBullets()
  {
    return $this->bullets;
  }

  public function getHand()
  {
    return Cards::getHand($this->id);
  }

  public function getLastCardFromHand(): ?AbstractCard
  {
    return $this->getHand()->last();
  }

  public function getCardsInPlay(): Collection
  {
    return Cards::getInPlay($this->id);
  }

  public function areCardsInPlayActive(): bool
  {
    return !Rules::isIgnoreCardsInPlay() && (!Rules::isBelleStarsTurn() || $this->id === Rules::getCurrentPlayerId());
  }

  /**
   * isAffectedBy: whether a card works on the player and on the cards in front of them
   */
  public function isAffectedBy(AbstractCard $card, Player $by): bool
  {
    return true;
  }

  /**
   * keepAffected: those of the players a card of this one works on
   */
  public function keepAffected(AbstractCard $card, array $playerIds): array
  {
    return array_values(array_filter($playerIds, fn($pId) => Players::get($pId)->isAffectedBy($card, $this)));
  }

  /**
   * getActiveCardsInPlay: the cards in play that have an effect now
   */
  public function getActiveCardsInPlay(): Collection
  {
    return $this->areCardsInPlayActive() ? $this->getCardsInPlay() : new Collection();
  }

  public function getBlueCardsInPlay(): Collection
  {
    return $this->getCardsInPlay()->filter(function ($card) {
      return $card->getColor() === BLUE;
    });
  }

  public function getUsableGreenCards(): Collection
  {
    return $this->getActiveCardsInPlay()->filter(function ($card) {
      return $card->getColor() === GREEN && GreenCards::isReady($card->getId());
    });
  }

  public function getMissedWithOptions(): array
  {
    $allMissed = $this->getHand()->filter(function ($card) {
      return $card->getType() === CARD_MISSED;
    });
    return $this->addOptionsTo($allMissed, false);
  }

  /**
   * getMaxCards: how many cards the player may keep at the end of their turn
   */
  public function getMaxCards(): int
  {
    return $this->hp;
  }

  public function getBeerLifePoints(): int
  {
    return 1;
  }

  /**
   * isUsedAsMissed: a card without a Missed! symbol of its own, or a green one still in hand
   */
  public function isUsedAsMissed(AbstractCard $card): bool
  {
    return false;
  }

  /**
   * isDying: at 0 life points and not saved yet. A ghost of Ghost Town has none, but is in play
   */
  protected function isDying(): bool
  {
    return $this->hp <= 0 && $this->livingStatus !== LIVING_DEAD;
  }

  public function countHand()
  {
    return Cards::countHand($this->id);
  }

  public function isAutoPickGeneralStore()
  {
    return $this->generalStore == GENERAL_STORE_AUTO_PICK;
  }

  public function isCharacterChosen()
  {
    return $this->characterChosen;
  }
  public function isUnconscious(): bool
  {
    return $this->livingStatus === DEAD_GHOST;
  }

  public function isAgreedToDisclaimer(): ?bool
  {
    return $this->agreedToDisclaimer;
  }

  public function getUiData($currentPlayerId = null)
  {
    $current = $this->id == $currentPlayerId;
    return [
      'id' => $this->id,
      'eliminated' => (int) $this->eliminated,
      'unconscious' => $this->livingStatus === DEAD_GHOST,
      'no' => $this->no,
      'name' => $this->getName(),
      'color' => $this->color,
      'characterId' => $current || $this->isCharacterChosen() ? $this->character : null,
      'character' => $this->character_name,
      'score' => Game::get()->bga->playerScore->get($this->id),
      'powers' => $this->text,
      'hp' => $this->hp,
      'bullets' => $this->bullets,
      'hand' => $current ? $this->getHand()->toArray() : [],
      'handCount' => $this->countHand(),
      'role' => $current || $this->role == SHERIFF || $this->eliminated || $this->livingStatus !== FULLY_ALIVE || Players::isEndOfGame() ? $this->role : null,
      'inPlay' => $this->getCardsInPlay()->toArray(),

      'preferences' => $current
        ? [
          OPTION_GENERAL_STORE_LAST_CARD => $this->generalStore,
        ]
        : [],
    ] + ($this->character === VERA_CUSTER && $this->isCharacterChosen() ? ['copiedCharacterId' => VeraCopy::get($this->id)] : []);
  }

  /**
   * Returns data specific to a character
   */
  public function getUiCharacterSpecificData(): array
  {
    return [
      'characterId' => $this->character,
      'character' => $this->character_name,
      'powers' => $this->text,
      'bullets' => $this->bullets,
      'hp' => $this->bullets,
    ];
  }

  public function jsonSerialize()
  {
    return [
      'id' => $this->id,
      'characterId' => $this->character,
    ];
  }

  /**
   * saves eliminated status and hp to the database
   */
  public function save(bool $eliminate = false)
  {
    $unconsciousStatus = $eliminate ? ', `player_unconscious` = 1' : '';
    $newHP = $eliminate && $this->hp < 0 ? 0 : $this->hp;
    $newHP = is_null($newHP) ? 0 : $newHP; // Sometimes when $this->hp is null, it was causing an infinite loop
    Game::get()->DbQuery("UPDATE player SET `player_hp` = {$newHP}{$unconsciousStatus} WHERE `player_id` = {$this->id}");
    QueryBuilder::forget('player');
  }

  /*************************
   ********** Utils *********
   *************************/

  public function defaultCardsToDraw(): int
  {
    return 2;
  }

  /**
   * isPhaseOneDrawByAbility: the character draws another number of cards than everybody
   */
  public function isPhaseOneDrawByAbility(): bool
  {
    return false;
  }

  /**
   * Draw $amount card from deck and notify them
   */
  public function drawCards(int $amount, bool $publicly = false, bool $byAbility = false): ?Collection
  {
    if ($amount > 0) {
      $location = Rules::getDrawOrDiscardCardsLocation(LOCATION_DECK);
      $cards = Cards::deal($this->id, $amount, $location);
      if ($cards->count() > 0) {
        Notifications::drawCards($this, $cards, $location === LOCATION_DISCARD || $publicly, $location, byAbility: $byAbility);
      }
      if ($location === LOCATION_DISCARD && $cards->count() !== $amount) {
        $remaining = $amount - $cards->count();
        $msg = $remaining > 1 ?
          clienttranslate('The discard pile was empty so ${player_name} draws remaining cards from the deck') :
          clienttranslate('The discard pile was empty so ${player_name} draws a card from the deck');
        Notifications::showMessageToAll($msg, [ 'player' => $this ], false);
        $remainingCards = Cards::deal($this->id, $amount - $cards->count());
        Notifications::drawCards($this, $remainingCards, $publicly, byAbility: $byAbility);
        $cards = $remainingCards->merge($cards);
      }
      $this->onChangeHand();
    }
    return $cards ?? null;
  }

  /*
   * Discard a card and notify (with/without a message) it
   */
  public function discardCard($card, $silent = false)
  {
    $card->discard();
    Notifications::discardedCard($this, $card, $silent);
    $this->onChangeHand();
  }

  /*
   * Discard its weapon
   */
  public function discardWeapon()
  {
    $weapon = $this->getWeapon();
    if (!is_null($weapon)) {
      $this->discardCard($weapon, true);
    }
  }

  /*
   * Add atom to Stack to flip a card in the next state
   */
  public function addFlipAtom($src)
  {
    $atom = Stack::newAtom(ST_FLIP_CARD, [
      'pId' => $this->id,
      'src' => $src->jsonSerialize(),
    ]);
    $topAtom = Stack::top();
    if (array_key_exists('missedNeeded', $topAtom)) {
      $atom['missedNeeded'] = $topAtom['missedNeeded'];
    }
    Stack::insertOnTop($atom);
  }

  /*
   * Flip a card, notify and return the card
   */
  public function flip($src)
  {
    $cards = Cards::drawForLocation(LOCATION_FLIPPED, 1);
    $flipped = $cards->first();
    Notifications::flipCard($this, $flipped, $src);
    $this->addResolveFlippedAtom($src);
  }

  public function addResolveFlippedAtom($src)
  {
    $atom = Stack::newAtom(ST_RESOLVE_FLIPPED, [
      'pId' => $this->id,
      'src' => $src->jsonSerialize(),
    ]);
    $topAtom = Stack::top();
    if (array_key_exists('missedNeeded', $topAtom)) {
      $atom['missedNeeded'] = $topAtom['missedNeeded'];
    }
    Stack::insertOnTop($atom);
  }

  /**
   * incresase the life points of a player.
   */
  public function gainLife(int $amount = 1, bool $byAbility = false): void
  {
    if ($this->hp == $this->bullets) {
      // TODO : add notification ?
      return;
    }

    $amount = min($amount, $this->bullets - $this->hp);
    $this->hp += $amount;
    $this->save();
    Notifications::gainedLife($this, $amount, $byAbility);
  }

  /**
   * reduces the life points of a player by 1.
   * return: whether the player was eliminated
   */
  public function loseLife($amount = 1)
  {
    if ($this->hp > 0) {
      $this->hp -= $amount;
      $this->save();
      Notifications::lostLife($this, $amount);
    }
    $this->addRevivalAtomOrEliminate();
  }

  /**
   * used when player drinks a beer or Sid Ketchum uses his ability to gain life discarding 2 cards
   */
  public function addRevivalAtomOrEliminate()
  {
    if ($this->hp <= 0) {
      $isDuel = Players::getLivingPlayers()->count() <= 2;
      $beersInHand = $this->getHand()
        ->filter(function ($card) {
          return $card->getType() == CARD_BEER;
        })
        ->count();
      $isKetchumAndCanUseAbility = $this->isCharacter(SID_KETCHUM) && $this->getHand()->count() >= 2 && Rules::isAbilityAvailable();
      $canDrinkBeerToLive = (!$isDuel && $beersInHand > 0) || $isKetchumAndCanUseAbility;
      if ($beersInHand > 0 && !Rules::isBeerAvailable() && !$isKetchumAndCanUseAbility) {
        $canDrinkBeerToLive = false;
        // Assuming The Reverend is the only reason of beer unavailability status for now. This might change in future
        $msg = clienttranslate('Even though ${player_name} had beers while dying, they could not be played because of The Reverend event card');
        Notifications::tell($msg, ['player' => $this]);
      }
      $nextState = $canDrinkBeerToLive ? ST_REACT_BEER : ST_PRE_ELIMINATE_DISCARD;
      $atomType = $canDrinkBeerToLive ? 'beer' : 'eliminate';

      $eliminationAlreadyInStack = Stack::getFirstIndex([
        'type' => 'eliminate',
        'pId' => $this->getId(),
        'forceEliminate' => true,
      ]) !== -1;
      if (!$eliminationAlreadyInStack) { // This is when a ghost is dying during Ghost Town, no need to die twice
        $this->addAtomAfterCardResolution($nextState, $atomType);
      }
    }
  }

  /**
   * We expect $type to be either 'beer' or 'eliminate' so we probably need enum here
   */
  public function addAtomAfterCardResolution(int $nextState, string $type)
  {
    $ctx = Stack::getCtx();
    $atom = Stack::newAtom($nextState, [
      'type' => $type,
      'src' => $ctx['src'] ?? null,
      'attacker' => $ctx['attacker'] ?? null,
      'pId' => $this->id,
    ]);
    Stack::insertAfterCardResolution($atom, false);
  }

  /************************************
   ********** Advanced getters *********
   ************************************/

  /*
   * Return the set of all other living players
   */
  public function getOrderedOtherPlayers()
  {
    return Players::getLivingPlayerIdsStartingWith($this, false, $this->id);
  }

  /*
   * Return a random card from the hand (useful for drawing in hand for instance)
   */
  public function getRandomCardInHand($raiseException = true)
  {
    $cards = self::getHand()->toArray();
    if (empty($cards)) {
      if ($raiseException) {
        throw new \Bga\GameFramework\VisibleSystemException('Cannot draw a card in an empty hand');
      } else {
        return null;
      }
    }
    return Utils::shuffle($cards)[0];
  }

  /**
   * returns the current distance to an enemy from the view of the enemy
   * should not be called on the player checking for targets but on the other players
   */
  public function getDistanceTo(Player $enemy): int
  {
    if (Rules::isDistanceForcedToOne()) {
      $dist = 1;
    } else {
      $positions = Players::getPlayerPositions();
      $pos1 = $positions[$this->getId()];
      $pos2 = $positions[$enemy->getId()];
      $d = abs($pos2 - $pos1);
      $dist = min($d, count($positions) - $d);
    }
    foreach ($enemy->getActiveCardsInPlay() as $card) {
      if (($card->getEffect()['type'] ?? null) == RANGE_DECREASE) {
        $dist--;
      }
    }
    foreach ($this->getActiveCardsInPlay() as $card) {
      if (($card->getEffect()['type'] ?? null) == RANGE_INCREASE) {
        $dist++;
      }
    }
    return $dist;
  }

  public function isInRange($enemy, $range)
  {
    return $enemy->getDistanceTo($this) <= $range;
  }

  public function getDistances(): array
  {
    $dist = [];
    foreach (Players::getLivingPlayers() as $pId => $player2) {
      $distance = $player2->getDistanceTo($this) - $this->getSightBonus();
      // Rulebook, Scope: distances less than 1 are considered to be 1
      $dist[$pId] = $pId == $this->id ? $distance : max(1, $distance);
    }
    return $dist;
  }

  protected function getSightBonus(): int
  {
    return 0;
  }

  /**
   * getPlayerInRange : Returns the players ids in range of weapon
   */
  public function getPlayersInRange($range = null)
  {
    $range = $range ?? $this->getRange();
    return Players::getLivingPlayers()
      ->filter(function ($player) use ($range) {
        return $this->isInRange($player, $range); //($player->getDistanceTo($this) <= $range); // TODO : use isInRange => weird bug...
      })
      ->getIds();
  }

  /**
   * getWeapon : Returns weapon card of player, or null if not equipped
   */
  public function getWeapon(): ?AbstractCard
  {
    return $this->findWeapon($this->getCardsInPlay());
  }

  private function getActiveWeapon(): ?AbstractCard
  {
    return $this->findWeapon($this->getActiveCardsInPlay());
  }

  private function findWeapon(Collection $cards): ?AbstractCard
  {
    return $cards->reduce(function ($weapon, $card) {
      return $card->isWeapon() ? $card : $weapon;
    }, null);
  }

  /**
   * getRange : Returns the range of player's weapon
   */
  public function getRange()
  {
    $weapon = $this->getActiveWeapon();
    return is_null($weapon) ? 1 : $weapon->getEffect()['range'];
  }

  public function hasUnlimitedBangs()
  {
    $weapon = $this->getActiveWeapon();
    return !is_null($weapon) && $weapon->getType() === CARD_VOLCANIC;
  }

  /*
   * return the list of bang cards (for indians and duel for instance)
   */
  public function getBangCards($options = [])
  {
    if (empty($options)) {
      $options = ['target_types' => [TARGET_NONE]];
    }
    $mustPlayCardId = GameOptions::isEvents() && Globals::getIsMustPlayCard() ? Globals::getMustPlayCardId() : null;
    $cards = $this->getHand()
      ->filter(function ($card) {
        return $card->getType() == CARD_BANG;
      })
      ->map(function ($card) use ($mustPlayCardId, $options) {
        return [
          'id' => $card->getId(),
          'options' => $options,
          'amount' => 1,
          'mustPlay' => $card->getId() === $mustPlayCardId,
        ];
      })
      ->toArray();

    return [
      'cards' => $cards,
      'character' => null,
    ];
  }

  /*
   * return the list of beer cards
   */
  public function getBeerCards()
  {
    return $this->getHand()->filter(function ($card) {
      return $card->getType() == CARD_BEER;
    });
  }

  /*
   * Return the list of beer option for reacting when dying
   * Overwritten by Sid Ketchum
   */
  public function getBeerOptions()
  {
    $beerCards = Rules::isBeerAvailable() ? $this->getBeerCards()->toArray() : [];
    return [
      'cards' => $beerCards,
    ];
  }

  /**
   * Returns defensive options
   */
  public function getDefensiveOptions(): array
  {
    $missedNeeded = Stack::top()['missedNeeded'] ?? 1;
    $targetCardId = Stack::top()['targetCardId'] ?? null;

    // Defensive cards in hand, then green ones in play
    $res = $this->getHand()
      ->filter(function ($card) {
        return $card->getColor() == BROWN;
      })
      ->merge($this->getUsableGreenCards())
      ->filter(function ($card) {
        return $card->getEffectType() == DEFENSIVE;
      })
      ->map(function ($card) use ($missedNeeded, $targetCardId) {
        return [
          'id' => $card->getId(),
          // The card a Ricochet is aimed at is used on its own
          'amount' => $card->getId() === $targetCardId ? 1 : $missedNeeded,
          'options' => ['target_types' => [TARGET_NONE]],
        ];
      })
      ->toArray();

    // Barrel
    $card = $this->getActiveCardsInPlay()->reduce(function ($barrel, $card) {
      return $card->getType() === CARD_BARREL && !$card->wasPlayed() ? $card : $barrel;
    }, null);
    if (!is_null($card)) {
      $res[] = [
        'id' => $card->getId(),
        'amount' => 1,
        'options' => ['target_types' => [TARGET_NONE]],
      ];
    }

    return [
      'cards' => array_values($res),
      'character' => null,
    ];
  }

  public function getPhaseOneRules($defaultAmount, $isAbilityAvailable = true)
  {
    return [
      RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => $defaultAmount,
      RULE_PHASE_ONE_PLAYER_ABILITY_DRAW => false,
      RULE_PHASE_ONE_CARDS_DRAW_END => 0
    ];
  }

  public function hasCardCopyInPlay($targetCard)
  {
    $equipment = $this->getCardsInPlay();
    foreach ($equipment as $card) {
      if ($card->getType() == $targetCard->getType()) {
        return true;
      }
    }
    return false;
  }

  /**
   * getBothCharacters: returns randomly chosen two characters to choose from
   */
  public function getBothCharacters(): array
  {
    return [$this->character, $this->altCharacter];
  }

  /***************************************
   ****************************************
   **************** Actions ***************
   ****************************************
   ***************************************/

  /**
   * startOfTurn: is called at the beginning of each turn (before the drawing phase)
   */
  public function startOfTurn()
  {
    $equipment = $this->getCardsInPlay()->toArray();

    // Sort cards to make sure dynamite gets handled before jail
    usort($equipment, function ($a, $b) {
      return $a->getType() <=> $b->getType();
    });

    foreach ($equipment as $card) {
      $card->startOfTurn($this);
    }
  }

  /**
   * getHandOptions: give the list of playable cards in hand and of green cards to use, along with their options
   */
  public function getHandOptions()
  {
    return [
      'cards' => array_merge($this->addOptionsTo($this->getHand()), $this->getGreenCardsWithOptions()),
      'character' => null,
    ];
  }

  private function getGreenCardsWithOptions(): array
  {
    return $this->getUsableGreenCards()
      ->map(function ($card) {
        return [
          'id' => $card->getId(),
          'options' => $card->getUseOptions($this),
          'type' => $card->getType(),
          'mustPlay' => false,
        ];
      })
      ->filter(function ($card) {
        return !is_null($card['options']);
      })
      ->toArray();
  }

  /**
   * Calamity Janet returns Bang + Missed here
   */
  public function getBangCardTypes(): array
  {
    return [CARD_BANG];
  }

  /**
   * addOptionsTo: adds cards options in order to send them to frontend
   */
  public function addOptionsTo(Collection $cards, bool $filterNullOptions = true): array
  {
    $mustPlayCardId = GameOptions::isEvents() && Globals::getIsMustPlayCard() ? Globals::getMustPlayCardId() : null;
    $cards = $cards
      ->map(function ($card) use ($mustPlayCardId) {
        return [
          'id' => $card->getId(),
          'options' => $card->getPlayOptions($this),
          'type' => $card->getType(),
          'mustPlay' => $card->getId() === $mustPlayCardId,
        ];
      });
    if ($filterNullOptions) {
      $cards = $cards->filter(function ($card) {
        return !is_null($card['options']);
      });
    }
    return $cards->toArray();
  }

  /**
   * playCard: play a card given by id with args to specify the chosen option
   */
  public function playCard(AbstractCard $card, array $args)
  {
    if ($card instanceof GreenCard && in_array($card->getId(), $this->getCardsInPlay()->getIds())) {
      Notifications::greenCardUsed($this, $card, $args);
      $card->use($this, $args);
    } else {
      Notifications::cardPlayed($this, $card, $args);
      $card->play($this, $args);
    }
    Notifications::updateDistances();
    $this->onChangeHand();
  }

  /**
   * attack : performs an attack on all given players
   */
  public function attack(AbstractCard $card, array $playerIds, ?int $targetCardId = null, bool $secondMissedNeeded = false): void
  {
    $atom = $this->getReactAtomForAttack($card, $targetCardId, $secondMissedNeeded);
    foreach (array_reverse($playerIds) as $pId) {
      $atom['pId'] = $pId;
      Stack::insertOnTop($atom);
    }
  }

  public function attackAllOthers(AbstractCard $card): void
  {
    $others = $this->getOrderedOtherPlayers();
    $affected = $this->keepAffected($card, $others);
    foreach (array_diff($others, $affected) as $pId) {
      Notifications::unaffected(Players::get($pId), $card);
    }
    $this->attack($card, $affected);
  }

  public function getReactAtomForAttack(AbstractCard $card, ?int $targetCardId, bool $secondMissedNeeded): array
  {
    $srcName = $card->getName();
    if ($this->isCharacter(CALAMITY_JANET) && $card->getType() == CARD_MISSED) {
      $srcName = clienttranslate('Missed used as a BANG! by Calamity Janet');
    }

    if (is_null($targetCardId)) { // Standard shot to player themselves
      $msgActive = clienttranslate('${you} may react to ${src_name}');
      $msgInactive = clienttranslate('${actplayer} may react to ${src_name}');
      $targetCardName = '';
    } else { // Ricochet to some card in play
      $targetCard = Cards::get($targetCardId);
      $msgActive = clienttranslate('${you} may react to ${src_name} ricocheting to ${target_card_name}');
      $msgInactive = clienttranslate('${actplayer} may react to ${src_name} ricocheting to ${target_card_name}');
      $targetCardName = $targetCard->getName();
    }

    $data = [
      'targetCardId' => $targetCardId,
      'msgActive' => $msgActive,
      'msgInactive' => $msgInactive,
      'src_name' => $srcName,
      'target_card_name' => $targetCardName,
      'src' => $card->jsonSerialize(),
      'attacker' => $this->id,
      'missedNeeded' => 1,
    ];
    if ($secondMissedNeeded) {
      $data['missedNeeded'] = 2;
      $data['msgActive'] = clienttranslate('${you} may react to ${src_name} with ${missedNeeded} Missed!');
      $data['msgInactive'] = clienttranslate('${actplayer} may react to ${src_name} with ${missedNeeded} Missed!');
    }

    return Stack::newAtom(ST_REACT, $data);
  }

  public function useAbility($args = null)
  {
    throw new \Bga\GameFramework\VisibleSystemException('You cannot use this ability!');
  }

  /**
   * react: whenever a player react by passing or playing a card
   */
  public function react($ids)
  {
    $ctxSrc = Stack::getCtx()['src'];
    // If characterId is set, the player was reacting to its ability, not to a card (eg Kit Carlson)
    if (isset($ctxSrc['characterId'])) {
      $this->useAbility($ids);
      return;
    }

    $attackingCard = Cards::getCardByType($ctxSrc['type']);
    if (is_null($ids)) {
      // PASS
      return $attackingCard->pass($this);
    } else {
      if (!is_array($ids)) {
        $ids = [$ids];
      }

      foreach ($ids as $id) {
        $reactionCard = Cards::get($id);
        $isFromHand = in_array($id, $this->getHand()->getIds());
        $attackingCard->react($reactionCard, $this);
        // A General Store pick is gained, not played, so Law Of The West doesn't restrict it
        if ($this->getId() === Rules::getCurrentPlayerId() && $attackingCard->getType() !== CARD_GENERAL_STORE) {
          MustPlayCard::check($reactionCard, $this);
        }
        if ($isFromHand) {
          $this->onHandCardUsedToReact($reactionCard);
        }
        $this->onChangeHand();
        $this->notifyAboutAnotherMissed();
      }
    }
  }

  protected function notifyAboutAnotherMissed()
  {
    $nextAtom = Stack::getNextState();
    $nextAtomIsAttack = isset($nextAtom['type']) && $nextAtom['type'] === 'attack';
    $nextAtomMissedNeeded = isset($nextAtom['missedNeeded']) ? $nextAtom['missedNeeded'] : -1;
    $topAtom = Stack::top();
    $topAtomMissedNeeded = isset($topAtom['missedNeeded']) ? $topAtom['missedNeeded'] : -1;
    if ($nextAtomIsAttack && $nextAtomMissedNeeded == 1 && $topAtomMissedNeeded == 2) {
      Notifications::tell(clienttranslate('But ${player_name} needs another Missed!'), [
        'player_name' => $this->getName(),
      ]);
    }
  }

  /**
   *
   */
  public function prepareSelection($source, $playerIds, $isPrivate, $amountToPick, $toResolveFlipped = false)
  {
    $src = $source instanceof Player ? $source->getAbilityName() : $source->getName();
    $ctx = Stack::getCtx();
    $atom = Stack::newAtom(ST_SELECT_CARD, [
      'src_name' => $src,
      'amountToPick' => $amountToPick,
      'isPrivate' => $isPrivate,
      'toResolveFlipped' => $toResolveFlipped,
      'src' => $source->jsonSerialize(),
      'storeResult' => isset($ctx['storeResult']) && $ctx['storeResult'],
    ]);

    foreach (array_reverse($playerIds) as $pId) {
      $atom['pId'] = $pId;
      Stack::insertOnTop($atom);
    }
  }

  /**
   * Eliminate a player
   */
  public function eliminate()
  {
    $ctx = Stack::getCtx();

    // get player who eliminated this player
    $byPlayer = null;
    if (array_key_exists('attacker', $ctx) && $ctx['attacker'] != null && $ctx['attacker'] != $this->id) {
      $byPlayer = Players::get($ctx['attacker']);
    }

    // Discard cards
    $this->discardAllCards();
    // Eliminate player
    $forceEliminate = array_key_exists('forceEliminate', $ctx) && $ctx['forceEliminate'];
    // A ghost has had their Ghost Town turn, so only a card still to come can bring them back once more
    $isLeavingGhost = $forceEliminate || $this->livingStatus === LIVING_DEAD;
    $canReturn = $isLeavingGhost ? EventCards::isResurrectionToCome($this) : EventCards::isResurrectionPossible($this);
    if (!$canReturn) {
      Game::get()->eliminatePlayer($this->id);
      QueryBuilder::forget('player');
      $this->eliminated = true;
    } else {
      if (Globals::getEliminatedFirstPId() === 0) {
        Globals::setEliminatedFirstPId($this->id);
      }
      Notifications::playerUnconscious($this);
    }
    $this->save(true);
    VeraCopy::forget($this);

    // Check if game should end
    if (Stack::isItLastElimination() && Players::isEndOfGame()) {
      EndOfGame::setWinners();
    }

    Notifications::playerEliminated($this);

    // Remove all related nodes that could still be there (reactions/powers)
    Stack::removePlayerAtoms($this->id);

    // Somebody already dead who quits the table is not eliminated a second time
    if (!$this->isUnconscious()) {
      foreach (Players::getLivingPlayers($this->id) as $player) {
        $player->onPlayerEliminated($this);
      }
    }

    //handle rewards/penalties
    if ($byPlayer != null) {
      if ($this->getRole() == OUTLAW) {
        $byPlayer->drawCards(3);
      }
      if ($this->getRole() == DEPUTY && $byPlayer->getRole() == SHERIFF) {
        Notifications::tell(clienttranslate('The Sheriff eliminated his Deputy and must discard all cards'), []);
        return $byPlayer->getId();
      }
    }

    return true;
  }

  /**
   * Happens when dead or Sheriff killed one of its deputy
   */
  public function discardAllCards()
  {
    $hand = $this->getHand();
    $equipment = $this->getCardsInPlay();
    $allCards = $equipment->merge($hand);
    Cards::discardMany($allCards);
    Notifications::discardedCards($this, $allCards->getIds());
    $this->onChangeHand();
  }

  /**
   * called whenever another player has been eliminated, before the reward and the Sheriff's penalty
   */
  public function onPlayerEliminated(Player $player): void
  {
  }

  /**
   * called while the player still has their cards, for Vulture Sam
   */
  public function onPlayerPreEliminated($player)
  {
  }

  public function takeByAbility(Player $victim, AbstractCard $card, bool $isInPlay): void
  {
    Cards::move($card->getId(), LOCATION_HAND, $this->id);
    Notifications::stoleCard($this, $victim, $card, $isInPlay, byAbility: true);
  }

  /** The player leaves the game while choosing from the selection */
  public function abandonSelection(array $ctx): void
  {
    $cards = Cards::getSelection()->toArray();
    if ($ctx['toResolveFlipped'] ?? false) {
      // Lucky Duke: both cards have been shown
      foreach ($cards as $card) {
        Cards::discard($card);
        Notifications::discardedCard($this, $card, true);
      }
    } elseif (!empty($cards)) {
      // General Store: their pick leaves with them
      $card = Utils::shuffle($cards)[0];
      Cards::discard($card);
      Notifications::discardedCard($this, $card);
    }
  }

  /**
   * called once a card of the hand has answered an attack, or a Beer has been drunk by a dying player
   */
  public function onHandCardUsedToReact(AbstractCard $card): void
  {
  }

  /**
   * called whenever the hand of player change
   * atm just for Suzy
   */
  public function onChangeHand()
  {
    Notifications::updateHand($this);
    $this->forgetLostMustPlayCard();
    $this->checkHand();
  }

  /**
   * Law Of The West: a card that left the hand unplayed, say to their own Cat Balou, can no longer be forced
   */
  public function forgetLostMustPlayCard(): void
  {
    $cardId = Globals::getMustPlayCardId();
    if ($cardId !== 0 && $this->id == Rules::getCurrentPlayerId() && !in_array($cardId, $this->getHand()->getIds())) {
      Globals::setMustPlayCardId(0);
      Globals::setIsMustPlayCard(false);
    }
  }

  public function checkHand()
  {
  }

  public function setGeneralStorePref($value)
  {
    self::DB()->update(['player_autopick_general_store' => $value], $this->id);
  }

  /**
   * swapCharactersIfNeeded: sets correct character chosen by a player and sets a corresponding flag
   */
  public function swapCharactersIfNeeded(int $chosenCharacterId)
  {
    if (!in_array($chosenCharacterId, [$this->character, $this->altCharacter])) {
      throw new \Bga\GameFramework\VisibleSystemException("Character id {$chosenCharacterId} is not in the list of possible characters to choose. Please report a bug.");
    }

    if ($this->altCharacter === $chosenCharacterId) {
      $newParams = [];
      $newParams['player_character'] = $chosenCharacterId;
      $newParams['player_alt_character'] = $this->character;
      $this->altCharacter = $this->character;
      $this->character = $chosenCharacterId;
      self::DB()->update($newParams, $this->id);
    }
  }

  /**
   * setupChosenCharacter: finishes up everything related to character before game starts
   */
  public function setupChosenCharacter()
  {
    $characterObject = Players::getCharacter($this->character);
    $bullets = $characterObject->getBullets();
    if ($this->role === SHERIFF) {
      $bullets++;
    }
    $newParams = [
      'player_character_chosen' => 1,
      'player_hp' => $bullets,
      'player_bullets' => $bullets,
    ];
    self::DB()->update($newParams, $this->id);
  }

  public function resurrect(int $hpAmount = 0): void
  {
    if ($hpAmount === 0) {
      $params = ['player_unconscious' => 2];
    } else {
      $params = ['player_unconscious' => 0, 'player_hp' => $hpAmount];
    }
    $this->hp = $hpAmount;
    self::DB()->update($params, $this->id);
  }

  public function agreeToDisclaimer()
  {
    self::DB()->update(['player_agreed_to_disclaimer' => true], $this->id);
  }

  /**
   * Whether the card can be played now, on oneself too: a Panic!, a Cat Balou or a Jail
   */
  public function isCardPlayable(AbstractCard $card): bool
  {
    $options = array_column($this->getHandOptions()['cards'], 'options', 'id')[$card->getId()] ?? null;
    if (is_null($options)) {
      return false;
    }
    if (in_array(TARGET_NONE, $options['target_types'])) {
      return true;
    }

    $targets = $options['targets'];
    if (in_array(TARGET_CARD, $options['target_types'])) {
      $targets = array_filter($targets, function ($pId) use ($card) {
        $target = Players::get($pId);
        $inHand = $target->getHand()->getIds();
        return !empty(array_diff($inHand, [$card->getId()])) || $target->getCardsInPlay()->count() > 0;
      });
    } elseif ($card->getType() !== CARD_JAIL) {
      $targets = array_diff($targets, [$this->id]);
    }
    return !empty($targets);
  }

  /**
   * We use this method when isCardPlayable() returned that this card is not playable, so we need a reason
   */
  public function getNonPlayabilityReason(int $lastCardType): string
  {
    switch ($lastCardType) {
      case CARD_MISSED:
        return clienttranslate('Missed! cards could not be played on your turn');
      case CARD_BANG:
      case CARD_PANIC:
        return clienttranslate('distance to all other players is too high');
      default:
        return clienttranslate('no reason actually, please report a bug if you see this message');
    }
  }
}
