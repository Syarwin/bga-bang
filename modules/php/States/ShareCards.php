<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\Zombie;
use Bga\Games\Bang\StateTraits\ChoosesCardOfVictimTrait;

/** Vulture Sam and Vera Custer with his ability take the cards of an eliminated player in turns, one by one (DC FAQ Q03) */
class ShareCards extends GameState
{
  use ChoosesCardOfVictimTrait;

  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_SHARE_CARDS,
      type: StateType::ACTIVE_PLAYER,
      name: 'shareCards',
      description: unreleased('${actplayer} must take a card of ${player_name} (Vulture Sam ability)'),
      descriptionMyTurn: unreleased('${you} must take a card of ${player_name} (Vulture Sam ability)'),
    );
  }

  /** $takerIds: who takes first, then the other one */
  public static function start(Player $victim, array $takerIds): void
  {
    Stack::insertOnTop(self::newAtom($victim->getId(), $takerIds));
    Stack::resolve();
  }

  private static function newAtom(int $victimId, array $takerIds): array
  {
    return Stack::newAtom(ST_SHARE_CARDS, ['pId' => $takerIds[0], 'victimId' => $victimId, 'takerIds' => $takerIds]);
  }

  #[PossibleAction]
  public function actShareCards(string $optionType, ?int $optionArg = null, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->choose($optionType, $optionArg);
  }

  private function resolveCard(Player $victim, AbstractCard $card, bool $isInPlay): void
  {
    ['pId' => $takerId, 'takerIds' => $takerIds] = Stack::getCtx();
    Players::get($takerId)->takeByAbility($victim, $card, $isInPlay);
    if ($victim->countHand() + $victim->getCardsInPlay()->count() > 0) {
      Stack::insertAfter(self::newAtom($victim->getId(), array_reverse($takerIds)));
    }
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
