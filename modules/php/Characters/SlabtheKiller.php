<?php
namespace Bga\Games\Bang\Characters;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;

class SlabtheKiller extends \Bga\Games\Bang\Models\Player
{
  public function __construct($row = null)
  {
    $this->character = SLAB_THE_KILLER;
    $this->character_name = clienttranslate('Slab the Killer');
    $this->text = [clienttranslate('Players trying to cancel his BANG! cards need to play 2 Missed!')];
    $this->bullets = 4;
    parent::__construct($row);
  }

  public function getReactAtomForAttack(AbstractCard $card, ?int $targetCardId, bool $secondMissedNeeded): array
  {
    $secondMissedNeeded = $secondMissedNeeded || ($card->getType() === CARD_BANG && Rules::isAbilityAvailable());
    return parent::getReactAtomForAttack($card, $targetCardId, $secondMissedNeeded);
  }
}
