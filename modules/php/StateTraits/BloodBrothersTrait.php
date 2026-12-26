<?php
namespace Bga\Games\Bang\StateTraits;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Core\Snapshots;

trait BloodBrothersTrait
{
  public function argBloodBrothers()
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
          ]
      ],
    ];
  }

  /**
   * @param int|null $playerId
   * @return void
   */
  public function stBloodBrothers()
  {
    $activePlayer = Players::getActive();
    if ($activePlayer->getHp() === 1) {
      $msg = clienttranslate('${player_name} cannot use the effect of Blood Brothers event because of having 1 life point');
      Notifications::showMessageToAll($msg, [
        'player' => $activePlayer,
      ]);
      Stack::finishState();
    } else if (count($this->argBloodBrothers()['_private']['active']['players']) === 0) {
      $msg = clienttranslate('${player_name} cannot use the effect of Blood Brothers event because everyone else is at full life points');
      Notifications::showMessageToAll($msg, [
        'player' => $activePlayer,
      ]);
      Stack::finishState();
    }
  }

  public function actReactBloodBrothers(?int $playerId = null, int $clientVersion = 0): void
  {
    $this->checkClientVersion($clientVersion);
    Snapshots::take();
    $chosen = $playerId === null ? [] : [$playerId];
    $this->checkOffered($chosen, $this->argBloodBrothers()['_private']['active']['players'], 0);
    if ($playerId !== null) {
      Players::getActive()->loseLife();
      Players::get($playerId)->gainLife();
    }
    Stack::finishState();
  }
}
