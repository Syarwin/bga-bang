<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Models;

use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;

/**
 * What a card does when it goes to the discard pile for its effect
 *
 * @mixin AbstractCard
 */
trait CardEffectTrait
{
  /**
   * getTargetablePlayers: return the player's id that can be targeted by this card, depending on effect and range
   * @param Player $player
   */
  public function getTargetablePlayers($player)
  {
    $player_ids = [];
    switch ($this->effect['impacts']) {
      case ALL_OTHER:
        $player_ids = Players::getLivingPlayerIdsStartingWith($player, false, $player->getId());
        break;
      case INRANGE:
        $player_ids = $player->getPlayersInRange();
        break;
      case SPECIFIC_RANGE:
        $player_ids = $player->getPlayersInRange($this->effect['range']);
        break;
      case ANY:
        $player_ids = Players::getLivingPlayers()->getIds();
        break;
      case NONE:
        $player_ids = [];
        break;
    }

    // Cannot bang myself
    if ($this->effect['type'] == BASIC_ATTACK) {
      $player_ids = array_values(array_diff($player_ids, [$player->getId()]));
    }

    return $player_ids;
  }

  /**
   * getEffectOptions: what the player can choose for the effect
   * @param Player $player
   * @return array|null
   */
  protected function getEffectOptions($player)
  {
    $playOptions = [];
    switch ($this->effect['type']) {
      case BASIC_ATTACK:
      case LIFE_POINT_MODIFIER:
        if (in_array($this->effect['impacts'], [NONE, ALL, ALL_OTHER])) {
          return ['target_types' => [TARGET_NONE]];
        }
        $targets = $this->getTargetablePlayers($player);
        return $targets === [] ? null : ['target_types' => [TARGET_PLAYER], 'targets' => $targets];

      case DRAW:
      case DISCARD:
        $playOptions['targets'] = $this->getTargetablePlayers($player);
        if ($this->effect['impacts'] === NONE) {
          $playOptions['target_types'] = [TARGET_NONE];
        } else {
          $playOptions['target_types'] = [TARGET_CARD];
          $playOptions['status_bar_message'] = clienttranslate('You must choose a card in play or a player\'s hand');
        }
        break;

      case DEFENSIVE:
        return null;
      default:
        return ['target_types' => [TARGET_NONE]];
    }

    return $playOptions;
  }

  /**
   * Without the targets who have nothing to take a card from, null if nobody is left
   * @param int $spentCards how many of their own cards the player spends to choose a target
   */
  protected function withCardsToTake(Player $player, array $options, int $spentCards): ?array
  {
    if (!in_array(TARGET_CARD, $options['target_types'], true)) {
      return $options;
    }
    $options['targets'] = array_values(array_filter($options['targets'], function ($pId) use ($player, $spentCards) {
      $target = Players::get($pId);
      $spent = $target->getId() === $player->getId() ? $spentCards : 0;
      return $target->countHand() + $target->getCardsInPlay()->count() > $spent;
    }));
    return $options['targets'] === [] ? null : $options;
  }

  /**
   * @param Player $player
   * @param array $args
   * @return void
   */
  protected function playEffect($player, $args)
  {
    // Played card always go to the discard
    $this->discard();
    if (isset($args['additionalCardId'])) {
      $additionalCard = Cards::get($args['additionalCardId']);
      $additionalCard->discard();
      Notifications::discardedCard($player, $additionalCard);
    }

    switch ($this->effect['type']) {
      case BASIC_ATTACK:
        $ids = $this->effect['impacts'] == ALL_OTHER ? $player->getOrderedOtherPlayers() : [$args['player']];
        $targetCardId = $args['type'] === LOCATION_INPLAY ? (int) $args['arg'] : null;
        $player->attack($this, $ids, $targetCardId, !!$args['secondCardId']);
        if ($args['secondCardId']) {
          $card = Cards::get($args['secondCardId']);
          if (!in_array($card->getType(), $player->getBangCardTypes())) {
            throw new \Bga\GameFramework\VisibleSystemException('You cannot play this card with BANG!');
          }
          $card->discard();
          Notifications::discardedCard($player, $card);
        }
        break;

      case DRAW:
      case DISCARD:
        // Drawing from deck
        if (!isset($args['type'])) {
          $player->drawCards($this->effect['amount']);
          return;
        }

        // Drawing/discarding from someone's hand/inplay
        $victim = Players::get($args['player']);
        if ($args['type'] == 'player' && $victim->countHand() == 0) {
          throw new \Bga\GameFramework\UserException(clienttranslate('This player has no cards in hand, please choose another target'));
        }
        $card = $args['type'] == 'player' ? $victim->getRandomCardInHand() : Cards::get($args['arg']);
        // TODO: Support Panic yourself more elegantly
        if ($this->effect['type'] == DRAW) {
          Cards::stole($card, $player);
          Notifications::stoleCard($player, $victim, $card, $args['type'] == LOCATION_INPLAY);
        } else {
          $victim->discardCard($card);
        }
        $victim->onChangeHand();
        break;

      case LIFE_POINT_MODIFIER:
        $targets = [];
        if ($this->effect['impacts'] == ALL) {
          $targets = Players::getLivingPlayers();
        } else {
          $targets[] = isset($args['player']) ? Players::get($args['player']) : $player;
        }

        foreach ($targets as $target) {
          $target->gainLife($this->effect['amount']);
        }
        break;
    }
  }
}
