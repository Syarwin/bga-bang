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
  /** getTargetablePlayers: return the player's id that can be targeted by this card, depending on effect and range */
  public function getTargetablePlayers(Player $player): array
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

    return $player->keepAffected($this, $player_ids);
  }

  /** getEffectOptions: what the player can choose for the effect */
  protected function getEffectOptions(Player $player): ?array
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

  /** Without the targets who have nothing left to take once the player has spent their own cards, null if nobody is left */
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

  /** Played cards always go to the discard pile, with the other card they need */
  protected function discardPlayed(Player $player, array $args): void
  {
    $this->discard();
    if (isset($args['additionalCardId'])) {
      $additionalCard = Cards::get($args['additionalCardId']);
      $additionalCard->discard();
      Notifications::discardedCard($player, $additionalCard);
    }
  }

  protected function getLifePoints(Player $player): int
  {
    return $this->effect['amount'];
  }

  protected function playEffect(Player $player, array $args): void
  {
    $this->discardPlayed($player, $args);

    switch ($this->effect['type']) {
      case BASIC_ATTACK:
        if ($this->effect['impacts'] === ALL_OTHER) {
          $player->attackAllOthers($this);
          break;
        }
        $targetCardId = $args['type'] === LOCATION_INPLAY ? (int) $args['arg'] : null;
        $player->attack($this, [$args['player']], $targetCardId, !!$args['secondCardId']);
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

        $lifePoints = $this->getLifePoints($player);
        foreach ($targets as $target) {
          $regained = min($lifePoints, $target->getBullets() - $target->getHp());
          $target->gainLife($lifePoints, byAbility: $regained > $this->effect['amount']);
        }
        break;
    }
  }
}
