<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\MustPlayCard;
use Bga\Games\Bang\Rules\Zombie;
use Bga\Games\Bang\StateTraits\UsesAbilityTrait;

class PlayCard extends GameState
{
  use UsesAbilityTrait;

  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_PLAY_CARD,
      type: StateType::ACTIVE_PLAYER,
      name: 'playCard',
      description: clienttranslate('${actplayer} can play a card'),
      descriptionMyTurn: clienttranslate('${you} can play a card'),
    );
  }

  public function getArgs(): array
  {
    return [
      '_private' => [
        'active' => Players::getActive()->getHandOptions(),
      ],
    ];
  }

  public function onEnteringState(): void
  {
    $player = Players::getActive();
    $options = $player->getHandOptions();
    if ($player->countHand() === 0 && $options['cards'] === [] && is_null($options['character'])) {
      Notifications::tell(clienttranslate('${player_name} does not have any cards in hand and thus ends their turn'), [
        'player_name' => $player->getName(),
      ]);
      Stack::unsuspendNext(ST_PLAY_CARD);
      Stack::finishState();
    }
  }

  #[PossibleAction]
  public function actPlayCard(
    int $id,
    ?int $player = null,
    ?string $optionType = null,
    ?int $optionArg = null,
    ?int $secondCardId = null,
    ?int $additionalCardId = null,
    int $clientVersion = 0
  ): void {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->playCardAction($id, [
      'type' => $optionType,
      'player' => $player,
      'arg' => $optionArg,
      'secondCardId' => $secondCardId,
      'additionalCardId' => $additionalCardId,
    ]);
  }

  #[PossibleAction]
  public function actEndTurn(int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $player->forgetLostMustPlayCard();
    if (Globals::getIsMustPlayCard()) {
      if ($player->isCardPlayable(Cards::get(Globals::getMustPlayCardId()))) {
        throw new \Bga\GameFramework\UserException(clienttranslate('You must play the highlighted card before ending your turn'));
      }
      // Sid Ketchum has discarded every card that could go with it
      Globals::setIsMustPlayCard(false);
    }
    Stack::unsuspendNext(ST_PLAY_CARD);
    Stack::finishState();
  }

  private function playCardAction(int $cardId, array $args): void
  {
    $options = array_column($this->getArgs()['_private']['active']['cards'], 'options', 'id');
    if (!isset($options[$cardId])) {
      throw new \Bga\GameFramework\VisibleSystemException('You cannot play this card!');
    }

    $player = Players::getActive();
    $args = $this->checkPlayArgs($cardId, $args, $options[$cardId], $player);
    $card = Cards::get($cardId);
    MustPlayCard::check($card, $player);
    $player->playCard($card, $args);
    $this->game->giveExtraTime($player->getId());

    Stack::finishState();
  }

  /** $options is what the player was offered for this card. Returns the args the card needs */
  private function checkPlayArgs(int $cardId, array $args, array $options, Player $player): array
  {
    if (isset($options['additional_cards'])) {
      $this->game->checkOffered(array_filter([$args['additionalCardId']]), $options['additional_cards']);
    } else {
      $args['additionalCardId'] = null;
    }

    $targetTypes = $options['target_types'];
    if (in_array(TARGET_NONE, $targetTypes)) {
      // The client may still send the target of a choice the player has given up
      return ['additionalCardId' => $args['additionalCardId']] + array_fill_keys(array_keys($args), null);
    }

    $isCardInPlay = $args['type'] === LOCATION_INPLAY;
    $possibleTypes = $isCardInPlay ? [TARGET_CARD, TARGET_ALL_CARDS] : [TARGET_CARD, TARGET_PLAYER];
    $secondCard = $options['with_another_card'] ?? null;
    $isSecondCardMissing = is_null($args['secondCardId']) && ($secondCard['strict'] ?? false);
    if (
      !in_array($args['type'], ['player', LOCATION_INPLAY], true) ||
      empty(array_intersect($possibleTypes, $targetTypes)) ||
      $isSecondCardMissing
    ) {
      throw new \Bga\GameFramework\VisibleSystemException('You cannot make this choice!');
    }

    $targets = $options['targets'];
    if (!is_null($args['secondCardId'])) {
      $this->game->checkOffered([$args['secondCardId']], array_diff(array_column($secondCard['cards'] ?? [], 'id'), [$cardId]));
      $targets = array_column($secondCard['cards'], 'options', 'id')[$args['secondCardId']]['targets'];
    }
    if ($isCardInPlay && in_array(TARGET_ALL_CARDS, $targetTypes)) {
      $targets = $options['card_targets'];
    }
    $this->game->checkOffered([$args['player']], $targets);
    if ($isCardInPlay) {
      // A green card being used is on its way to the discard pile
      $this->game->checkOffered([$args['arg']], array_diff(Cards::getInPlay($args['player'])->getIds(), [$cardId]));
    }
    return $args;
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
