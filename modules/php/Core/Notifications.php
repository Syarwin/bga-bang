<?php
namespace Bga\Games\Bang\Core;
use Bga\Games\Bang\Helpers\Collection;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\AbstractEventCard;

/*
 * Notifications
 */
class Notifications
{
  protected static function notifyAll($name, $msg, $data)
  {
    self::updateArgs($data);
    self::nameAbility($msg, $data);
    Game::get()->bga->notify->all($name, $msg, $data);
  }

  protected static function notify($pId, $name, $msg, $data)
  {
    self::updateArgs($data);
    self::nameAbility($msg, $data);
    $pId = is_int($pId) ? $pId : $pId->getId();
    Game::get()->bga->notify->player($pId, $name, $msg, $data);
  }

  public static function updateHand(Player $player, string $msg = '', string $msgYou = '', ?AbstractCard $card = null, ?Player $ignorePlayer = null): void
  {
    $data = [
      'player' => $player,
      'total' => $player->getHand()->count(),
      'msgYou' => $msgYou,
    ];
    if ($card) {
      $data['card'] = $card;
    }
    if ($ignorePlayer) {
      $data['ignore'] = [$ignorePlayer];
    }
    self::notifyAll('updateHand', $msg, $data);
  }

  public static function studioReload()
  {
    self::notifyAll('studioReload', '', []);
  }

  public static function showMessage($playerId, $message)
  {
    self::notify($playerId, 'showMessage', $message, []);
  }

  public static function showMessageToAll($message, $data = [], $showAsPopup = true)
  {
    $data['showAsPopup'] = $showAsPopup;
    self::notifyAll( 'showMessage', $message, $data);
  }

  /**
   * cardPlayed: called once a card is played
   */
  public static function cardPlayed($player, $card, $args = [])
  {
    $msg = clienttranslate('${player_name} plays ${card_name}');
    $data = [
      'msgYou' => clienttranslate('${You} play ${card_name}'),
      'player' => $player,
      'card' => $card,
      'target' => $card->isEquipment() ? LOCATION_INPLAY : LOCATION_DISCARD,
    ];

    if (isset($args['player'])) {
      $msg = clienttranslate('${player_name} plays ${card_name} and chooses ${player_name2} as target');
      $data['msgYou'] = clienttranslate('${You} play ${card_name} and choose ${player_name2} as target');
      if (isset($args['asBang'])) {
        $msg = clienttranslate('${player_name} plays ${card_name} as BANG! and chooses ${player_name2} as target');
        $data['msgYou'] = clienttranslate('${You} play ${card_name} as BANG! and choose ${player_name2} as target');
      }
      if ($args['type'] === LOCATION_INPLAY) {
        $msg = clienttranslate('${player_name} plays ${card_name} and chooses ${player_name2}\'s card ${target_card_name} as a target');
        $data['msgYou'] = clienttranslate('${You} play ${card_name} and choose ${player_name2}\'s card ${target_card_name} as a target');
        $data += self::targetCardArgs($args['arg']);
      }

      $data['player2'] = Players::get($args['player']);
    }
    if ($card->getColor() === GREEN) {
      $data['isWaiting'] = true;
    }

    self::notifyAll('cardPlayed', $msg, $data);
  }

  private static function targetCardArgs($cardId): array
  {
    $targetCard = Cards::get($cardId);
    return [
      'target_card' => $targetCard,
      'target_card_name' => $targetCard->getName(),
      'i18n' => ['target_card_name'],
      'preserve' => [$targetCard],
    ];
  }

  /** From in front of the player to the discard pile */
  public static function greenCardUsed($player, $card, $args = [])
  {
    $msg = clienttranslate('${player_name} uses ${card_name}');
    $data = [
      'msgYou' => unreleased('${You} use ${card_name}'),
      'player' => $player,
      'card' => $card,
      'target' => LOCATION_DISCARD,
    ];
    if (isset($args['player'])) {
      $msg = unreleased('${player_name} uses ${card_name} and chooses ${player_name2} as target');
      $data['msgYou'] = unreleased('${You} use ${card_name} and choose ${player_name2} as target');
      if ($args['type'] === LOCATION_INPLAY) {
        $msg = unreleased('${player_name} uses ${card_name} and chooses ${player_name2}\'s card ${target_card_name} as a target');
        $data['msgYou'] = unreleased('${You} use ${card_name} and choose ${player_name2}\'s card ${target_card_name} as a target');
        $data += self::targetCardArgs($args['arg']);
      }
      $data['player2'] = Players::get($args['player']);
    }

    self::notifyAll('cardPlayed', $msg, $data);
  }

