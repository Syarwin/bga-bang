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
use Bga\Games\Bang\Rules\Zombie;

class Ranch extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_RANCH,
      type: StateType::ACTIVE_PLAYER,
      name: 'ranch',
      description: clienttranslate('${actplayer} may discard any number of cards from his hand to draw the same number of cards from the deck'),
      descriptionMyTurn: clienttranslate('${you} may discard any number of cards from his hand to draw the same number of cards from the deck'),
    );
  }

  public function getArgs(): array
  {
    $player = Players::getActive();
    return [
      '_private' => [
        'active' => [ 'cards' => $player->getHand()->toArray() ],
      ],
    ];
  }

  #[PossibleAction]
  public function actDiscardCardsRanch(string $cardIds = '', int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $currentPlayer = Players::getCurrent();
    $ids = $this->game->parseIds($cardIds);
    $handIds = $this->game->idsOf($this->getArgs()['_private']['active']['cards']);
    $this->game->checkOffered($ids, $handIds, 0, count($handIds));
    Cards::discardMany($ids);
    Notifications::discardedCards($currentPlayer, $ids);
    $currentPlayer->drawCards(count($ids));
    Stack::finishState();
  }

  #[PossibleAction]
  public function actIgnoreRanch(int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    Stack::finishState();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
