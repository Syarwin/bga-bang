<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\VisibleSystemException;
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

    // ── Helpers ──────────────────────────────────────────────────────────────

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
