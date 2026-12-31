<?php
namespace Bga\Games\Bang\Cards;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Rules;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\BangActionCard;
use Bga\Games\Bang\Models\Player;

class Bang extends BangActionCard
{
  public function __construct($params = null)
  {
    parent::__construct($params);
    $this->type = CARD_BANG;
    $this->name = clienttranslate('BANG!');
    $this->text = clienttranslate('A Bang to a player in range. Can usually only be played once per turn');
    $this->symbols = [[SYMBOL_BANG, SYMBOL_INRANGE]];
    $this->copies = [
      // prettier-ignore
      BASE_GAME => [ 'AS', '8D', '9D', '10D', 'JD', 'QD', 'KD', 'AD', '2C', '3C', 'QH', 'KH', 'AH', '2D', '3D', '4D', '5D', '6D', '7D', '4C', '5C', '6C', '7C', '8C', '9C' ],
      HIGH_NOON => [],
      DODGE_CITY => ['8S', '5C', '6C', 'KC'],
    ];
    $this->effect = [
      'type' => BASIC_ATTACK,
      'range' => 0,
      'impacts' => INRANGE,
    ];
  }

  /**
   * Only one bang per turn, unless unlimitedBangs granted by Volcanic or by character
   */
  public function getPlayOptions(Player $player)
  {
    $aimingCards = Rules::isAimingCards();
    $bangPossible = !Rules::isBangStrictlyForbidden() && ($player->hasUnlimitedBangs() || Rules::getBangsAmountLeft() > 0);
    $bangsWithoutThis = $this->getBangsWithoutThisCard($player);
    $canPlayWithAnotherBang = Rules::isBangCouldBePlayedWithAnotherBang() && $bangsWithoutThis;
    if (!$aimingCards && !$bangPossible && !$canPlayWithAnotherBang) { return null; }

    $playOptions = [];
    $targetTypes = [];
    if ($aimingCards) {
      $targetTypes[] = TARGET_ALL_CARDS;
      $playOptions['card_targets'] = $player->keepAffected($this, Players::getLivingPlayers($player->getId())->getIds());
      // Rules::isAimingCards() is true currently for Ricochet only. Move this to card itself if this logic changes
      $playOptions['status_bar_message'] = clienttranslate('You must choose a card in play (Ricochet effect) or a player to use BANG! normally');
    }
    if ($bangPossible || $canPlayWithAnotherBang) {
      $targetTypes[] = TARGET_PLAYER;
    }

    $playOptions['target_types'] = $targetTypes;

    if ($canPlayWithAnotherBang) {
      if (count($bangsWithoutThis) > 0) {
        $playOptions['with_another_card'] = [
          'strict' => !$bangPossible,
          'cards' => $bangsWithoutThis,
          'targets' => $this->getTargetablePlayers($player)
        ];
      }
    }
    $playOptions['targets'] = $this->getTargetablePlayers($player);
    return $playOptions;
  }

  private function getBangsWithoutThisCard(Player $player): array
  {
    $others = array_filter($player->getBangCards()['cards'], fn(array $card) => $card['id'] !== $this->getId());
    return array_values(array_map(fn(array $card) => [
      'options' => ['targets' => $this->getTargetsOfPair($player, Cards::get($card['id']))],
    ] + $card, $others));
  }

  /** As for Doc Holyday, one of the two that is not a Diamond does for Apache Kid */
  private function getTargetsOfPair(Player $player, AbstractCard $second): array
  {
    $inRange = array_values(array_diff($player->getPlayersInRange(), [$player->getId()]));
    $affected = [...$player->keepAffected($this, $inRange), ...$player->keepAffected($second, $inRange)];
    return array_values(array_intersect($inRange, $affected));
  }

  public function play(Player $player, array $args): void
  {
    // FAQ, Q07. Sniper doesn't count as Bang! (secondCardId is set)
    // FAQ, Q09, Ricochet doesn't count as Bang! ($args['type'] should be 'player', not 'inPlay')
    if (!$args['secondCardId'] && $args['type'] !== 'inPlay') {
      Rules::bangPlayed();
    }
    parent::play($player, $args);
  }
}
