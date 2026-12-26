<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Rules;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Managers\Players;

final class EndOfGame
{
  /*
   * setWinners : attribute score to players according to end of game trigger
   */
  public static function setWinners(bool $hasSheriffQuit = false)
  {
    $living = Players::getLivingPlayers();
    $endState = Game::getBgaEnvironment() === 'studio' && count($living) > 0 ? ST_STUDIO_GAME_OVER : ST_GAME_END;
    if ($hasSheriffQuit) {
      // A Sheriff who quits counts as one who was killed
      $living = $living->filter(fn($player) => $player->getRole() != SHERIFF);
    }
    if ($hasSheriffQuit || Players::countRoles([SHERIFF]) == 0) {

      // That not's really possible, is it ?
      if (count($living) == 0) {
        Players::setWinners([SHERIFF, DEPUTY, OUTLAW, RENEGADE]);
      } elseif (count($living) == 1 && $living->first()->getRole() == RENEGADE) {
        Players::setWinners([RENEGADE]); // TODO : if two renegades (with expansion), only the one left win
        Notifications::tell(clienttranslate('The renegade is the only one left and thus wins this game.'));
      } else {
        Players::setWinners([OUTLAW]);
        Notifications::tell(clienttranslate('The sheriff has been killed and thus the outlaws win this game.'));
      }
    } elseif (Players::countRoles([OUTLAW, RENEGADE]) == 0) {
      Players::setWinners([SHERIFF, DEPUTY]);
      Notifications::tell(
        clienttranslate('All the renegades and outlaws have been killed and thus Sheriff and Deputies win this game.')
      );
    }

    if(count($living) == 1){
      // THAT'S NO LONGER TRUE IF A ZOMBIE PLAYER IS HERE
      // Framework will auto transition to GAME_END, put this flag to ensure we do not transition (error otherwise)
      Globals::setGameIsOver(true);
      Stack::setup([$endState]);
    } else {
      // Clear stack and insert the end state only
      Stack::setup([$endState]);
    }
    Notifications::revealPlayersRolesEndOfGame();
  }
}
