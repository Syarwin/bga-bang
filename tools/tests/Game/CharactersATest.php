<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\Cards;
use Bga\GameFramework\VisibleSystemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Bart Cassidy, Black Jack, Calamity Janet, El Gringo, Jesse Jones, Jourdonnais, Kit Carlson and Lucky Duke, as their
 * cards describe them. Seat 1 is the Sheriff. Unless a test says otherwise, the character it is about sits in seat 2,
 * and the others have abilities that don't touch it.
 */
final class CharactersATest extends TestCase
{
    use PlaysTheGame;

    #[DataProvider('startingLifePoints')]
    public function testACharacterStartsWithTheLifePointsOnTheirCard(int $character, int $lifePoints): void
    {
        $this->table(second: $character);

        $this->assertHp(2, $lifePoints);
    }

    public static function startingLifePoints(): array
    {
        return [
            'Bart Cassidy' => [BART_CASSIDY, 4],
            'Black Jack' => [BLACK_JACK, 4],
            'Calamity Janet' => [CALAMITY_JANET, 4],
            'El Gringo' => [EL_GRINGO, 3],
            'Jesse Jones' => [JESSE_JONES, 4],
            'Jourdonnais' => [JOURDONNAIS, 4],
            'Kit Carlson' => [KIT_CARLSON, 4],
            'Lucky Duke' => [LUCKY_DUKE, 4],
        ];
    }

    // ── Bart Cassidy ─────────────────────────────────────────────────────────

    #[DataProvider('cardsThatHurt')]
    public function testBartCassidyDrawsACardForTheLifePointHeLoses(int $card): void
    {
        $this->table(second: BART_CASSIDY);
        [$id] = $this->give(1, $card);
        [$kept] = $this->give(2, CARD_BEER);
        [$top] = $this->stackDeck([CARD_JAIL]);

        $this->play(1, $id, target: $card === CARD_BANG || $card === CARD_DUEL ? 2 : null);
        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertEqualsCanonicalizing([$kept, $top], $this->hand(2));
        $this->assertState('playCard', seat: 1);
    }

    public static function cardsThatHurt(): array
    {
        return ['BANG!' => [CARD_BANG], 'Gatling' => [CARD_GATLING], 'Indians!' => [CARD_INDIANS], 'Duel' => [CARD_DUEL]];
    }

    public function testBartCassidyDrawsNothingForAShotHeMisses(): void
    {
        $this->table(second: BART_CASSIDY);
        [$bang] = $this->give(1, CARD_BANG);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->play(1, $bang, target: 2);

        $this->react(2, $missed);

        $this->assertHand(2);
    }

    public function testBartCassidyDrawsACardForEveryLifePointADynamiteTakes(): void
    {
        $this->table(second: BART_CASSIDY);
        $this->inPlay(2, CARD_DYNAMITE);
        $drawn = array_slice($this->stackDeck(['2S', CARD_BANG, CARD_BEER, CARD_JAIL, CARD_DUEL, CARD_PANIC]), 1);

        $this->endTurn(1);

        $this->assertHp(2, 1);
        $this->assertEqualsCanonicalizing($drawn, $this->hand(2));
        $this->assertLog('loses 3 life points');
    }

    public function testBartCassidyDrawsForALastLifePointThatABeerSaves(): void
    {
        $this->table(second: BART_CASSIDY);
        [$bang] = $this->give(1, CARD_BANG);
        [$beer] = $this->give(2, CARD_BEER);
        $this->hp(2, 1);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->play(1, $bang, target: 2);
        $this->pass(2);

        $this->react(2, $beer);

        $this->assertHp(2, 1);
        $this->assertSame([$top], $this->hand(2));
    }

    // ── Black Jack ───────────────────────────────────────────────────────────

    #[DataProvider('secondCards')]
    public function testBlackJackDrawsAThirdCardOnARedSecondOne(string $second, bool $isThirdDrawn): void
    {
        $this->table(second: BLACK_JACK);
        $top = $this->stackDeck([CARD_GATLING, $second, CARD_SALOON]);

        $this->endTurn(1);

        $this->assertEqualsCanonicalizing(array_slice($top, 0, $isThirdDrawn ? 3 : 2), $this->hand(2));
        $this->assertState('playCard', seat: 2);
    }

    public static function secondCards(): array
    {
        return ['Hearts' => ['QH', true], 'Diamonds' => ['8D', true], 'Spades' => ['8S', false], 'Clubs' => ['2C', false]];
    }

    public function testBlackJackShowsOnlyTheSecondCard(): void
    {
        $this->table(second: BLACK_JACK);
        [, $second] = $this->stackDeck([CARD_GATLING, 'QH', CARD_SALOON]);

        $this->endTurn(1);

        $this->assertSame([$second], $this->cardsShownToEverybody());
    }

