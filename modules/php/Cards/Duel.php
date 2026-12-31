<?php
namespace Bga\Games\Bang\Cards;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Models\Player;

class Duel extends \Bga\Games\Bang\Models\BrownCard
{
  public function __construct($id = null, $copy = '')
  {
    parent::__construct($id, $copy);
    $this->type = CARD_DUEL;
    $this->name = clienttranslate('Duel');
    $this->text = clienttranslate(
      'A target player discards a BANG! then you, etc. First player failing to discard a BANG! loses 1 life point.'
    );
    $this->symbols = [[$this->text]];
    $this->copies = [
      BASE_GAME => ['QD', 'JS', '8C'],
      HIGH_NOON => [],
      DODGE_CITY => [],
    ];
    $this->effect = [
      'type' => OTHER,
      'range' => 0,
      'impacts' => ANY,
    ];
  }

  /*
   *
   */
  public function getPlayOptions(Player $player)
  {
    $targets = $player->keepAffected($this, Players::getLivingPlayers($player->getId())->getIds());
    return $targets === [] ? null : ['target_types' => [TARGET_PLAYER], 'targets' => $targets];
  }

  public function play(Player $player, array $args): void
  {
    parent::play($player, $args);
    $atom = Stack::newAtom(ST_REACT, [
      'type' => REACT_TYPE_DUEL,
      'msgActive' => clienttranslate('${you} may react to the duel by discarding a Bang!'),
      'msgInactive' => clienttranslate('${actplayer} may react to the duel by discarding a Bang!'),
      'src' => $this->jsonSerialize(),
      'attacker' => $player->getId(),
      'opponent' => $args['player'],
      'pId' => $args['player'],
    ]);

    Stack::insertOnTop($atom);
  }

  public function getReactionOptions($player)
  {
    return $player->getBangCards();
  }

  public function pass(Player $player)
  {
    $player->loseLife();
  }

  public function react($card, $player)
  {
    $player->discardCard($card);

    // Get top of the stack, change pId and insertAfter
    $atom = Stack::top();
    $atom['pId'] = $atom['pId'] == $atom['attacker'] ? $atom['opponent'] : $atom['attacker'];
    Stack::insertAfter($atom);
  }
}
