<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\Zombie;

/** Who played Brawl chooses what one of the others discards: [H9] player by player, in turn order */
class BrawlChoose extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_BRAWL_CHOOSE,
      type: StateType::ACTIVE_PLAYER,
      name: 'brawlChoose',
      description: unreleased('${actplayer} must choose a card for ${player_name} to discard (Brawl effect)'),
      descriptionMyTurn: unreleased('${you} must choose a card for ${player_name} to discard (Brawl effect)'),
    );
  }

  public function getArgs(): array
  {
    $victim = $this->getVictim();
    return [
      'player_id' => $victim->getId(),
      'player_name' => $victim->getName(),
      'cards' => $victim->getCardsInPlay()->toArray(),
      'handCount' => $victim->countHand(),
    ];
  }

  public function onEnteringState(): void
  {
    $victim = $this->getVictim();
    $inPlay = $victim->getCardsInPlay();
    $hasHand = $victim->countHand() > 0;
    if ($inPlay->count() + ($hasHand ? 1 : 0) > 1) {
      return;
    }
    // Nothing to choose between
    if ($hasHand) {
      $this->discard($victim, null);
    } elseif ($inPlay->count() === 1) {
      $this->discard($victim, $inPlay->first()->getId());
    }
    Stack::finishState();
  }

  /** The parameters mean what they do in actPlayCard: the hand of the player, or a card in play by its id */
  #[PossibleAction]
  public function actBrawl(string $optionType, ?int $optionArg = null, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $victim = $this->getVictim();
    $this->game->checkOffered([$optionType], $victim->countHand() > 0 ? ['player', LOCATION_INPLAY] : [LOCATION_INPLAY]);
    if ($optionType === LOCATION_INPLAY) {
      $this->game->checkOffered(array_filter([$optionArg]), $victim->getCardsInPlay()->getIds());
    }

    $this->discard($victim, $optionType === LOCATION_INPLAY ? $optionArg : null);
    $this->game->giveExtraTime(Players::getActive()->getId());
    Stack::finishState();
  }

  private function getVictim(): Player
  {
    return Players::get(Stack::getCtx()['victimId']);
  }

  /** Without a card in play: a random one from the hand */
  private function discard(Player $victim, ?int $cardId): void
  {
    $victim->discardCard($cardId === null ? $victim->getRandomCardInHand() : Cards::get($cardId));
    Notifications::updateDistances();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
