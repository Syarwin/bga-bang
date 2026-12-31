<?php
declare(strict_types=1);

namespace Bga\Games\Bang\StateTraits;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;

/** The active player chooses one card of another: one in play, or a random one from the hand */
trait ChoosesCardOfVictimTrait
{
  abstract private function resolveCard(Player $victim, AbstractCard $card, bool $isInPlay): void;

  public function getArgs(): array
  {
    $victim = $this->getVictim();
    return [
      'player_id' => $victim->getId(),
      'player_name' => $victim->getName(),
      'cards' => $victim->getCardsInPlay()->toArray(),
      'handCount' => $victim->countHand(),
    ];
  }

  public function onEnteringState(): void
  {
    $victim = $this->getVictim();
    $inPlay = $victim->getCardsInPlay();
    $hasHand = $victim->countHand() > 0;
    if ($inPlay->count() + ($hasHand ? 1 : 0) > 1) {
      return;
    }
    // Nothing to choose between
    if ($hasHand) {
      $this->resolveCard($victim, $victim->getRandomCardInHand(), false);
    } elseif ($inPlay->count() === 1) {
      $this->resolveCard($victim, $inPlay->first(), true);
    }
    Stack::finishState();
  }

  /** The parameters mean what they do in actPlayCard: the hand of the player, or a card in play by its id */
  private function choose(string $optionType, ?int $optionArg): void
  {
    $victim = $this->getVictim();
    $this->game->checkOffered([$optionType], $victim->countHand() > 0 ? ['player', LOCATION_INPLAY] : [LOCATION_INPLAY]);
    $isInPlay = $optionType === LOCATION_INPLAY;
    if ($isInPlay) {
      $this->game->checkOffered(array_filter([$optionArg]), $victim->getCardsInPlay()->getIds());
    }

    $this->resolveCard($victim, $isInPlay ? Cards::get($optionArg) : $victim->getRandomCardInHand(), $isInPlay);
    $this->game->giveExtraTime(Players::getActive()->getId());
    Stack::finishState();
  }

  private function getVictim(): Player
  {
    return Players::get(Stack::getCtx()['victimId']);
  }
}
