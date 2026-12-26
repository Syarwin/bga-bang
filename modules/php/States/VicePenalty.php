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
use Bga\Games\Bang\Rules\EndOfGame;
use Bga\Games\Bang\Rules\Zombie;
use Bga\Games\Bang\StateTraits\DiscardsEverythingTrait;

class VicePenalty extends GameState
{
  use DiscardsEverythingTrait;

  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_VICE_PENALTY,
      type: StateType::ACTIVE_PLAYER,
      name: 'vicePenalty',
      description: clienttranslate('${actplayer} must discard all their cards (killing Vice penalty)'),
      descriptionMyTurn: clienttranslate(
        '${you} must select the order in which you want to discard your cards (killing Vice penalty)'
      ),
    );
  }

  #[PossibleAction]
  public function actDiscardVicePenalty(string $cards = '', int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $cardIds = $this->game->parseIds($cards);
    $this->checkDiscardsEverything($cardIds);
    Cards::discardMany($cardIds);
    Notifications::discardedCards($player, $cardIds);
    $player->onChangeHand();
    Stack::finishState();
  }

  #[PossibleAction]
  public function actDefautDiscardVicePenalty(int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $player = Players::getActive();
    $player->discardAllCards();
    Stack::finishState();
  }

  /**
   * The Sheriff killed a Deputy: eliminating them right here breaks the framework ("Can't manage zombie player in this
   * game state"). Discard as on timeout, the game is over without them
   */
  public function zombie(int $playerId): void
  {
    $player = Players::get($playerId);
    if ($player->getRole() != SHERIFF) {
      Zombie::eliminate($playerId);
      return;
    }
    $player->discardAllCards();
    EndOfGame::setWinners(true);
    Stack::finishState();
  }
}
