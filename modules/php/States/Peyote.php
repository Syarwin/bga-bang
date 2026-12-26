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
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\Zombie;

class Peyote extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_PEYOTE,
      type: StateType::ACTIVE_PLAYER,
      name: 'peyote',
      description: clienttranslate('${actplayer} must guess the suit of the card they draw'),
      descriptionMyTurn: clienttranslate('${you} try to guess the suit of the card you draw'),
    );
  }

  public function getArgs(): array
  {
    return [
      'options' => [
        clienttranslate('Red {H}/{D}'), clienttranslate('Black {S}/{C}')
      ],
    ];
  }

  #[PossibleAction]
  public function actPeyoteGuess(bool $isRed, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $flipped = Cards::drawForLocation(LOCATION_FLIPPED, 1)->first();
    $src = EventCards::getActive();
    $player = Players::getCurrent();
    Notifications::flipCard($player, $flipped, $src);
    Cards::discard($flipped);
    $actualRed = in_array($flipped->getSuit(), ['H', 'D']);
    if ($actualRed === $isRed) {
      $cards = Cards::dealFromDiscard($player->getId(), 1);
      Notifications::drawCardFromDiscard($player, $cards, true);
    } else {
      Notifications::playerGuessedIncorrectly($player);
      Notifications::discardedCard($player, $flipped);
      Stack::unsuspendNext(ST_PEYOTE);
    }
    Stack::finishState();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
