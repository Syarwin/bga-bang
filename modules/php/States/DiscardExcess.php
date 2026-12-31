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
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Rules\Zombie;

class DiscardExcess extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_DISCARD_EXCESS,
      type: StateType::ACTIVE_PLAYER,
      name: 'discardExcess',
      description: clienttranslate('${actplayer} must discard ${amount} cards before ending its turn'),
      descriptionMyTurn: clienttranslate('${you} must discard ${amount} cards before ending your turn'),
    );
  }

  public function getArgs(): array
  {
    $player = Players::getActive();
    return [
      'amount' => $player->countHand() - $player->getMaxCards(),
      '_private' => [
        'active' => $player->getHand()->toArray(),
      ],
    ];
  }

  public function onEnteringState(): void
  {
    Stack::unsuspendNext(ST_DISCARD_EXCESS);
    $player = Players::getActive();
    if ($player->countHand() <= $player->getMaxCards()) {
      Stack::finishState();
    }
  }

  #[PossibleAction]
  public function actCancelEndTurn(int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    Stack::suspendCtx();
    Stack::insertOnTop(Stack::newAtom(ST_PLAY_CARD, [
      'pId' => Players::getActiveId(),
      'suspended' => true,
    ]));
    Stack::finishState();
  }

  #[PossibleAction]
  public function actDiscardExcess(string $cards = '', int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $cardIds = $this->game->parseIds($cards);
    $args = $this->getArgs();
    $this->game->checkOffered($cardIds, $this->game->idsOf($args['_private']['active']), $args['amount'], $args['amount']);
    $destination = Rules::getDrawOrDiscardCardsLocation(LOCATION_DISCARD);
    if ($destination === LOCATION_DECK) {
      Cards::putManyOnDeck($cardIds);
    } else {
      Cards::discardMany($cardIds);
    }
    Notifications::discardedCards($player, $cardIds, false, $destination);
    Stack::finishState();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
