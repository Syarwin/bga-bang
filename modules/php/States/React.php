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
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Rules\Zombie;
use Bga\Games\Bang\StateTraits\ReactsTrait;
use Bga\Games\Bang\StateTraits\UsesAbilityTrait;

class React extends GameState
{
  use ReactsTrait;
  use UsesAbilityTrait;

  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_REACT,
      type: StateType::ACTIVE_PLAYER,
      name: 'react',
      description: clienttranslate('${actplayer} must react'),
      descriptionMyTurn: clienttranslate('${you} must react'),
    );
  }

  /** The atom's own keys a client may see: the rest of it is the Stack's business */
  private const PUBLIC_KEYS = ['type', 'msgActive', 'msgInactive', 'src_name', 'target_card_name', 'missedNeeded', 'bangsLeft', 'src', 'attacker'];

  public function getArgs(): array
  {
    $ctx = Stack::getCtx();
    if ($ctx['state'] !== ST_REACT) {
      return []; // This might happen when we shifted ST_REACT out of Stack but BGA for some reasons still wants args for it
    }

    /** @var AbstractCard $card */
    $card = Cards::getCardByType($ctx['src']['type']);
    $args = array_intersect_key($ctx, array_flip(self::PUBLIC_KEYS));
    $args['_private']['active'] = $card->getReactionOptions(Players::getActive());
    return $args;
  }

  #[PossibleAction]
  public function actPassEndRussianRoulette(int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $this->game->checkOffered([REACT_TYPE_RUSSIAN_ROULETTE], [$this->getArgs()['type'] ?? '']);
    $this->doEndRussianRoulette();
  }

  private function checkReaction(array $ids): void
  {
    $amounts = array_column($this->getArgs()['_private']['active']['cards'] ?? [], 'amount', 'id');
    $chosenAmounts = array_values(array_intersect_key($amounts, array_flip($ids)));
    $targetCardId = Stack::getCtx()['targetCardId'] ?? null;
    $isTargetCardUsedUp = in_array($targetCardId, $ids, true) && Cards::get($targetCardId)->getType() !== CARD_BARREL;
    // The client lets a Barrel (amount 1) go along with a Missed! when two are needed
    $this->game->checkOffered($ids, array_keys($amounts), 1, $isTargetCardUsedUp ? 1 : max([1, ...$chosenAmounts]));
  }

  private function resolveReaction(Player $player, ?array $ids): void
  {
    $player->react($ids);
  }

  public function zombie(int $playerId): void
  {
    Zombie::eliminate($playerId);
  }
}
