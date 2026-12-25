<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\UserException;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Managers\Cards;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An action takes every choice the client can send, and nothing the player wasn't offered. */
final class OfferedChoiceTest extends TestCase
{
    use PlaysTheGame;

    // ── actReact ─────────────────────────────────────────────────────────────

    /** Report 233380: Sniper's double BANG! was answered with a card the player didn't have. */
    public function testACardFromAnotherHandIsNoReaction(): void
    {
        $this->attack(CARD_BANG);
        $this->give(2, CARD_MISSED);
        [$foreign] = $this->give(3, CARD_MISSED);

        $this->assertReactionRefused($foreign);
        $this->assertContains($foreign, $this->hand(3));
    }

    /** Reports 174227 and 130695 (cards in hand), 140684 (the Sheriff discarded a Barrel in a Duel). */
    #[DataProvider('cardsThatDoNotAnswer')]
    public function testACardThatDoesNotAnswerTheAttackIsRefused(int $attack, int $card): void
    {
        $this->attack($attack);
        $this->give(2, CARD_MISSED, CARD_BANG);
        [$id] = $card === CARD_BARREL || $card === CARD_SCOPE ? $this->inPlay(2, $card) : $this->give(2, $card);

        $this->assertReactionRefused($id);
    }

    public static function cardsThatDoNotAnswer(): array
    {
        return [
            'BANG! to a BANG!' => [CARD_BANG, CARD_BANG],
            'Beer to a BANG!' => [CARD_BANG, CARD_BEER],
            'Scope to a BANG!' => [CARD_BANG, CARD_SCOPE],
            'Missed! to a Duel' => [CARD_DUEL, CARD_MISSED],
            'Barrel to a Duel' => [CARD_DUEL, CARD_BARREL],
            'Missed! to Indians!' => [CARD_INDIANS, CARD_MISSED],
            'Barrel to Indians!' => [CARD_INDIANS, CARD_BARREL],
        ];
    }

    public function testNoCardIsNoReaction(): void
    {
        $this->attack(CARD_BANG);
        $this->give(2, CARD_MISSED);

        $this->assertReactionRefused();
    }

    public function testOneMissedIsEnoughForABang(): void
    {
        $this->attack(CARD_BANG);
        $missed = $this->give(2, CARD_MISSED, CARD_MISSED);

        $this->assertReactionRefused(...$missed);
    }

    public function testSlabTheKillerTakesTwoDifferentMissed(): void
    {
        $this->attack(CARD_BANG, SLAB_THE_KILLER);
        $missed = $this->give(2, CARD_MISSED, CARD_MISSED, CARD_MISSED);

        $this->assertReactionRefused(...$missed);
        $this->assertReactionRefused($missed[0], $missed[0]);
    }

    public function testABarrelAnswersOnlyOnce(): void
    {
        $this->attack(CARD_BANG);
        $this->give(2, CARD_MISSED);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->stackDeck(['2S']);
        $this->react(2, $barrel);

        $this->assertReactionRefused($barrel);
    }

    #[DataProvider('answers')]
    public function testAnAnswerIsAccepted(int $attack, int $card, int $character = VULTURE_SAM): void
    {
        $this->attack($attack, target: $character);
        [$id] = $this->give(2, $card, CARD_BEER);
        $hp = $this->player(2, fn($player) => $player->getHp());

        $this->react(2, $id);

        $this->assertHp(2, $hp);
        $this->assertHand(2, CARD_BEER);
    }

    public static function answers(): array
    {
        return [
            'Missed! to a BANG!' => [CARD_BANG, CARD_MISSED],
            'Missed! to Gatling' => [CARD_GATLING, CARD_MISSED],
            'BANG! to a Duel' => [CARD_DUEL, CARD_BANG],
            'BANG! to Indians!' => [CARD_INDIANS, CARD_BANG],
            'Calamity Janet, BANG! to a BANG!' => [CARD_BANG, CARD_BANG, CALAMITY_JANET],
            'Calamity Janet, Missed! to a Duel' => [CARD_DUEL, CARD_MISSED, CALAMITY_JANET],
            'Calamity Janet, Missed! to Indians!' => [CARD_INDIANS, CARD_MISSED, CALAMITY_JANET],
        ];
    }

    public function testABarrelIsAccepted(): void
    {
        $this->attack(CARD_BANG);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_BEER);
        $this->stackDeck(['QH']);

        $this->react(2, $barrel);

