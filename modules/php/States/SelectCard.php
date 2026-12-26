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

class SelectCard extends GameState
{
  public function __construct(protected Game $game)
  {
    parent::__construct(
      $game,
      id: ST_SELECT_CARD,
      type: StateType::ACTIVE_PLAYER,
      name: 'selectCard',
      description: clienttranslate('${actplayer} must select ${amountToPick} cards for the effect of ${src}'),
      descriptionMyTurn: clienttranslate('${you} must select ${amountToPick} cards for the effect of ${src}'),
    );
  }

  // Happens when playing a General Store
  public function getArgs(): array
  {
    $args = Stack::getCtx();

    // It can be empty after Kit Carlson's pick: onEnteringState() then ends the state, the client still reads the args
    $selection = Cards::getSelection()->toArray();

    $data = [
      'i18n' => ['src'],
      'cards' => [],
      'amount' => count($selection),
      'amountToPick' => $args['amountToPick'] ?? 0,
      'src' => $args['src_name'] ?? '',
    ];

    if (empty($selection)) {
      return $data;
    }

    if ($args['isPrivate'] ?? false) {
      $data['_private'] = [$args['pId'] => ['cards' => $selection]];
    } else {
      $data['cards'] = $selection;
    }

    return $data;
  }

  public function onEnteringState(): void
  {
    if (Cards::getSelection()->empty()) {
      Stack::finishState();
      return;
    }

    $atom = Stack::top();
    $player = Players::get($atom['pId']);

    if (isset($atom['src']['type']) && $atom['src']['type'] == CARD_GENERAL_STORE && $player->isAutoPickGeneralStore()) {
      $cards = Cards::getSelection();
      $cardTypes = array_map(function ($card) {
        return $card->getType();
      }, Cards::getSelection()->toArray());
      $typesAmount = count(array_unique($cardTypes));
      if ($typesAmount == 1) {
        $player->react($cards->first()->getId());
        Stack::finishState();
      }
    }
  }

  #[PossibleAction]
  public function actSelect(string $cards = '', int $clientVersion = 0): void
  {
    $this->game->checkClientVersion($clientVersion);
    Snapshots::take();
    $ids = $this->game->parseIds($cards);
    $stackCtx = Stack::getCtx();
    $playerId = $stackCtx['pId'];
    $args = $this->getArgs();
    $offered = $args['_private'][$playerId]['cards'] ?? $args['cards'] ?? [];
    $amount = $args['amountToPick'] ?? 1;
    $this->game->checkOffered($ids, $this->game->idsOf($offered), $amount, $amount);
    if ($stackCtx['toResolveFlipped'] ?? false) {
      Cards::move($ids, LOCATION_FLIPPED);
      $unselectedCards = Cards::getInLocation(LOCATION_SELECTION);
      foreach ($unselectedCards as $card) {
        Cards::discard($card);
      }
    }
    $isEvent = isset($stackCtx['src']['type']) && $stackCtx['src']['type'] >= CARD_BLESSING;
    if (!$isEvent) {
      Players::get($playerId)->react($ids);
    }
    Stack::finishState();
  }

  public function zombie(int $playerId): void
  {
    $player = Players::get($playerId);
    if (!$player->isEliminated()) {
      $player->abandonSelection(Stack::getCtx());
    }
    Zombie::eliminate($playerId);
  }
}