  public static function cardUsedAsMissed(Player $player, AbstractCard $card): void
  {
    self::notifyAll('cardPlayed', unreleased('${player_name} uses ${card_name} as a Missed!'), [
      'msgYou' => unreleased('${You} use ${card_name} as a Missed!'),
      'player' => $player,
      'card' => $card,
      'target' => LOCATION_DISCARD,
    ]);
  }

  public static function unaffected(Player $player, AbstractCard $card): void
  {
    self::tell(unreleased('${card_name} has no effect on ${player_name}'), ['player' => $player, 'card' => $card, 'byAbility' => true]);
  }

  public static function greenCardsReady()
  {
    self::notifyAll('greenCardsReady', '', []);
  }

  public static function lostLife($player, $amount = 1)
  {
    $msg = clienttranslate('${player_name} loses ${amount} life points');
    $msgYou = clienttranslate('${You} lose ${amount} life points');
    if ($amount == 1) {
      $msg = clienttranslate('${player_name} loses a life point');
      $msgYou = clienttranslate('${You} lose a life point');
    }

    self::notifyAll('updateHP', $msg, [
      'player' => $player,
      'hp' => $player->getHp(),
      'amount' => $amount,
      'msgYou' => $msgYou,
    ]);
  }

  public static function gainedLife(Player $player, int $amount, bool $byAbility = false): void
  {
    $msg = clienttranslate('${player_name} gains ${amount} life points');
    $msgYou = clienttranslate('${You} gain ${amount} life points');
    if ($amount == 1) {
      $msg = clienttranslate('${player_name} gains a life point');
      $msgYou = clienttranslate('${You} gain a life point');
    }

    self::notifyAll('updateHP', $msg, [
      'player' => $player,
      'byAbility' => $byAbility,
      'hp' => $player->getHp(),
      'amount' => $amount,
      'msgYou' => $msgYou,
    ]);
  }

  public static function drawCards(
    Player $player,
    Collection $cards,
    bool $public = false,
    string $src = LOCATION_DECK,
    bool $silent = false,
    bool $isSelection = false,
    bool $notifyTargetOnly = false,
    bool $byAbility = false
  ): void
  {
    $amount = $cards->count();
    $data = [
      'i18n' => ['src_name'],
      'src_name' => $src === LOCATION_DECK ? clienttranslate('the deck') : clienttranslate('the discard pile'),
      'player' => $player,
      'byAbility' => $byAbility,
      'amount' => $amount,
      'cards' => $cards->toArray(),
      'src' => $src,
      'target' => LOCATION_HAND,
      'deckCount' => Cards::getDeckCount(),
      'isSelection' => $isSelection,
    ];

    if ($src === LOCATION_DISCARD) {
      $data['nextCard'] = Cards::getTopOf(LOCATION_DISCARD);
    }

    // Notify player
    if ($amount === 1) {
      $msg = $silent ? '' : clienttranslate('You draw ${card_name} from ${src_name}');
      $data['card'] = $cards->first();
    } else {
      $msg = $silent ? '' : clienttranslate('You draw ${amount} cards from ${src_name}');
    }
    self::notify($player, 'cardsGained', $msg, $data);

    // Notify everyone else
    if (!$notifyTargetOnly) {
      if (!$public) {
        unset($data['card']);
        unset($data['cards']);
        $msg =
          $amount === 1
            ?
            clienttranslate('${player_name} draws a card from ${src_name}')
            :
            clienttranslate('${player_name} draws ${amount} cards from ${src_name}');
      } else {
        if ($amount === 1) {
          $msg = clienttranslate('${player_name} draws ${card_name} from ${src_name}');
        } else {
          $msg = clienttranslate('${player_name} draws ${amount} cards from ${src_name}');
        }
      }
      $data['ignore'] = [$player];
      if ($silent) {
        $msg = '';
      }
      Notifications::notifyAll('cardsGained', $msg, $data);
    }
  }