        $this->assertLog('Barrel was successful');
        $this->assertState('playCard', seat: 1);
    }

    public function testSlabTheKillerIsAnsweredWithTwoMissedAtOnce(): void
    {
        $this->attack(CARD_BANG, SLAB_THE_KILLER);
        $missed = $this->give(2, CARD_MISSED, CARD_MISSED);

        $this->react(2, ...$missed);

        $this->assertHand(2);
        $this->assertState('playCard', seat: 1);
    }

    public function testSlabTheKillerIsAnsweredWithOneMissedAfterTheOther(): void
    {
        $this->attack(CARD_BANG, SLAB_THE_KILLER);
        [$first, $second] = $this->give(2, CARD_MISSED, CARD_MISSED);

        $this->react(2, $first);
        $this->assertState('react', seat: 2);
        $this->react(2, $second);

        $this->assertState('playCard', seat: 1);
    }

    /** After the first Missed! the client still takes a click on the Barrel. */
    public function testSlabTheKillerIsAnsweredWithAMissedAndABarrelAtOnce(): void
    {
        $this->attack(CARD_BANG, SLAB_THE_KILLER);
        [$missed] = $this->give(2, CARD_MISSED, CARD_BEER);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->stackDeck(['QH']);

        $this->react(2, $missed, $barrel);

        $this->assertHand(2, CARD_BEER);
        $this->assertState('playCard', seat: 1);
    }

    public function testASniperIsAnsweredWithTwoMissed(): void
    {
        $this->newGame(options: [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY], characters: [1 => WILLY_THE_KID, 2 => VULTURE_SAM]);
        $this->event(CARD_SNIPER);
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang, $second] = $this->give(1, CARD_BANG, CARD_BANG, CARD_BEER);
        $missed = $this->give(2, CARD_MISSED, CARD_MISSED);
        $this->play(1, $bang, target: 2, secondCard: $second);

        $this->react(2, ...$missed);

        $this->assertHand(2);
        $this->assertState('playCard', seat: 1);
    }

    // ── actReact while dying ─────────────────────────────────────────────────

    public function testOnlyTheirOwnBeerSavesADyingPlayer(): void
    {
        [$beer, , $bang] = $this->shootDown(VULTURE_SAM, CARD_BEER, CARD_BEER, CARD_BANG);
        [$foreign] = $this->give(3, CARD_BEER);

        foreach ([[$bang], [$foreign], [$beer, $beer], []] as $ids) {
            $this->assertReactionRefused(...$ids);
        }
    }

    public function testOneBeerIsEnoughAtZero(): void
    {
        $beers = $this->shootDown(VULTURE_SAM, CARD_BEER, CARD_BEER);
        $this->assertReactionRefused(...$beers);

        $this->react(2, $beers[0]);

        $this->assertHp(2, 1);
        $this->assertHand(2, CARD_BEER);
    }

    #[DataProvider('waysToDrinkTwoBeers')]
    public function testADyingPlayerDrinksAsManyBeersAsNeeded(bool $isAtOnce): void
    {
        $this->newGame(characters: [2 => VULTURE_SAM]);
        $this->emptyHand(1);
        $this->emptyHand(2);
        $this->give(1, CARD_BANG);
        $beers = $this->give(2, CARD_BEER, CARD_BEER, CARD_BEER);
        $this->inPlay(2, CARD_DYNAMITE);
        $this->hp(2, 2);
        $this->stackDeck(['2S']);
        $this->endTurn(1);
        $this->assertHp(2, -1);
        $this->assertReactionRefused(...$beers);

        if ($isAtOnce) {
            $this->react(2, $beers[0], $beers[1]);
        } else {
            $this->react(2, $beers[0]);
            $this->assertState('reactBeer', seat: 2);
            $this->react(2, $beers[1]);
        }

        $this->assertHp(2, 1);
        $this->assertState('playCard', seat: 2);
    }

    public static function waysToDrinkTwoBeers(): array
    {
        return ['at once' => [true], 'one by one' => [false]];
    }

    public function testADyingSidKetchumDrinksABeer(): void
    {
        [$beer, $bang] = $this->shootDown(SID_KETCHUM, CARD_BEER, CARD_BANG);
        $this->assertReactionRefused($bang);

        $this->react(2, $beer);

        $this->assertHp(2, 1);
        $this->assertHand(2, CARD_BANG);
    }

    public function testADyingSidKetchumUsesHisAbility(): void
    {
        $ids = $this->shootDown(SID_KETCHUM, CARD_MISSED, CARD_BANG);

        $this->useAbility(2, ...$ids);

        $this->assertHp(2, 1);
        $this->assertHand(2);
    }

    // ── actPlayCard ──────────────────────────────────────────────────────────

    #[DataProvider('cardsPlayedAtAPlayer')]
    public function testACardIsPlayedAtAPlayer(int $card, int $target): void
    {
        $this->myTurn();
        [$id] = $this->give(1, $card, CARD_BEER);
        $this->give($target, CARD_MISSED);

        $this->play(1, $id, target: $target);

        $this->assertNotContains($id, $this->hand(1));
    }

    public static function cardsPlayedAtAPlayer(): array
    {
        return [
            'BANG! in range' => [CARD_BANG, 2],
            'Duel at any distance' => [CARD_DUEL, 3],
            'Jail at any distance' => [CARD_JAIL, 3],
            'Panic! at distance 1' => [CARD_PANIC, 4],
            'Cat Balou at any distance' => [CARD_CAT_BALOU, 3],
            'Panic! at themselves' => [CARD_PANIC, 1],
            'Cat Balou at themselves' => [CARD_CAT_BALOU, 1],
        ];
    }

    #[DataProvider('cardsPlayedAtACardInPlay')]
    public function testACardIsPlayedAtACardInPlay(int $card, int $target): void
    {
        $this->myTurn();
        [$id] = $this->give(1, $card, CARD_BEER);
        [$scope] = $this->inPlay($target, CARD_SCOPE);

        $this->play(1, $id, targetCard: $scope);

        $this->assertNotContains($scope, $this->cardsInPlay($target));
        $this->assertSame($card === CARD_PANIC, in_array($scope, $this->hand(1), true));
    }

    public static function cardsPlayedAtACardInPlay(): array
    {
        return [
            'Panic! at distance 1' => [CARD_PANIC, 2],
            'Cat Balou at any distance' => [CARD_CAT_BALOU, 3],
            'Panic! at their own card' => [CARD_PANIC, 1],
            'Cat Balou at their own card' => [CARD_CAT_BALOU, 1],
        ];
    }

    public function testAPlayerPutsThemselvesInJail(): void
    {
        $this->myTurn();
        $this->endTurn(1);
        [$jail] = $this->give(2, CARD_JAIL, CARD_BEER);

        $this->play(2, $jail, target: 2);

        $this->assertContains($jail, $this->cardsInPlay(2));
    }

    #[DataProvider('playersNotOffered')]
    public function testAPlayerWhoWasNotOfferedIsNoTarget(int $card, int $target): void
    {
        $this->myTurn();
        [$id] = $this->give(1, $card, CARD_BEER);
        $this->give($target, CARD_MISSED);

        $this->assertPlayRefused(fn() => $this->play(1, $id, target: $target));
    }

    public static function playersNotOffered(): array
    {
        return [
            'BANG! out of range' => [CARD_BANG, 3],
            'BANG! at themselves' => [CARD_BANG, 1],
            'Duel with themselves' => [CARD_DUEL, 1],
            'Jail for the Sheriff' => [CARD_JAIL, 1],
            'Panic! at distance 2' => [CARD_PANIC, 3],
        ];
    }

    public function testNobodyGoesToJailTwice(): void
    {
        $this->myTurn();
        [$jail] = $this->give(1, CARD_JAIL, CARD_BEER);
        $this->inPlay(2, CARD_JAIL);

        $this->assertPlayRefused(fn() => $this->play(1, $jail, target: 2));
    }

    #[DataProvider('targetedCards')]
    public function testATargetIsNeeded(int $card): void
    {
        $this->myTurn();
        [$id] = $this->give(1, $card, CARD_BEER);

        foreach ([[], ['player' => $this->playerId(2)], ['optionType' => 'player'], ['optionType' => 'inPlay', 'player' => $this->playerId(2)]] as $args) {
            $this->assertPlayRefused(fn() => $this->actAs(1, 'actPlayCard', ['id' => $id] + $args));
        }
    }

    public static function targetedCards(): array
    {
        return ['BANG!' => [CARD_BANG], 'Duel' => [CARD_DUEL], 'Jail' => [CARD_JAIL], 'Panic!' => [CARD_PANIC], 'Cat Balou' => [CARD_CAT_BALOU]];
    }

    /** Reports 219690 and 200425: Cat Balou took a card that wasn't in front of the player. */
    #[DataProvider('cardsThatTakeACard')]
    public function testOnlyACardInFrontOfThatPlayerIsTaken(int $card): void
    {
        $this->myTurn();
        [$id] = $this->give(1, $card, CARD_BEER);
        [$inHand] = $this->give(2, CARD_MISSED);
        [$elsewhere] = $this->inPlay(4, CARD_SCOPE);
        [$inDeck] = $this->stackDeck([CARD_JAIL]);

        foreach ([$inHand, $elsewhere, $inDeck] as $target) {
            $this->assertPlayRefused(fn() => $this->playAtCard($id, 2, $target));
        }
    }

    public static function cardsThatTakeACard(): array
    {
        return ['Panic!' => [CARD_PANIC], 'Cat Balou' => [CARD_CAT_BALOU]];
    }

    public function testPanicTakesNoCardInPlayOutOfRange(): void
    {
        $this->myTurn();
        [$panic] = $this->give(1, CARD_PANIC, CARD_BEER);
        [$scope] = $this->inPlay(3, CARD_SCOPE);

        $this->assertPlayRefused(fn() => $this->play(1, $panic, targetCard: $scope));
    }

    public function testAnEmptyHandIsStillExplainedToThePlayer(): void
    {
        $this->myTurn();
        [$catBalou] = $this->give(1, CARD_CAT_BALOU, CARD_BEER);

        $this->assertPlayRefused(fn() => $this->play(1, $catBalou, target: 2), UserException::class);
    }

    /** Report 239484: the log named the target of a choice given up, which an open page may still send. */
    #[DataProvider('cardsWithoutATarget')]
    public function testACardWithoutATargetIgnoresOne(int $card): void
    {
        $this->myTurn();
        $this->hp(1, 1);
        [$id, , $second] = $this->give(1, $card, CARD_MISSED, CARD_BANG);
        [$missed] = $this->give(2, CARD_MISSED);
        [$scope] = $this->inPlay(2, CARD_SCOPE);

        $this->actAs(1, 'actPlayCard', [
            'id' => $id,
            'player' => $this->playerId(2),
            'optionType' => 'inPlay',
            'optionArg' => $scope,
            'secondCardId' => $second,
        ]);

        $this->assertStringNotContainsString('target', implode("\n", array_column($this->sent, 'log')));
        $this->assertNotContains($id, $this->hand(1));
        $this->assertContains($second, $this->hand(1));
        $this->assertSame([$missed], $this->hand(2));
        $this->assertSame([$scope], $this->cardsInPlay(2));
        $this->assertHp(1, $card === CARD_BEER ? 2 : 1);
    }

    public static function cardsWithoutATarget(): array
    {
        return ['Beer' => [CARD_BEER], 'Stagecoach' => [CARD_STAGECOACH], 'Mustang' => [CARD_MUSTANG]];
    }

    public function testOnlyOneBangATurn(): void
    {
        $this->myTurn();
        [, $second] = $this->spendTheBang(CARD_BANG);

        $this->assertPlayRefused(fn() => $this->play(1, $second, target: 2));
    }

    public function testCalamityJanetShootsWithAMissedOnceATurn(): void
    {
        $this->myTurn(CALAMITY_JANET);
        [$first, $second] = $this->give(1, CARD_MISSED, CARD_MISSED, CARD_BEER);

        $this->play(1, $first, target: 2);

        $this->assertState('playCard', seat: 1);
        $this->assertPlayRefused(fn() => $this->play(1, $second, target: 2));
    }

    public function testTheHighlightedCardOfLawOfTheWestIsPlayed(): void
    {
        $this->myTurn(event: CARD_LAW_OF_THE_WEST);
        [$bang, $catBalou] = $this->give(1, CARD_BANG, CARD_CAT_BALOU, CARD_BEER);
        $this->give(2, CARD_BEER);
        $this->h->arrange(function () use ($bang): void {
            Globals::setMustPlayCardId($bang);
            Globals::setIsMustPlayCard(true);
        });

        $this->play(1, $catBalou, target: 2);
        $this->assertState('playCard', seat: 1);
        $this->play(1, $bang, target: 2);

        $this->assertHand(1, CARD_BEER);
    }

    // ── actPlayCard with Sniper ──────────────────────────────────────────────

    #[DataProvider('sniperShots')]
    public function testASniperShoots(int $character, int $first, int $second, bool $isBangSpent): void
    {
        $this->myTurn($character, CARD_SNIPER);
        if ($isBangSpent) {
            $this->spendTheBang();
        }
        $this->give(2, CARD_SALOON);
        [$firstId, $secondId] = $this->give(1, $first, $second, CARD_BEER);

        $this->play(1, $firstId, target: 2, secondCard: $secondId);

        $this->assertState('react', seat: 2);
        $this->assertNotContains($firstId, $this->hand(1));
        $this->assertNotContains($secondId, $this->hand(1));
    }

    public static function sniperShots(): array
    {
        return [
            'instead of the BANG!' => [VULTURE_SAM, CARD_BANG, CARD_BANG, false],
            'after the BANG!' => [VULTURE_SAM, CARD_BANG, CARD_BANG, true],
            'Calamity Janet, Missed! second' => [CALAMITY_JANET, CARD_BANG, CARD_MISSED, false],
            'Calamity Janet, Missed! first' => [CALAMITY_JANET, CARD_MISSED, CARD_BANG, true],
            'Calamity Janet, two Missed!' => [CALAMITY_JANET, CARD_MISSED, CARD_MISSED, true],
        ];
    }

    public function testASingleBangIsStillPossibleWithSniper(): void
    {
        $this->myTurn(event: CARD_SNIPER);
        [$bang, $second] = $this->give(1, CARD_BANG, CARD_BANG, CARD_BEER);

        $this->play(1, $bang, target: 2);

        $this->assertHand(1, CARD_BANG, CARD_BEER);
        $this->assertContains($second, $this->hand(1));
    }

    /** Reports 261339 and 181070: one BANG! clicked twice was a Sniper's shot. */
    #[DataProvider('spentOrNot')]
    public function testASniperNeedsTwoCards(bool $isBangSpent): void
    {
        $this->myTurn(event: CARD_SNIPER);
        if ($isBangSpent) {
            $this->spendTheBang();
        }
        [$bang, , $beer] = $this->give(1, CARD_BANG, CARD_BANG, CARD_BEER);
        [$foreign] = $this->give(2, CARD_BANG);

        foreach ([$bang, $beer, $foreign] as $second) {
            $this->assertPlayRefused(fn() => $this->play(1, $bang, target: 2, secondCard: $second));
        }
        if ($isBangSpent) {
            $this->assertPlayRefused(fn() => $this->play(1, $bang, target: 2));
        }
    }

    public static function spentOrNot(): array
    {
        return ['BANG! still possible' => [false], 'BANG! already played' => [true]];
    }

    public function testCalamityJanetsOnlyMissedIsNoSniper(): void
    {
        $this->myTurn(CALAMITY_JANET, CARD_SNIPER);
        [$missed] = $this->give(1, CARD_MISSED, CARD_BEER);

        $options = array_column($this->player(1, fn($player) => $player->getHandOptions())['cards'], 'options', 'id');
        $this->assertArrayNotHasKey('with_another_card', $options[$missed]);
        $this->assertPlayRefused(fn() => $this->play(1, $missed, target: 2, secondCard: $missed));
    }

    public function testASniperIsBoundByRange(): void
    {
        $this->myTurn(event: CARD_SNIPER);
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG);

        $this->assertPlayRefused(fn() => $this->play(1, $first, target: 3, secondCard: $second));
    }

    public function testTwoCardsNeedSniper(): void
    {
        $this->myTurn();
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG);

        $this->assertPlayRefused(fn() => $this->play(1, $first, target: 2, secondCard: $second));
    }

    // ── actPlayCard with Ricochet ────────────────────────────────────────────

    #[DataProvider('spentOrNot')]
    public function testARicochetHitsACardAtAnyDistance(bool $isBangSpent): void
    {
        $this->myTurn(event: CARD_RICOCHET);
        if ($isBangSpent) {
            $this->spendTheBang();
        }
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        [$scope] = $this->inPlay(3, CARD_SCOPE);

        $this->play(1, $bang, targetCard: $scope);

        $this->assertNotContains($scope, $this->cardsInPlay(3));
        $this->assertState('playCard', seat: 1);
    }

    public function testABangHitsAPlayerDuringRicochetOnce(): void
    {
        $this->myTurn(event: CARD_RICOCHET);
        [$first, $second] = $this->give(1, CARD_BANG, CARD_BANG, CARD_BEER);

        $this->assertPlayRefused(fn() => $this->play(1, $first, target: 3));
        $this->play(1, $first, target: 2);

        $this->assertPlayRefused(fn() => $this->play(1, $second, target: 2));
    }

    public function testARicochetHitsOnlyCardsInFrontOfOtherPlayers(): void
    {
        $this->myTurn(event: CARD_RICOCHET);
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        [$own] = $this->inPlay(1, CARD_MUSTANG);
        [$inHand] = $this->give(2, CARD_MISSED);
        [$scope] = $this->inPlay(3, CARD_SCOPE);

        $this->assertPlayRefused(fn() => $this->playAtCard($bang, 1, $own));
        $this->assertPlayRefused(fn() => $this->playAtCard($bang, 2, $inHand));
        $this->assertPlayRefused(fn() => $this->playAtCard($bang, 2, $scope));
    }

    public function testABangHitsNoCardWithoutRicochet(): void
    {
        $this->myTurn();
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        [$scope] = $this->inPlay(2, CARD_SCOPE);

        $this->assertPlayRefused(fn() => $this->play(1, $bang, targetCard: $scope));
    }

    // ── actUseAbility ────────────────────────────────────────────────────────

    public function testSidKetchumDiscardsTwoCardsInHisTurn(): void
    {
        $this->myTurn(SID_KETCHUM);
        $this->hp(1, 2);
        $ids = $this->give(1, CARD_MISSED, CARD_BANG, CARD_BEER);

        $this->useAbility(1, $ids[0], $ids[1]);

        $this->assertHp(1, 3);
        $this->assertHand(1, CARD_BEER);
        $this->assertState('playCard', seat: 1);
    }

    public function testSidKetchumDiscardsExactlyTwoCardsOfHisOwnHand(): void
    {
        $this->myTurn(SID_KETCHUM);
        $this->hp(1, 2);
        [$first, $second, $third] = $this->give(1, CARD_MISSED, CARD_BANG, CARD_BEER);
        [$inPlay] = $this->inPlay(1, CARD_SCOPE);
        [$foreign] = $this->give(2, CARD_MISSED);

        foreach ([[], [$first], [$first, $first], [$first, $second, $third], [$first, $inPlay], [$first, $foreign]] as $ids) {
            $this->assertAbilityRefused(1, ...$ids);
        }
    }

    public function testSidKetchumWithOneCardHasNoAbility(): void
    {
        $this->myTurn(SID_KETCHUM);
        [$id] = $this->give(1, CARD_MISSED);

        $this->assertAbilityRefused(1, $id, $id);
    }

    public function testSidKetchumHasNoAbilityWhileReacting(): void
    {
        $this->attack(CARD_BANG, target: SID_KETCHUM);
        $ids = $this->give(2, CARD_BEER, CARD_BEER);

        $this->assertAbilityRefused(2, ...$ids);
    }

    #[DataProvider('attacksABarrelAnswers')]
    public function testJourdonnaisDrawsAgainstAnAttack(int $attack, string $flipped, bool $isMissed): void
    {
        $this->attack($attack, target: JOURDONNAIS);
        $this->give(2, CARD_BEER);
        $hp = $this->player(2, fn($player) => $player->getHp());
        $this->stackDeck([$flipped]);

        $this->useAbility(2);

        $this->assertLog($isMissed ? 'Jourdonnais effect was successful' : 'Jourdonnais effect failed');
        if (!$isMissed) {
            $this->assertState('react', seat: 2);
            $this->assertAbilityRefused(2);
        }
        $this->assertHp(2, $hp);
    }

    public static function attacksABarrelAnswers(): array
    {
        return [
            'BANG!, a Heart' => [CARD_BANG, 'QH', true],
            'BANG!, no Heart' => [CARD_BANG, '2S', false],
            'Gatling, a Heart' => [CARD_GATLING, 'QH', true],
        ];
    }

    public function testJourdonnaisDrawsAfterAMissedAgainstSlabTheKiller(): void
    {
        $this->attack(CARD_BANG, SLAB_THE_KILLER, JOURDONNAIS);
        [$missed] = $this->give(2, CARD_MISSED, CARD_BEER);
        $this->react(2, $missed);
        $this->stackDeck(['QH']);

        $this->useAbility(2);

        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('attacksABarrelDoesNotAnswer')]
    public function testJourdonnaisDoesNotDrawInADuelOrAgainstIndians(int $attack): void
    {
        $this->attack($attack, target: JOURDONNAIS);
        $this->give(2, CARD_BANG);

        $this->assertAbilityRefused(2);
    }

    public static function attacksABarrelDoesNotAnswer(): array
    {
        return ['Duel' => [CARD_DUEL], 'Indians!' => [CARD_INDIANS]];
    }

    public function testADyingJourdonnaisDoesNotDraw(): void
    {
        $this->shootDown(JOURDONNAIS, CARD_BEER);

        $this->assertAbilityRefused(2);
    }

    /** Kit Carlson would put any card, from anybody's hand, on top of the deck. */
    #[DataProvider('charactersWithoutAnAbilityToUse')]
    public function testOtherCharactersHaveNoAbilityToUse(int $character): void
    {
        $this->newGame(characters: [1 => $character]);
        if ($character === KIT_CARLSON) {
            $selection = $this->selection();
            $this->select(1, $selection[0], $selection[1]);
        }
        $this->assertState('playCard', seat: 1);
        [$foreign] = $this->give(2, CARD_MISSED);

        $this->assertAbilityRefused(1, $foreign);
    }

    public static function charactersWithoutAnAbilityToUse(): array
    {
        return ['Kit Carlson' => [KIT_CARLSON], 'Willy the Kid' => [WILLY_THE_KID]];
    }

    // ── actSelect ────────────────────────────────────────────────────────────

    public function testOneCardIsPickedFromTheGeneralStore(): void
    {
        $this->myTurn();
        [$store] = $this->give(1, CARD_GENERAL_STORE, CARD_BEER);
        $cards = $this->stackDeck([CARD_BANG, CARD_MISSED, CARD_JAIL, CARD_DUEL]);
        [$foreign] = $this->give(2, CARD_SALOON);
        $this->play(1, $store);

        $this->assertSelectRefused(1, [[], [$cards[0], $cards[1]], [$cards[0], $cards[0]], [$foreign]]);
        $this->select(1, $cards[0]);

        $this->assertHand(1, CARD_BEER, CARD_BANG);
    }

    public function testKitCarlsonPicksExactlyTwoOfHisThreeCards(): void
    {
        $this->newGame(characters: [1 => KIT_CARLSON]);
        $this->assertState('selectCard', seat: 1);
        $cards = $this->selection();

        $this->assertSelectRefused(1, [[$cards[0]], $cards, [$cards[0], $cards[0]]]);
        $this->select(1, $cards[2], $cards[0]);

        $this->assertState('playCard', seat: 1);
        $this->assertContains($cards[0], $this->hand(1));
        $this->assertContains($cards[2], $this->hand(1));
        $this->assertNotContains($cards[1], $this->hand(1));
    }

    public function testLuckyDukePicksOneOfHisTwoCards(): void
    {
        $this->attack(CARD_BANG, target: LUCKY_DUKE);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_BEER);
        $cards = $this->stackDeck(['2S', 'QH']);
        $this->react(2, $barrel);
        $this->assertState('selectCard', seat: 2);

        $this->assertSelectRefused(2, [[], $cards, [$barrel]]);
        $this->select(2, $cards[1]);

        $this->assertState('playCard', seat: 1);
    }

    // ── actDiscardExcess ─────────────────────────────────────────────────────

    public function testExactlyTheExcessIsDiscarded(): void
    {
        $this->myTurn();
        $this->hp(1, 2);
        [$first, $second, $third] = $this->give(1, CARD_MISSED, CARD_BANG, CARD_BEER, CARD_SALOON);
        [$inPlay] = $this->inPlay(1, CARD_SCOPE);
        [$foreign] = $this->give(2, CARD_MISSED);
        $this->endTurn(1);
        $this->assertState('discardExcess', seat: 1);

        foreach ([[], [$first], [$first, $first], [$first, $second, $third], [$first, $inPlay], [$first, $foreign]] as $ids) {
            $this->assertRefusedUntouched(fn() => $this->discardExcess(1, ...$ids));
        }
        $this->discardExcess(1, $third, $first);

        $this->assertHand(1, CARD_BANG, CARD_SALOON);
    }

    // ── actDiscardEliminate and actDiscardVicePenalty ────────────────────────

    #[DataProvider('ordersOfTheLastDiscard')]
    public function testADyingPlayerDiscardsEverythingInFrontOfPedroRamirez(bool $isOwnOrder): void
    {
        $this->newGame(characters: [2 => VULTURE_SAM, 3 => PEDRO_RAMIREZ]);
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang] = $this->give(1, CARD_BANG, CARD_SALOON);
        [$missed, $duel] = $this->give(2, CARD_MISSED, CARD_DUEL);
        [$scope] = $this->inPlay(2, CARD_SCOPE);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->pass(2);
        if ($this->state() === 'reactBeer') {
            $this->pass(2);
        }
        $this->assertState('preEliminate', seat: 2);
        [$foreign] = $this->give(3, CARD_BANG);

        foreach ([[], [$missed, $duel], [$missed, $duel, $duel], [$missed, $duel, $foreign]] as $ids) {
            $this->assertRefusedUntouched(fn() => $this->actAs(2, 'actDiscardEliminate', ['cards' => implode(';', $ids)]));
        }
        if ($isOwnOrder) {
            $this->actAs(2, 'actDiscardEliminate', ['cards' => "$scope;$duel;$missed"]);
        } else {
            $this->actAs(2, 'actDefautDiscardExcess');
        }

        $this->assertNotSame('preEliminate', $this->state());
    }

    #[DataProvider('ordersOfTheLastDiscard')]
    public function testTheSheriffWhoKilledADeputyDiscardsEverything(bool $isOwnOrder): void
    {
        $this->newGame(5, roles: [2 => DEPUTY]);
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang, $beer] = $this->give(1, CARD_BANG, CARD_BEER);
        [$barrel] = $this->inPlay(1, CARD_BARREL);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->assertState('vicePenalty', seat: 1);
        [$foreign] = $this->give(3, CARD_BANG);

        foreach ([[], [$beer], [$beer, $beer], [$beer, $foreign]] as $ids) {
            $this->assertRefusedUntouched(fn() => $this->actAs(1, 'actDiscardVicePenalty', ['cards' => implode(';', $ids)]));
        }
        if ($isOwnOrder) {
            $this->actAs(1, 'actDiscardVicePenalty', ['cards' => "$barrel;$beer"]);
        } else {
            $this->actAs(1, 'actDefautDiscardVicePenalty');
        }

        $this->assertHand(1);
        $this->assertSame([], $this->cardsInPlay(1));
    }

    public static function ordersOfTheLastDiscard(): array
    {
        return ['their own order' => [true], 'the default order' => [false]];
    }

    // ── actDiscardCardsRanch ─────────────────────────────────────────────────

    #[DataProvider('amountsDiscardedForTheRanch')]
    public function testTheRanchSwapsCards(int $amount): void
    {
        $this->ranch();
        $hand = $this->hand(2);

        $this->actAs(2, 'actDiscardCardsRanch', ['cardIds' => implode(';', array_slice($hand, 0, $amount))]);

        $this->assertState('playCard', seat: 2);
        $this->assertCount(count($hand), $this->hand(2));
        $this->assertCount(count($hand) - $amount, array_intersect($hand, $this->hand(2)));
    }

    public static function amountsDiscardedForTheRanch(): array
    {
        return ['none' => [0], 'one' => [1], 'the whole hand' => [4]];
    }

    public function testTheRanchTakesOnlyTheirOwnHandCardsOnceEach(): void
    {
        $this->ranch();
        [$first] = $this->hand(2);
        [$inPlay] = $this->inPlay(2, CARD_SCOPE);
        [$foreign] = $this->give(3, CARD_BANG);

        foreach ([[$first, $first], [$inPlay], [$first, $foreign]] as $ids) {
            $this->assertRefusedUntouched(fn() => $this->actAs(2, 'actDiscardCardsRanch', ['cardIds' => implode(';', $ids)]));
        }
    }

    // ── actReactBloodBrothers ────────────────────────────────────────────────

    public function testALifePointGoesOnlyToAWoundedPlayer(): void
    {
        $this->bloodBrothers();

        foreach ([0, $this->playerId(2), $this->playerId(4), 9999] as $playerId) {
            $this->assertRefusedUntouched(fn() => $this->actAs(2, 'actReactBloodBrothers', ['playerId' => $playerId]));
        }
        $this->actAs(2, 'actReactBloodBrothers', ['playerId' => $this->playerId(3)]);

        $this->assertHp(2, 3);
        $this->assertHp(3, 3);
        $this->assertState('playCard', seat: 2);
    }

    public function testBloodBrothersCanBeSkipped(): void
    {
        $this->bloodBrothers();

        $this->pass(2);

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 2);
    }

    // ── actPassEndRussianRoulette ────────────────────────────────────────────

    public function testOnlyTheRussianRouletteIsPassedAsOne(): void
    {
        $this->attack(CARD_BANG);
        $this->give(2, CARD_MISSED);

        $this->assertRefusedUntouched(fn() => $this->actAs(2, 'actPassEndRussianRoulette'));
    }

    // ── actDraw ──────────────────────────────────────────────────────────────

    #[DataProvider('placesJesseJonesDrawsFrom')]
    public function testJesseJonesDraws(?int $seat): void
    {
        $this->newGame(characters: [1 => JESSE_JONES]);
        $this->assertState('drawCard', seat: 1);

        $this->draw(1, $seat === null ? LOCATION_DECK : $this->playerId($seat));

        $this->assertState('playCard', seat: 1);
    }

    public static function placesJesseJonesDrawsFrom(): array
    {
        return ['the deck' => [null], 'a hand' => [3]];
    }

    public function testJesseJonesDrawsOnlyWhereOffered(): void
    {
        $this->newGame(characters: [1 => JESSE_JONES]);
        $this->emptyHand(2);

        foreach ([$this->playerId(1), $this->playerId(2), 9999, LOCATION_DISCARD, LOCATION_HAND] as $selected) {
            $this->assertDrawRefused(1, $selected);
        }
    }

    #[DataProvider('pilesPedroRamirezDrawsFrom')]
    public function testPedroRamirezDraws(string $pile): void
    {
        $this->pedrosTurn();

        $this->draw(2, $pile);

        $this->assertState('playCard', seat: 2);
    }

    public static function pilesPedroRamirezDrawsFrom(): array
    {
        return ['the deck' => [LOCATION_DECK], 'the discard pile' => [LOCATION_DISCARD]];
    }

    public function testPedroRamirezDrawsFromNobodysHand(): void
    {
        $this->pedrosTurn();

        $this->assertDrawRefused(2, $this->playerId(1));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Seat 1, the Sheriff, may play cards; every hand is empty. */
    private function myTurn(int $character = VULTURE_SAM, ?int $event = null): void
    {
        $this->newGame(
            options: $event === null ? [] : [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY],
            characters: [1 => $character],
        );
        if ($event !== null) {
            $this->event($event);
        }
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
    }

    /**
     * Seat 1 has hit seat 2 with the one BANG! of the turn.
     *
     * @return list<int> the ids of that BANG! and of the cards that stay in the hand
     */
    private function spendTheBang(int ...$others): array
    {
        $ids = $this->give(1, CARD_BANG, ...[...$others, CARD_SCHOFIELD]);
        $this->play(1, $ids[0], target: 2);
        $this->assertState('playCard', seat: 1);

        return $ids;
    }

    /** Whatever the client would let them click. */
    private function playAtCard(int $id, int $target, int $targetCard): void
    {
        $this->actAs(1, 'actPlayCard', [
            'id' => $id, 'player' => $this->playerId($target), 'optionType' => 'inPlay', 'optionArg' => $targetCard,
        ]);
    }

    private function draw(int $seat, int|string $selected): void
    {
        $this->actAs($seat, 'actDraw', ['selected' => (string) $selected]);
    }

    private function pedrosTurn(): void
    {
        $this->newGame(characters: [2 => PEDRO_RAMIREZ]);
        $this->emptyHand(1);
        $this->endTurn(1);
        $this->assertState('drawCard', seat: 2);
    }

    /** Seat 2 has drawn for their turn, and the Ranch is open. */
    private function ranch(): void
    {
        $this->myTurn(event: CARD_RANCH);
        $this->give(2, CARD_MISSED, CARD_BEER);
        $this->endTurn(1);
        $this->assertState('ranch', seat: 2);
    }

    /** Seat 2 starts their turn with 4 life points; seat 3 is the only other wounded player. */
    private function bloodBrothers(): void
    {
        $this->myTurn(event: CARD_BLOOD_BROTHERS);
        $this->hp(3, 2);
        $this->endTurn(1);
        $this->assertState('bloodBrothers', seat: 2);
        $this->assertHp(2, 4);
    }

    /** @return list<int> */
    private function selection(): array
    {
        return $this->h->read(fn() => array_values(Cards::getSelection()->getIds()));
    }

    /** @param list<list<int>> $choices */
    private function assertSelectRefused(int $seat, array $choices): void
    {
        foreach ($choices as $ids) {
            $this->assertRefusedUntouched(fn() => $this->select($seat, ...$ids));
        }
    }

    private function assertRefusedUntouched(callable $action): void
    {
        $table = fn(): array => [
            $this->state(),
            $this->selection(),
            array_map($this->hand(...), range(1, 4)),
            array_map($this->cardsInPlay(...), range(1, 4)),
            array_map(fn(int $seat) => $this->player($seat, fn($player) => $player->getHp()), range(1, 4)),
        ];
        $before = $table();
        $this->assertRefused($action, VisibleSystemException::class);
        $this->assertSame($before, $table());
    }

    private function assertDrawRefused(int $seat, int|string $selected): void
    {
        $before = [$this->state(), array_map($this->hand(...), range(1, 4))];
        $this->assertRefused(fn() => $this->draw($seat, $selected), VisibleSystemException::class);
        $this->assertSame($before, [$this->state(), array_map($this->hand(...), range(1, 4))]);
    }

    private function assertAbilityRefused(int $seat, int ...$ids): void
    {
        $table = fn(): array => [$this->state(), array_map($this->hand(...), range(1, 4)), array_map($this->cardsInPlay(...), range(1, 4))];
        $before = $table();
        $this->assertRefused(fn() => $this->useAbility($seat, ...$ids), VisibleSystemException::class);
        $this->assertSame($before, $table());
    }

    /** @param class-string<\Throwable> $exception */
    private function assertPlayRefused(callable $play, string $exception = VisibleSystemException::class): void
    {
        $table = fn(): array => [$this->state(), array_map($this->hand(...), range(1, 4)), array_map($this->cardsInPlay(...), range(1, 4))];
        $before = $table();
        $this->assertRefused($play, $exception);
        $this->assertSame($before, $table());
    }

    /** Seat 1 plays the card at seat 2, who has no cards but those given afterwards. */
    private function attack(int $type, int $attacker = WILLY_THE_KID, int $target = VULTURE_SAM): void
    {
        $this->newGame(characters: [1 => $attacker, 2 => $target]);
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$card] = $this->give(1, $type, CARD_BEER);
        // Without anything to react with, the game passes for the player
        $this->give(2, CARD_SALOON);
        $this->play(1, $card, target: in_array($type, [CARD_GATLING, CARD_INDIANS], true) ? null : 2);
        $this->assertState('react', seat: 2);
        $this->emptyHand(2);
    }

    /** @return list<int> the ids of the cards in the hand of seat 2, who is at 0 life points */
    private function shootDown(int $character, int ...$hand): array
    {
        $this->newGame(characters: [2 => $character]);
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang] = $this->give(1, CARD_BANG, CARD_SALOON);
        $ids = $this->give(2, ...$hand);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->pass(2);
        $this->assertState('reactBeer', seat: 2);
        $this->assertHp(2, 0);

        return $ids;
    }

    private function assertReactionRefused(int ...$ids): void
    {
        $before = [$this->state(), $this->hand(2), $this->cardsInPlay(2)];
        $this->assertRefused(fn() => $this->react(2, ...$ids), VisibleSystemException::class);
        $this->assertSame($before, [$this->state(), $this->hand(2), $this->cardsInPlay(2)]);
    }
}
