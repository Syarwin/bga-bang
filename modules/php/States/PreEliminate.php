<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\Zombie;
use Bga\Games\Bang\StateTraits\DiscardsEverythingTrait;

class PreEliminate extends GameState
{
  use DiscardsEverythingTrait;

  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_PRE_ELIMINATE,
      type: StateType::ACTIVE_PLAYER,
      name: 'preEliminate',
      description: clienttranslate('${actplayer} must discard all their cards'),
      descriptionMyTurn: clienttranslate('${you} must select the order in which you want to discard your cards'),
    );
  }

  #[PossibleAction]
  public function actDiscardEliminate(string $cards = '', int $clientVersion = 0): int
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $cardIds = $this->game->parseIds($cards);
    $this->checkDiscardsEverything($cardIds);
    Cards::discardMany($cardIds);
    Notifications::discardedCards($player, $cardIds);
    return ST_ELIMINATE;
  }

  #[PossibleAction]
  public function actDefautDiscardExcess(int $clientVersion = 0): int
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    return ST_ELIMINATE;
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
