<?php
namespace Bga\Games\Bang\States;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Core\Notifications;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Core\Stack;
use Bga\Games\Bang\Models\AbstractCard;
use Bga\Games\Bang\Models\Player;
use Bga\Games\Bang\Core\Snapshots;

trait PlayCardTrait
{
  public function argPlayCards()
  {
    return [
      '_private' => [
        'active' => Players::getActive()->getHandOptions(),
      ],
    ];
  }

  public function stPlayCard()
  {
    $player = Players::getActive();
    if ($player->getHand()->count() == 0) {
      Notifications::tell(clienttranslate('${player_name} does not have any cards in hand and thus ends their turn'), [
        'player_name' => $player->getName(),
      ]);
      Stack::unsuspendNext(ST_PLAY_CARD);
      Stack::finishState();
    }
  }

  public function actPlayCard(
    int $id,
    ?int $player = null,
    ?string $optionType = null,
    ?int $optionArg = null,
    ?int $secondCardId = null
  ): void {
    Snapshots::take();
    $this->playCardAction($id, [
      'type' => $optionType,
      'player' => $player,
      'arg' => $optionArg,
      'secondCardId' => $secondCardId,
    ]);
  }

  private function playCardAction(int $cardId, array $args): void
  {
    $options = array_column($this->argPlayCards()['_private']['active']['cards'], 'options', 'id');
    if (!isset($options[$cardId])) {
      throw new \Bga\GameFramework\VisibleSystemException('You cannot play this card!');
    }

    $player = Players::getActive();
    $args = $this->checkPlayArgs($cardId, $args, $options[$cardId], $player);
    $card = Cards::get($cardId);
    $this->checkForMustPlayCard($card, $player);
    $player->playCard($card, $args);
    $this->giveExtraTime($player->getId());

    Stack::finishState();
  }

  /**
   * @param array $options what the player was offered for this card
   * @return array the args the card needs
   */
  private function checkPlayArgs(int $cardId, array $args, array $options, Player $player): array
  {
    $targetTypes = $options['target_types'];
    if (in_array(TARGET_NONE, $targetTypes)) {
      // The client may still send the target of a choice the player has given up
      return array_fill_keys(array_keys($args), null);
    }

    $isCardInPlay = $args['type'] === LOCATION_INPLAY;
    $possibleTypes = $isCardInPlay ? [TARGET_CARD, TARGET_ALL_CARDS] : [TARGET_CARD, TARGET_PLAYER];
    $secondCard = $options['with_another_card'] ?? null;
    $isSecondCardMissing = is_null($args['secondCardId']) && ($secondCard['strict'] ?? false);
    if (
      !in_array($args['type'], ['player', LOCATION_INPLAY], true) ||
      empty(array_intersect($possibleTypes, $targetTypes)) ||
      $isSecondCardMissing
    ) {
      throw new \Bga\GameFramework\VisibleSystemException('You cannot make this choice!');
    }

    $targets = $options['targets'];
    if (!is_null($args['secondCardId'])) {
      $this->checkOffered([$args['secondCardId']], array_diff(array_column($secondCard['cards'] ?? [], 'id'), [$cardId]));
      $targets = $secondCard['targets'];
    }
    if ($isCardInPlay && in_array(TARGET_ALL_CARDS, $targetTypes)) {
      $targets = Players::getLivingPlayers($player->getId())->getIds();
    }
    $this->checkOffered([$args['player']], $targets);
    if ($isCardInPlay) {
      $this->checkOffered([$args['arg']], Cards::getInPlay($args['player'])->getIds());
    }
    return $args;
  }

  public function checkForMustPlayCard(AbstractCard $card, Player $player)
  {
    $mustPlayCardId = Globals::getMustPlayCardId();
    if (Globals::getIsMustPlayCard() && $mustPlayCardId !== 0) {
      if ($card->getId() === $mustPlayCardId) {
        Globals::setMustPlayCardId(0);
        Globals::setIsMustPlayCard(false);
      } else {
        $cardType = $card->getType();
        $mustPlayCardType = Cards::get($mustPlayCardId)->getType();
        if ($player->getCharacter() === CALAMITY_JANET) {
          if ($cardType === CARD_MISSED) {
            $cardType = CARD_BANG;
          }
          if ($mustPlayCardType === CARD_MISSED) {
            $mustPlayCardType = CARD_BANG;
          }
        }
        if ($cardType === $mustPlayCardType) {
          throw new \Bga\GameFramework\UserException(
            clienttranslate(
              'You must play the highlighted card first because of the Law Of The West event'
            )
          );
        }
        // Technically this should be out of "if ($mustPlayCardId !== 0)". However, I really don't want to add an
        // unused state each time any card played. Currently, is used for Law Of The West only. If any more
        // EFFECT_BEFORE_EACH_PLAY_CARD will be added - consider to move it out of the if
        Stack::insertOnTop(Stack::newSimpleAtom(ST_RESOLVE_BEFORE_PLAY_CARD_EFFECT, $player));
      }
    }
  }
}
