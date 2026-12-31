<?php
declare(strict_types=1);

namespace Bga\Games\Bang\States;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\StateType;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Snapshots;
use Bga\Games\Bang\Game;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\Zombie;
use Bga\Games\Bang\StateTraits\ChoosesCardOfVictimTrait;

/** Who played Brawl chooses what one of the others discards: [H9] player by player, in turn order */
class BrawlChoose extends GameState
{
  use ChoosesCardOfVictimTrait;

  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_BRAWL_CHOOSE,
      type: StateType::ACTIVE_PLAYER,
      name: 'brawlChoose',
      description: unreleased('${actplayer} must choose a card for ${player_name} to discard (Brawl effect)'),
      descriptionMyTurn: unreleased('${you} must choose a card for ${player_name} to discard (Brawl effect)'),
    );
  }

  #[PossibleAction]
  public function actBrawl(string $optionType, ?int $optionArg = null, int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->choose($optionType, $optionArg);
  }

  private function resolveCard(Player $victim, AbstractCard $card, bool $isInPlay): void
  {
    $victim->discardCard($card);
    Notifications::updateDistances();
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