  public static function drawCardFromDiscard(Player $player, Collection $cards, bool $silent = false, bool $byAbility = false): void
  {
    self::drawCards($player, $cards, true, LOCATION_DISCARD, $silent, byAbility: $byAbility);
  }

  // For general store
  public static function chooseCard($player, $card)
  {
    $msg = clienttranslate('${player_name} chooses ${card_name}');
    Notifications::notifyAll('cardsGained', $msg, [
      'msgYou' => clienttranslate('${You} choose ${card_name}'),
      'player' => $player,
      'card' => $card,
      'amount' => 1,
      'src' => LOCATION_DECK,
      'target' => LOCATION_HAND,
      'deckCount' => Cards::getDeckCount(),
    ]);
  }

  public static function discardedCard($player, $card, $silent = false)
  {
    self::notifyAll('cardLost', '', [
      'player' => $player,
      'card' => $card,
    ]);
    if ($silent) {
      return;
    }

    $msg = clienttranslate('${player_name} discards ${card_name}');
    $msgYou = clienttranslate('${You} discard ${card_name}');
    self::updateHand($player, $msg, $msgYou, $card);
  }

  public static function discardedCardToDeck(Player $player, AbstractCard $card, bool $silent = false, bool $notifyTargetOnly = false): void
  {
    $data = [
      'player' => $player,
      'card' => $card,
      'deckCount' => Cards::getDeckCount(),
      'total' => $player->getHand()->count(),
      'msgYou' => $silent ? '' : clienttranslate('${You} discard ${card_name} face down on the deck'),
    ];
    self::notify($player, 'cardLostToDeck', '', $data);
    if (!$notifyTargetOnly) {
      $data['ignore'] = [$player];
      unset($data['card']);
      self::notifyAll('cardLostToDeck', '', $data);
    }
    $msg = $silent ? '' : clienttranslate('${player_name} discards a card face down on the deck');
    self::updateHand($player, $msg, '', null, $player);
  }

  public static function discardedCards(Player $player, array $cardIds, bool $silent = false, string $destination = LOCATION_DISCARD): void
  {
    $cards = Cards::getMany($cardIds);

    // We don't use foreach here because we care about the order of discarding
    for ($i = 0; $i < count($cardIds); $i++) {
      $cId = $cardIds[$i];
      $card = $cards[$cId];
      if ($destination === LOCATION_DISCARD) {
        self::discardedCard($player, $card, $silent);
      } else {
        self::discardedCardToDeck($player, $card);
      }
    }
  }

  public static function stoleCard(Player $receiver, Player $victim, AbstractCard $card, bool $equipped, bool $byAbility = false): void
  {
    $data = [
      'player' => $receiver,
      'byAbility' => $byAbility,
      'player2' => $victim,
      'card' => $card,
      'amount' => 1,
      'src' => $victim->getId(),
      'target' => LOCATION_HAND,
      'deckCount' => Cards::getDeckCount(),
    ];

    // Notify receiver and victim
    self::notify($receiver, 'cardsGained', clienttranslate('You stole ${card_name} from ${player_name2}'), $data);
    if ($victim->getId() !== $receiver->getId()) {
      self::notify($victim, 'cardsGained', clienttranslate('${player_name} stole your ${card_name}'), $data);
    }

    // Notify everyone else
    $data['ignore'] = [$receiver, $victim];
    if ($equipped) {
      Notifications::notifyAll('cardsGained', clienttranslate('${player_name} stole ${card_name} from ${player_name2}'), $data);
    } else {
      unset($data['card']);
      Notifications::notifyAll('cardsGained', clienttranslate('${player_name} stole a card from ${player_name2}'), $data);
    }

    self::updateHand($receiver);
    self::updateHand($victim);
    self::updateDistances();
  }

