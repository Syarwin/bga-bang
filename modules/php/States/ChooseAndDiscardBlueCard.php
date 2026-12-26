<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\Zombie;

class ChooseAndDiscardBlueCard extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_CHOOSE_AND_DISCARD_BLUE_CARD,
      type: StateType::ACTIVE_PLAYER,
      name: 'chooseAndDiscardBlueCard',
      description: clienttranslate('${actplayer} must discard one blue card in front of them'),
      descriptionMyTurn: clienttranslate('${you} must discard one blue card in front of you'),
    );
  }

  public function getArgs(): array
  {
    return [
      'amount' => 1,
      '_private' => [
        'active' => [
          'cards' => Players::getActive()->getBlueCardsInPlay()->toArray(),
          ]
      ],
    ];
  }

  #[PossibleAction]
  public function actDiscardBlue(int $card, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $cardIds = array_map(function ($blueCard) {
      return $blueCard->getId();
    }, $this->getArgs()['_private']['active']['cards']);
    if (!in_array($card, $cardIds)) {
      throw new \Bga\GameFramework\VisibleSystemException('You cannot discard this card!');
    }

    Players::getActive()->discardCard(Cards::get($card));

    Stack::finishState();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