    // ── Calamity Janet ───────────────────────────────────────────────────────

    public function testCalamityJanetShootsWithAMissed(): void
    {
        $this->table(first: CALAMITY_JANET);
        [$missed] = $this->give(1, CARD_MISSED);
        $this->give(2, CARD_BEER);

        $this->play(1, $missed, target: 2);
        $this->pass(2);

        $this->assertHp(2, 3);
        $this->assertContains($missed, $this->discardPile());
    }

    public function testCalamityJanetsMissedReachesOnlyAsFarAsABang(): void
    {
        $this->table(first: CALAMITY_JANET);
        [$missed] = $this->give(1, CARD_MISSED);

        $this->assertEqualsCanonicalizing([$this->playerId(2), $this->playerId(4)], $this->offeredTargets(1, $missed));
    }

    public function testAMissedPlayedAsABangIsTheBangOfTheTurn(): void
    {
        $this->table(first: CALAMITY_JANET);
        [$missed, $bang] = $this->give(1, CARD_MISSED, CARD_BANG);
        $this->give(2, CARD_BEER);
        $this->play(1, $missed, target: 2);
        $this->pass(2);

        $this->assertRefused(fn() => $this->play(1, $bang, target: 2), VisibleSystemException::class);
        $this->assertHp(2, 3);
    }

    #[DataProvider('answersToCalamityJanetsMissed')]
    public function testAMissedPlayedAsABangIsAnsweredLikeABang(int $answer): void
    {
        $this->table(first: CALAMITY_JANET);
        [$missed] = $this->give(1, CARD_MISSED);
        [$id] = $answer === CARD_BARREL ? $this->inPlay(2, $answer) : $this->give(2, $answer);
        $this->give(2, CARD_BEER);
        $this->play(1, $missed, target: 2);
        $this->stackDeck(['QH']);

        $this->react(2, $id);

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    public static function answersToCalamityJanetsMissed(): array
    {
        return ['Missed!' => [CARD_MISSED], 'Barrel' => [CARD_BARREL]];
    }

    #[DataProvider('shots')]
    public function testCalamityJanetMissesWithABang(int $card): void
    {
        $this->table(second: CALAMITY_JANET);
        [$id] = $this->give(1, $card);
        [$bang] = $this->give(2, CARD_BANG);
        $this->play(1, $id, target: $card === CARD_BANG ? 2 : null);

        $this->react(2, $bang);

        $this->assertHp(2, 4);
        $this->assertContains($bang, $this->discardPile());
    }

    public static function shots(): array
    {
        return ['BANG!' => [CARD_BANG], 'Gatling' => [CARD_GATLING]];
    }

    public function testCalamityJanetAnswersSlabTheKillerWithABangAndAMissed(): void
    {
        $this->table(first: SLAB_THE_KILLER, second: CALAMITY_JANET);
        [$shot] = $this->give(1, CARD_BANG);
        $answers = $this->give(2, CARD_BANG, CARD_MISSED);
        $this->play(1, $shot, target: 2);

        $this->react(2, ...$answers);

        $this->assertHp(2, 4);
        $this->assertHand(2);
    }

    #[DataProvider('cardsAnsweredWithABang')]
    public function testCalamityJanetAnswersWithAMissedWhereABangIsAsked(int $card): void
    {
        $this->table(second: CALAMITY_JANET);
        [$id] = $this->give(1, $card, CARD_BANG);
        [$missed] = $this->give(2, CARD_MISSED);
        $this->play(1, $id, target: $card === CARD_DUEL ? 2 : null);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
        $this->assertContains($missed, $this->discardPile());
    }

    public static function cardsAnsweredWithABang(): array
    {
        return ['Duel' => [CARD_DUEL], 'Indians!' => [CARD_INDIANS]];
    }

    // ── El Gringo ────────────────────────────────────────────────────────────

    #[DataProvider('cardsThatHurt')]
    public function testElGringoTakesACardFromWhoeverTookHisLifePoint(int $card): void
    {
        $this->table(second: EL_GRINGO);
        [$id, $first, $second] = $this->give(1, $card, CARD_BEER, CARD_SALOON);
        [$kept] = $this->give(2, CARD_STAGECOACH);
        $before = $this->hand(1);
        $this->play(1, $id, target: $card === CARD_BANG || $card === CARD_DUEL ? 2 : null);

        $this->pass(2);

        $this->assertHp(2, 2);
        $taken = array_values(array_diff($this->hand(2), [$kept]));
        $this->assertCount(1, $taken);
        $this->assertContains($taken[0], $before);
        $this->assertNotContains($taken[0], $this->hand(1));
        $this->assertCount(count($before) - 2, $this->hand(1));
    }

    public function testElGringoTakesNothingFromAnEmptyHand(): void
    {
        $this->table(second: EL_GRINGO);
        $this->emptyHand(1);
        [$bang] = $this->give(1, CARD_BANG);
        [$kept] = $this->give(2, CARD_STAGECOACH);
        $drawn = $this->stackDeck([CARD_JAIL, CARD_DUEL]);
        $this->play(1, $bang, target: 2);

        $this->pass(2);

        // With nothing left to play the Sheriff's turn is over at once, and El Gringo has drawn for his own
        $this->assertHp(2, 2);
        $this->assertEqualsCanonicalizing([$kept, ...$drawn], $this->hand(2));
    }

    public function testElGringoTakesNothingForADynamite(): void
    {
        $this->table(second: EL_GRINGO);
        $this->hp(2, 3);
        $this->inPlay(2, CARD_DYNAMITE);
        $beers = $this->give(2, CARD_BEER);
        $hand = $this->hand(1);
        $drawn = array_slice($this->stackDeck(['2S', CARD_BANG, CARD_JAIL]), 1);

        $this->endTurn(1);
        $this->react(2, ...$beers);

        $this->assertSame($hand, $this->hand(1));
        $this->assertEqualsCanonicalizing($drawn, $this->hand(2));
    }

    // ── Jesse Jones ──────────────────────────────────────────────────────────

    public function testJesseJonesDrawsFromAHandAtAnyDistanceThenFromTheDeck(): void
    {
        $this->table(second: JESSE_JONES);
        [$theirs] = $this->give(4, CARD_BEER);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->endTurn(1);
        $this->assertState('drawCard', seat: 2);

        $this->actAs(2, 'actDraw', ['selected' => (string) $this->playerId(4)]);

        $this->assertEqualsCanonicalizing([$theirs, $top], $this->hand(2));
        $this->assertHand(4);
        $this->assertState('playCard', seat: 2);
    }

    public function testJesseJonesDrawsBothCardsFromTheDeck(): void
    {
        $this->table(second: JESSE_JONES);
        [$theirs] = $this->give(1, CARD_BEER);
        $top = $this->stackDeck([CARD_JAIL, CARD_DUEL]);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => LOCATION_DECK]);

