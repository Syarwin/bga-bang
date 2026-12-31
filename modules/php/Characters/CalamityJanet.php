<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Core\Log;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Cards\Bang;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;

class CalamityJanet extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = CALAMITY_JANET;
    $this->character_name = clienttranslate('Calamity Janet');
    $this->text = [clienttranslate('She can play BANG! cards as Missed! cards and vice versa.')];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function getReactAtomForAttack(AbstractCard $card, ?int $targetCardId, bool $secondMissedNeeded): array
  {
    $atom = parent::getReactAtomForAttack($card, $targetCardId, $secondMissedNeeded);
    if ($card->getType() == CARD_MISSED) {
      $atom['src_name'] = clienttranslate('Missed used as a BANG! by Calamity Janet');
    }

    return $atom;
  }

  public function getBangCards($targetType = TARGET_NONE)
  {
    $res = parent::getBangCards();
    if (Rules::isAbilityAvailable()) {
      $hand = Cards::getHand($this->id);
      foreach ($hand as $card) {
        if ($card->getType() == CARD_MISSED) {
          $res['cards'][] = [
            'id' => $card->getId(),
            'options' => ['target_types' => [TARGET_NONE]],
            'amount' => 1,
          ];
        }
      }
    }
    return $res;
  }

  public function getDefensiveOptions(): array
  {
    $missed = parent::getDefensiveOptions();
    if (Rules::isAbilityAvailable()) {
      $amount = Stack::top()['missedNeeded'] ?? 1;
      $bangs = parent::getBangCards();
      foreach ($bangs['cards'] as $card) {
        $card['amount'] = $amount;
        $missed['cards'][] = $card;
      }
    }
    return $missed;
  }

  public function getHandOptions($lastCardOnly = false)
  {
    $res = parent::getHandOptions();
    if (Rules::isAbilityAvailable()) {
      $hand = Cards::getHand($this->id);
      foreach ($hand as $card) {
        if ($card->getType() == CARD_MISSED) {
          $mustPlayCardId = Globals::getMustPlayCardId();
          $cardId = $card->getId();
          $bang = $this->asBang($card);
          $cardOptions = ['id' => $cardId, 'options' => $bang->getPlayOptions($this)];
          if (Globals::getIsMustPlayCard() && $mustPlayCardId !== 0) {
            $cardOptions['mustPlay'] = $cardId === $mustPlayCardId;
          }
          $res['cards'][] = $cardOptions;
        }
      }
    }
    return $res;
  }

  private function asBang(AbstractCard $card): Bang
  {
    return new Bang(['id' => $card->getId(), 'value' => $card->getCopyValue(), 'color' => $card->getSuit()]);
  }

  public function getBangCardTypes(): array
  {
    return array_merge(parent::getBangCardTypes(), [CARD_MISSED]);
  }

  public function playCard(AbstractCard $card, array $args)
  {
    if ($card->getType() == CARD_MISSED) {
      $args['asBang'] = true;
      Notifications::cardPlayed($this, $card, $args);
      Log::addCardPlayed($this, $card, $args);
      $card = $this->asBang($card);
      $card->play($this, $args);
      $this->onChangeHand();
    } else {
      parent::playCard($card, $args);
    }
  }
}