  // todo change notif name
  public static function tell($msg, $args = [])
  {
    self::notifyAll('debug', $msg, $args);
  }

  /** $msgByEvent is told instead when the active event turned the flip around */
  public static function flipResult($suitOverrideInfo, $msg, $msgByEvent, $args = [])
  {
    self::tell($suitOverrideInfo['eventChangedResult'] ? $msgByEvent : $msg, $args + $suitOverrideInfo);
  }

  /**
   * drawing a card for cards like barrel, jail, etc.
   */
  public static function flipCard($player, $card, $src, $isMessage = true)
  {
    $src_name = $src instanceof AbstractCard || $src instanceof AbstractEventCard ? $src->getName() : $src->getAbilityName();

    $msgOthers = $isMessage ? clienttranslate('${player_name} draws ${card_name} for ${src_name}\'s effect') : '';
    $msgYou = $isMessage ? clienttranslate('${You} draw ${card_name} for ${src_name}\'s effect') : '';
    self::notifyAll('flipCard', $msgOthers, [
      'msgYou' => $msgYou,
      'i18n' => ['src_name'],
      'player' => $player,
      'card' => $card,
      'src_name' => $src_name,
      'src_id' => $src->getId(),
      'deckCount' => Cards::getDeckCount(),
      'event' => EventCards::getActive(),
    ]);
  }

  public static function useCard($player, $card)
  {
    self::notifyAll('message', clienttranslate('${player_name} uses ${card_name}'), [
      'player' => $player,
      'card' => $card,
    ]);
  }

  /**
   * When a card moves from one player(inplay) to another player(inplay).
   * Probably needed only for dynamite
   */
  public static function moveCard($card, $player, $target)
  {
    Notifications::notifyAll('cardsGained', clienttranslate('${card_name} moves to ${player_name}'), [
      'card' => $card,
      'player' => $target,
      'player2' => $player,
      'target' => LOCATION_INPLAY,
      'src' => $player->getId(),
      'amount' => 1,
    ]);
  }

  public static function updateDistances()
  {
    self::notifyAll('updateDistances', '', [
      'distances' => Players::getDistances(),
    ]);
  }

  public static function playerEliminated($player)
  {
    /*
    THIS IS HANDLED BY BGA FRAMEWORK THAT SENDS A NOTIFICATION WHEN A PLAYER GET ELIMINATED FROM THE GAME
    self::notifyAll('playerEliminated', clienttranslate('${player_name} is eliminated'), [
      'player' => $player,
    ]);
    */
    if ($player->getRole() != SHERIFF) {
      self::notifyAll(
        'updatePlayers',
        clienttranslate('${player_name} was a ${role_name}.'),
        self::getDataToUpdatePlayer($player)
      );
      self::updateDistances();
    }
  }

  public static function revealPlayersRolesEndOfGame()
  {
    $players = Players::getLivingPlayers();
    foreach ($players as $player) {
      self::notifyAll('updatePlayersRoles', '', self::getDataToUpdatePlayer($player));
    }
  }

  private static function getDataToUpdatePlayer($player)
  {
    return [
      'i18n' => ['role_name'],
      'player' => $player,
      'role_name' => self::getRoleName($player),
      'players' => Players::getUiData(0),
    ];
  }

  private static function getRoleName($n)
  {
    return [
      clienttranslate('Sheriff'),
      clienttranslate('Deputy'),
      clienttranslate('Outlaw'),
      clienttranslate('Renegade'),
    ][$n->getRole()];
  }

  public static function reshuffle()
  {
    self::notifyAll('reshuffle', clienttranslate('Reshuffling the deck.'), [
      'deckCount' => Cards::getDeckCount(),
    ]);
  }

  /**
   * characterChosen: send all info about
   */
  public static function characterChosen(Player $player)
  {
    $characterName = $player->getCharName();
    $msg = clienttranslate('${player_name} chose ${character_name} as a character');
    self::notifyAll('characterChosen', $msg, [
      'character_name' => $characterName,
      'character' => $player->getUiCharacterSpecificData(),
      'player' => $player,
    ]);
  }

