<?php
namespace Bga\Games\Bang\Cards\Events;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractEventCard;
use Bga\Games\Bang\Models\Player;

class LawOfTheWest extends AbstractEventCard
{
  public function __construct($id = null)
  {
    parent::__construct($id);
    $this->type = CARD_LAW_OF_THE_WEST;
    $this->name = clienttranslate('Law Of The West');
    $this->text = clienttranslate('During his phase 1, each player shows the second card he draws: if he can, he must play it during his phase 2.');
    $this->effect = EFFECT_BEFORE_EACH_PLAY_CARD;
    $this->expansion = FISTFUL_OF_CARDS;
  }

  public function getRules(): array
  {
    return parent::getRules() + [
      RULE_PHASE_ONE_CARDS_DRAW_BEGINNING => 1,
    ];
  }

  public function isPhaseOneSpecialDraw(): bool
  {
    return true;
  }

  public function drawCardsPhaseOne(Player $player): void
  {
    // What the character has drawn already; the others have drawn one card in the beginning
    $drawnIds = Stack::getCtx()['cardsDrawnIds'] ?? [0];
    if (count($drawnIds) > 2) {
      throw new \Bga\GameFramework\VisibleSystemException('Incorrect amount of cards drawn before Law Of The West: ' . count($drawnIds));
    }
    if (count($drawnIds) === 2) {
      Globals::setMustPlayCardId($drawnIds[1]);
      return;
    }

    if ($drawnIds === []) {
      $player->drawCards(1, byAbility: $player->isPhaseOneDrawByAbility());
    }
    $amount = $player->defaultCardsToDraw();
    // Bill Noface may draw a single card: there is no second one to show [H11]
    Globals::setMustPlayCardId($amount > 1 ? $this->drawACardPublicly($player) : 0);
    Rules::amendRules([RULE_PHASE_ONE_CARDS_DRAW_END => max(0, $amount - 2)]);
  }

  private function drawACardPublicly(Player $player): int
  {
    $cards = $player->drawCards(1, true, $player->isPhaseOneDrawByAbility());
    return $cards->first()->getId();
  }

  public function resolveEffect(?Player $player = null): void
  {
    if (Globals::getMustPlayCardId() !== 0) {
      $card = Cards::get(Globals::getMustPlayCardId());
      Globals::setIsMustPlayCard($player->isCardPlayable($card));
    }
  }
}
