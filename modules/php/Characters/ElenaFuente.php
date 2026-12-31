<?php
declare(strict_types=1);

namespace Bga\Games\Bang\Characters;

use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;

class ElenaFuente extends Player
{
  public function __construct($row = null)
  {
    $this->character = ELENA_FUENTE;
    $this->character_name = unreleased('Elena Fuente');
    $this->text = [unreleased('She can use any card in her hand as a Missed!')];
    $this->bullets = 3;
    $this->expansion = DODGE_CITY;
    parent::__construct($row);
  }

  public function getDefensiveOptions(): array
  {
    $options = parent::getDefensiveOptions();
    foreach ($this->getHand() as $card) {
      if ($this->isUsedAsMissed($card)) {
        $options['cards'][] = [
          'id' => $card->getId(),
          'amount' => Stack::top()['missedNeeded'] ?? 1,
          'options' => ['target_types' => [TARGET_NONE]],
        ];
      }
    }
    return $options;
  }

  public function isUsedAsMissed(AbstractCard $card): bool
  {
    $isMissed = $card->getColor() === BROWN && $card->getEffectType() === DEFENSIVE;
    return !$isMissed && Rules::isAbilityAvailable() && in_array($card->getId(), $this->getHand()->getIds(), true);
  }
}