  /** $character: null when the copied ability is gone */
  public static function characterCopied(Player $vera, ?int $character): void
  {
    $data = ['player' => $vera, 'copiedCharacterId' => $character];
    if ($character === null) {
      self::notifyAll('characterCopied', '', $data);
      return;
    }
    self::notifyAll('characterCopied', unreleased('${player_name} has the ability of ${character_name} until their next turn'), $data + [
      'msgYou' => unreleased('${You} have the ability of ${character_name} until your next turn'),
      'character_name' => $vera->getAbilityName(),
      // Her own, where byAbility would name the copied one
      'ability_name' => $vera->getCharName(),
      'i18n' => ['character_name'],
    ]);
  }

  public static function newEvent(AbstractEventCard $eventCard, ?AbstractEventCard $nextEventCard)
  {
    $msg = clienttranslate('${eventActiveName} is now active!');
    self::notifyAll('newEvent', $msg, [
      'eventActive' => $eventCard,
      'eventActiveName' => $eventCard->getName(),
      'eventNext' => $nextEventCard,
      'eventsDeckCount' => EventCards::getDeckCount(),
    ]);
  }

  /**
   * playerUnconscious: send when player died but might be resurrected
   */
  public static function playerUnconscious(Player $player)
  {
    $msg = clienttranslate('${player_name} is eliminated but might be back at some point...');
    self::notifyAll('playerUnconscious', $msg, [
      'player' => $player,
    ]);
  }

  public static function playerGuessedIncorrectly($player)
  {
    $msg = clienttranslate('${player_name} guessed a card color incorrectly thus ending Peyote\'s effect');
    $msgYou = clienttranslate('${You} guessed a card color incorrectly thus ending Peyote\'s effect');
    self::notifyAll('message', $msg, [
      'msgYou' => $msgYou,
      'player' => $player,
    ]);
  }

  /** The line goes inside a longer one with its wording and its translations untouched, and with what the client formats it by */
  private static function nameAbility(string &$msg, array &$data): void
  {
    if ($msg === '' || !isset($data['ability_name'])) {
      return;
    }
    preg_match_all('/\$\{(\w+)}/', $msg . ($data['msgYou'] ?? ''), $named);
    $lineArgs = array_intersect_key($data, array_flip([...$named[1], 'msgYou', 'player_id', 'card', 'preserve']));
    $lineArgs['i18n'] = array_values(array_intersect($data['i18n'] ?? [], $named[1]));

    $data['log_line'] = ['log' => $msg, 'args' => $lineArgs];
    $data['i18n'] = ['ability_name'];
    unset($data['msgYou'], $data['preserve'][4]);
    $msg = clienttranslate('${log_line} (${ability_name} ability)');
  }

  public static function updateArgs(&$data)
  {
    if ($data['byAbility'] ?? false) {
      $data['ability_name'] = $data['player']->getAbilityName();
    }
    unset($data['byAbility']);

    if (isset($data['player'])) {
      $data['player_id'] = $data['player']->getId();
      $data['player_name'] = $data['player']->getName();
      unset($data['player']);
    }

    if (isset($data['player2'])) {
      $data['player_id2'] = $data['player2']->getId();
      $data['player_name2'] = $data['player2']->getName();
      unset($data['player2']);
    }

    if (isset($data['card'])) {
      $data['card_name'] = $data['card']->getName();
      $data['i18n'][] = 'card_name';
      $data['preserve'][2] = $data['card'];
    }

    if (isset($data['ignore'])) {
      $data['preserve'][3] = 'ignore';
      $data['ignore'] = array_map(function ($player) {
        return $player->getId();
      }, $data['ignore']);
    }

    // The plain flip messages still carry it, and have their translations with it
    $data['flipEventMsg'] = '';
    if (isset($data['eventChangedResult']) && $data['eventChangedResult']) {
      $data['event_name'] = $data['eventChangedResult']['eventName'];
      $data['i18n'][] = 'event_name';
      $data['eventColorOverride'] = $data['eventChangedResult']['eventSuitOverride'];
      $data['preserve'][] = 'eventColorOverride';
    }

    if (isset($data['msgYou'])) {
      $data['preserve'][4] = 'msgYou';
    }
  }
}
