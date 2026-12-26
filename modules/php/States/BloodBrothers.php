<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\Zombie;

class BloodBrothers extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_BLOOD_BROTHERS,
      type: StateType::ACTIVE_PLAYER,
      name: 'bloodBrothers',
      description: clienttranslate('${actplayer} may lose one life point to give to another player'),
      descriptionMyTurn: clienttranslate('${you} may lose one life point to give to another player'),
    );
  }

  public function getArgs(): array
  {
    $activePlayer = Players::getActive();
    $otherPlayers = Players::getLivingPlayersStartingWith($activePlayer, false, $activePlayer->getId());
    $otherPlayersNotOnFullHP = $otherPlayers->filter(function ($player) {
      return $player->getBullets() !== $player->getHp();
    });
    $otherPlayersNotOnFullHPIds = array_keys($otherPlayersNotOnFullHP->toAssoc());
    return [
      '_private' => [
        'active' => [
          'players' => $otherPlayersNotOnFullHPIds,
        ],
      ],
    ];
  }

  public function onEnteringState(): void
  {
    $activePlayer = Players::getActive();
    if ($activePlayer->getHp() === 1) {
      $msg = clienttranslate('${player_name} cannot use the effect of Blood Brothers event because of having 1 life point');
      Notifications::showMessageToAll($msg, [
        'player' => $activePlayer,
      ]);
      Stack::finishState();
    } else if (count($this->getArgs()['_private']['active']['players']) === 0) {
      $msg = clienttranslate('${player_name} cannot use the effect of Blood Brothers event because everyone else is at full life points');
      Notifications::showMessageToAll($msg, [
        'player' => $activePlayer,
      ]);
      Stack::finishState();
    }
  }

  #[PossibleAction]
  public function actReactBloodBrothers(?int $playerId = null, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $chosen = $playerId === null ? [] : [$playerId];
    $this->game->checkOffered($chosen, $this->getArgs()['_private']['active']['players'], 0);
    if ($playerId !== null) {
      Players::getActive()->loseLife();
      Players::get($playerId)->gainLife();
    }
    Stack::finishState();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