        $this->assertEqualsCanonicalizing($top, $this->hand(2));
        $this->assertContains($theirs, $this->hand(1));
    }

    // ── Jourdonnais ──────────────────────────────────────────────────────────

    #[DataProvider('shots')]
    public function testJourdonnaisOnHeartsCancelsAShot(int $card): void
    {
        $this->shootAtJourdonnais($card);
        [$flipped] = $this->stackDeck(['QH']);

        $this->useAbility(2);

        $this->assertHp(2, 4);
        $this->assertContains($flipped, $this->discardPile());
        $this->assertState('playCard', seat: 1);
    }

    public function testJourdonnaisOnAnotherSuitStillAnswersWithAMissed(): void
    {
        [$missed] = $this->shootAtJourdonnais(CARD_BANG, CARD_MISSED);
        $this->stackDeck(['8S']);
        $this->useAbility(2);
        $this->assertState('react', seat: 2);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
    }

    #[DataProvider('ordersOfTheTwoDraws')]
    public function testJourdonnaisWithABarrelHasTwoChances(bool $isBarrelFirst): void
    {
        $this->shootAtJourdonnais(CARD_BANG);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->stackDeck(['8S', 'QH']);
        $draws = [fn() => $this->react(2, $barrel), fn() => $this->useAbility(2)];
        if (!$isBarrelFirst) {
            $draws = array_reverse($draws);
        }

        $draws[0]();
        $this->assertState('react', seat: 2);
        $draws[1]();

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    public static function ordersOfTheTwoDraws(): array
    {
        return ['Barrel first' => [true], 'ability first' => [false]];
    }

    public function testJourdonnaisWithABarrelNeedsNoMissedAgainstSlabTheKiller(): void
    {
        $this->shootAtJourdonnais(CARD_BANG, CARD_BEER, SLAB_THE_KILLER);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->stackDeck(['QH', 'KH']);

        $this->react(2, $barrel);
        $this->assertState('react', seat: 2);
        $this->useAbility(2);

        $this->assertHp(2, 4);
        $this->assertState('playCard', seat: 1);
    }

    public function testJourdonnaisDrawsAgainAgainstTheNextShot(): void
    {
        $this->table(second: JOURDONNAIS);
        $this->inPlay(1, CARD_VOLCANIC);
        $shots = $this->give(1, CARD_BANG, CARD_BANG);
        $this->stackDeck(['QH', 'KH']);

        foreach ($shots as $shot) {
            $this->play(1, $shot, target: 2);
            $this->useAbility(2);
        }

        $this->assertHp(2, 4);
    }

    // ── Kit Carlson ──────────────────────────────────────────────────────────

    public function testKitCarlsonKeepsTwoOfTheTopThreeCardsAndPutsTheOtherBack(): void
    {
        $this->table(second: KIT_CARLSON);
        [$first, $second, $third] = $this->stackDeck([CARD_GATLING, CARD_SALOON, CARD_STAGECOACH]);
        $this->endTurn(1);
        $this->assertState('selectCard', seat: 2);
        $this->assertEqualsCanonicalizing([$first, $second, $third], $this->selection());

        $this->select(2, $first, $third);

        $this->assertEqualsCanonicalizing([$first, $third], $this->hand(2));
        $this->assertState('playCard', seat: 2);
        $this->endTurn(2);
        $this->assertContains($second, $this->hand(3));
    }

    // ── Lucky Duke ───────────────────────────────────────────────────────────

    #[DataProvider('luckyBarrels')]
    public function testLuckyDukeChoosesTheCardHisBarrelDraws(int $chosen, int $lifePoints): void
    {
        $this->table(second: LUCKY_DUKE);
        [$bang] = $this->give(1, CARD_BANG);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_BEER);
        $this->play(1, $bang, target: 2);
        $flipped = $this->stackDeck(['8S', 'QH']);
        $this->react(2, $barrel);
        $this->assertState('selectCard', seat: 2);

        $this->select(2, $flipped[$chosen]);
        if ($this->state() === 'react') {
            $this->pass(2);
        }

        $this->assertHp(2, $lifePoints);
        $this->assertSame([], array_diff($flipped, $this->discardPile()));
        $this->assertState('playCard', seat: 1);
    }

    public static function luckyBarrels(): array
    {
        return ['the Heart' => [1, 4], 'the other one' => [0, 3]];
    }

    /** BGA report 236007: the client has drawn the second card flipped over the first */
    public function testTheCardLuckyDukeChoosesIsMovedToTheTopOfTheDiscardPile(): void
    {
        $this->table(second: LUCKY_DUKE);
        [$bang] = $this->give(1, CARD_BANG);
        [$barrel] = $this->inPlay(2, CARD_BARREL);
        $this->give(2, CARD_BEER);
        $this->play(1, $bang, target: 2);
        [$first] = $this->stackDeck(['8S', 'QH']);
        $this->react(2, $barrel);

        $this->select(2, $first);

        $lost = array_filter($this->sent, fn(array $notification) => $notification['type'] === 'cardLost');
        $moved = array_map(fn(array $notification) => $notification['args']['card']->jsonSerialize()['id'], $lost);
        $this->assertSame([$first], array_values($moved));
        $this->assertSame($first, $this->h->read(fn() => Cards::getTopOf(LOCATION_DISCARD)->getId()));
    }

    public function testLuckyDukeChoosesTheHeartThatOpensHisJail(): void
    {
        $this->table(second: LUCKY_DUKE);
        $this->inPlay(2, CARD_JAIL);
        $flipped = $this->stackDeck(['8S', 'QH']);
        $this->endTurn(1);
        $this->assertState('selectCard', seat: 2);

        $this->select(2, $flipped[1]);

        $this->assertState('playCard', seat: 2);
        $this->assertSame([], $this->cardsInPlay(2));
        $this->assertSame([], array_diff($flipped, $this->discardPile()));
    }

    public function testLuckyDukeChoosesTheCardThatPassesHisDynamiteOn(): void
    {
        $this->table(second: LUCKY_DUKE);
        [$dynamite] = $this->inPlay(2, CARD_DYNAMITE);
        $flipped = $this->stackDeck(['2S', '2C']);
        $this->endTurn(1);

        $this->select(2, $flipped[1]);

        $this->assertHp(2, 4);
        $this->assertSame([$dynamite], $this->cardsInPlay(3));
        $this->assertSame([], array_diff($flipped, $this->discardPile()));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(int $first = VULTURE_SAM, int $second = WILLY_THE_KID): void
    {
        $this->newGame(characters: [1 => $first, 2 => $second, 3 => SID_KETCHUM, 4 => ROSE_DOOLAN]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
    }

    /** @return list<int> the cards in the hand of seat 2, who is being shot at by seat 1 */
    private function shootAtJourdonnais(int $shot, int $held = CARD_BEER, int $shooter = VULTURE_SAM): array
    {
        $this->table($shooter, JOURDONNAIS);
        [$id] = $this->give(1, $shot);
        $cards = $this->give(2, $held);
        $this->play(1, $id, target: $shot === CARD_BANG ? 2 : null);
        $this->assertState('react', seat: 2);

        return $cards;
    }
}
