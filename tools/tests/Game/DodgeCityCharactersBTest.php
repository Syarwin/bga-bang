<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\UserException;
use Bga\Games\Bang\Core\Globals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * José Delgado, Chuck Wengam and Doc Holyday (DC p.5 and the Dodge City FAQ). They are at seat 1, the Sheriff, unless a
 * test says otherwise; seats 2 and 3 are Outlaws, seat 4 the Renegade.
 */
final class DodgeCityCharactersBTest extends TestCase
{
    use PlaysTheGame;

    private const HIGH_NOON_WITH_GHOSTS = [
        OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY,
        OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN,
    ];

    #[DataProvider('characters')]
    public function testACharacterStartsWithTheLifePointsOnTheirCard(int $character): void
    {
        $this->table(WILLY_THE_KID, second: $character);

        $this->assertHp(2, 4);
    }

    #[DataProvider('characters')]
    public function testHangoverTakesTheAbilityAway(int $character): void
    {
        $this->table($character, CARD_HANGOVER);
        $cards = $this->give(1, CARD_SCOPE, CARD_MUSTANG);

        $this->assertAbilityRefused($cards, 2);
        $this->assertAbilityRefused([$cards[0]]);
        $this->assertAbilityRefused([]);
    }

    #[DataProvider('characters')]
    public function testTheAbilityIsForTheirOwnTurn(int $character): void
    {
        $this->table(WILLY_THE_KID, second: $character);
        [$bang] = $this->give(1, CARD_BANG);
        $this->give(2, CARD_SCOPE, CARD_MUSTANG, CARD_MISSED);
        $this->play(1, $bang, target: 2);

        $this->assertState('react', seat: 2);
        $this->assertNull($this->player(2, fn($player) => $player->getDefensiveOptions())['character']);
    }

    public static function characters(): array
    {
        return ['José Delgado' => [JOSE_DELGADO], 'Chuck Wengam' => [CHUCK_WENGAM], 'Doc Holyday' => [DOC_HOLYDAY]];
    }

    // ── José Delgado ─────────────────────────────────────────────────────────

    #[DataProvider('blueCards')]
    public function testJoseDiscardsABlueCardToDrawTwo(int $blue): void
    {
        $this->table(JOSE_DELGADO);
        [$id] = $this->give(1, $blue);
        $drawn = $this->stackDeck([CARD_SALOON, CARD_DUEL]);

        $this->ability([$id]);

        $this->assertState('playCard', seat: 1);
        $this->assertHand(1, CARD_MISSED, CARD_SALOON, CARD_DUEL);
        $this->assertSame([], array_diff($drawn, $this->hand(1)));
        $this->assertContains($id, $this->discardPile());
        $this->assertLog('Player1 draws 2 cards from the deck (José Delgado ability)');
    }

    public static function blueCards(): array
    {
        return [
            'Scope' => [CARD_SCOPE], 'Winchester' => [CARD_WINCHESTER], 'Jail' => [CARD_JAIL], 'Dynamite' => [CARD_DYNAMITE],
            'Hideout' => [CARD_HIDEOUT],
        ];
    }

    public function testJoseDiscardsOneBlueCardOfHisHandAndNothingElse(): void
    {
        $this->table(JOSE_DELGADO);
        [$scope, $barrel, $brown, $green] = $this->give(1, CARD_SCOPE, CARD_BARREL, CARD_BANG, CARD_SOMBRERO);
        [$inPlay] = $this->inPlay(1, CARD_MUSTANG);
        [$foreign] = $this->give(2, CARD_JAIL);

        foreach ([[], [$scope, $barrel], [$scope, $scope], [$brown], [$green], [$inPlay], [$foreign]] as $ids) {
            $this->assertAbilityRefused($ids);
        }
    }

    public function testJoseIsNotOfferedHisAbilityWithoutABlueCard(): void
    {
        $this->table(JOSE_DELGADO);
        $this->give(1, CARD_SOMBRERO);

        $this->assertNull($this->offered()['character']);
    }

    public function testJoseUsesHisAbilityTwicePerTurn(): void
    {
        $this->table(JOSE_DELGADO);
        [$first, $second, $third] = $this->give(1, CARD_SCOPE, CARD_BARREL, CARD_MUSTANG);
        $this->stackDeck([CARD_BANG, CARD_BANG, CARD_BANG, CARD_BANG]);

        $this->ability([$first]);
        $this->ability([$second]);

        $this->assertAbilityRefused([$third]);
        $this->emptyHand(1);
        foreach (range(1, 4) as $seat) {
            $this->endTurn($seat);
            $this->emptyHand($seat);
        }
        $this->assertState('playCard', seat: 1);
        [$scope] = $this->give(1, CARD_SCOPE);
        $this->ability([$scope]);
        $this->assertCount(2 + 2, $this->hand(1));
    }

    public function testAVendettaGivesJoseTwoMoreUses(): void
    {
        $this->table(JOSE_DELGADO, CARD_VENDETTA);
        $this->stackDeck([CARD_BANG, CARD_BANG, CARD_BANG, CARD_BANG]);
        foreach ($this->give(1, CARD_SCOPE, CARD_BARREL) as $id) {
            $this->ability([$id]);
        }
        $this->emptyHand(1);
        $this->stackDeck(['6H', CARD_BANG, CARD_BANG]);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 1);

        [$scope] = $this->give(1, CARD_SCOPE);
        $this->ability([$scope]);

        $this->assertNotContains($scope, $this->hand(1));
    }

    public function testJoseMayDiscardHisLastCard(): void
    {
        $this->table(JOSE_DELGADO);
        $this->emptyHand(1);
        [$scope] = $this->give(1, CARD_SCOPE);

        $this->ability([$scope]);

        $this->assertState('playCard', seat: 1);
        $this->assertCount(2, $this->hand(1));
    }

    /** The mine is for phases 1 and 3 */
    public function testJoseDrawsFromTheDeckDuringAbandonedMine(): void
    {
        $this->table(JOSE_DELGADO, CARD_ABANDONED_MINE);
        [$scope] = $this->give(1, CARD_SCOPE);
        $this->stackDeck([CARD_SALOON, CARD_DUEL]);

        $this->ability([$scope]);

        $this->assertHand(1, CARD_MISSED, CARD_SALOON, CARD_DUEL);
    }

    public function testDiscardingTheHighlightedCardFreesJoseFromIt(): void
    {
        $scope = $this->lawOfTheWest(JOSE_DELGADO, CARD_SCOPE);
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);

        $this->ability([$scope], seat: 2);

        $this->assertSame([0, false], $this->h->read(fn() => [Globals::getMustPlayCardId(), Globals::getIsMustPlayCard()]));
    }

    // ── Chuck Wengam ─────────────────────────────────────────────────────────

    public function testChuckLosesLifePointsToDrawCardsButNeverTheLastOne(): void
    {
        $this->table(CHUCK_WENGAM);
        $this->hp(1, 3);

        $this->ability([]);
        $this->assertLog('Player1 loses a life point');
        $this->assertLog('Player1 draws 2 cards from the deck (Chuck Wengam ability)');
        $this->ability([]);

        $this->assertHp(1, 1);
        $this->assertCount(1 + 4, $this->hand(1));
        $this->assertAbilityRefused([]);
    }

    public function testChucksTurnGoesOnWithAnEmptyHandWhileHeCanDraw(): void
    {
        $this->table(CHUCK_WENGAM);
        $this->emptyHand(1);
        [$beer] = $this->give(1, CARD_BEER);
        $this->hp(1, 2);

        $this->play(1, $beer);

        $this->assertState('playCard', seat: 1);
        $this->ability([]);
        $this->assertHp(1, 2);
        $this->assertCount(2, $this->hand(1));
    }

    public function testChuckMayEndHisTurnWithAnEmptyHand(): void
    {
        $this->table(CHUCK_WENGAM);
        $this->emptyHand(1);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
    }

    public function testChucksTurnEndsWithHisLastCardWhenHeHasOneLifePoint(): void
    {
        $this->table(CHUCK_WENGAM);
        $this->emptyHand(1);
        [$scope] = $this->give(1, CARD_SCOPE);
        $this->hp(1, 1);

        $this->play(1, $scope);

        $this->assertState('playCard', seat: 2);
    }

    /** FAQ Q16 */
    public function testAGhostOfChuckNeedsALifePointAndMayLoseIt(): void
    {
        $this->table(WILLY_THE_KID, second: CHUCK_WENGAM, options: self::HIGH_NOON_WITH_GHOSTS);
        [$bang] = $this->give(1, CARD_BANG);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->event(CARD_GHOST_TOWN);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 0);
        $this->assertAbilityRefused([], seat: 2);
        [$canteen] = $this->inPlay(2, CARD_CANTEEN);
        $this->play(2, $canteen);
        $held = count($this->hand(2));

        $this->ability([], seat: 2);

        $this->assertState('playCard', seat: 2);
        $this->assertHp(2, 0);
        $this->assertCount($held + 2, $this->hand(2));
        $this->assertAbilityRefused([], seat: 2);
    }

    /** "If he can, he must play it during his phase 2": the cards drawn are what a Whisky needs */
    public function testChuckMustPlayAHighlightedCardHisDrawMakesPlayable(): void
    {
        $whisky = $this->lawOfTheWest(CHUCK_WENGAM, CARD_WHISKY);
        $this->play(2, array_values(array_diff($this->hand(2), [$whisky]))[0]);
        $this->assertSame([$whisky], $this->hand(2));

        $this->ability([], seat: 2);

        $this->assertState('playCard', seat: 2);
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
    }

    // ── Doc Holyday ──────────────────────────────────────────────────────────

    public function testDocShootsForTwoCards(): void
    {
        $this->table(DOC_HOLYDAY);
        $cards = $this->give(1, CARD_BEER, CARD_SCOPE);

        $this->ability($cards, 2);

        $this->assertHp(2, 3);
        $this->assertState('playCard', seat: 1);
        $this->assertHand(1, CARD_MISSED);
        $this->assertSame([], array_diff($cards, $this->discardPile()));
        $this->assertLog('Player1 uses the ability of Doc Holyday to shoot at Player2');
    }

    public function testDocDiscardsExactlyTwoCardsOfHisHand(): void
    {
        $this->table(DOC_HOLYDAY);
        [$first, $second, $third] = $this->give(1, CARD_BEER, CARD_SCOPE, CARD_BANG);
        [$inPlay] = $this->inPlay(1, CARD_MUSTANG);
        [$foreign] = $this->give(2, CARD_JAIL);

        foreach ([[], [$first], [$first, $first], [$first, $second, $third], [$first, $inPlay], [$first, $foreign]] as $ids) {
            $this->assertAbilityRefused($ids, 2);
        }
    }

    public function testDocShootsAtSomebodyElseInRangeOfHisWeapon(): void
    {
        $this->table(DOC_HOLYDAY);
        $cards = $this->give(1, CARD_BEER, CARD_SALOON);

        foreach ([null, 1, 3] as $target) {
            $this->assertAbilityRefused($cards, $target);
        }
        $this->inPlay(1, CARD_SCHOFIELD);
        $this->ability($cards, 3);

        $this->assertHp(3, 3);
    }

    public function testDocCannotShootAtTheDead(): void
    {
        $this->table(DOC_HOLYDAY);
        $cards = $this->give(1, CARD_BEER, CARD_SALOON);
        $this->eliminate(2);

        $this->assertAbilityRefused($cards, 2);
    }

    public function testDocIsNotOfferedHisAbilityWithNobodyInRange(): void
    {
        $this->table(DOC_HOLYDAY);
        $this->give(1, CARD_BEER);
        $this->inPlay(2, CARD_MUSTANG);
        $this->inPlay(4, CARD_HIDEOUT);

        $this->assertNull($this->offered()['character']);
    }

    public function testDocUsesHisAbilityOncePerTurnBesideABang(): void
    {
        $this->table(DOC_HOLYDAY);
        [$bang, $second, $beer, $saloon, $duel, $jail] = $this->give(1, CARD_BANG, CARD_BANG, CARD_BEER, CARD_SALOON, CARD_DUEL, CARD_JAIL);

        $this->ability([$beer, $saloon], 2);
        $this->play(1, $bang, target: 2);

        $this->assertHp(2, 2);
        $this->assertNotOffered(1, $second);
        $this->assertAbilityRefused([$duel, $jail], 2);
    }

    #[DataProvider('answersToDoc')]
    public function testDocsShotIsAnsweredLikeABang(int $answer, bool $inPlay): void
    {
        $this->table(DOC_HOLYDAY);
        [$id] = $inPlay ? $this->inPlay(2, $answer) : $this->give(2, $answer);
        $this->stackDeck(['QH', CARD_BEER]);

        $this->ability($this->give(1, CARD_INDIANS, CARD_DUEL), 2);
        $this->assertState('react', seat: 2);
        $this->react(2, $id);

        $this->assertState('playCard', seat: 1);
        $this->assertHp(2, 4);
    }

    public static function answersToDoc(): array
    {
        return [
            'Missed!' => [CARD_MISSED, false], 'Dodge' => [CARD_DODGE, false],
            'Sombrero' => [CARD_SOMBRERO, true], 'Barrel, a Heart' => [CARD_BARREL, true],
        ];
    }

    public function testJourdonnaisDrawsAgainstDocsShot(): void
    {
        $this->table(DOC_HOLYDAY, second: JOURDONNAIS);
        $this->give(2, CARD_BEER);
        $this->stackDeck(['QH']);

        $this->ability($this->give(1, CARD_SCOPE, CARD_DUEL), 2);
        $this->ability([], seat: 2);

        $this->assertState('playCard', seat: 1);
        $this->assertHp(2, 4);
    }

    /** The Sermon is about BANG! cards */
    public function testDocShootsDuringTheSermon(): void
    {
        $this->table(DOC_HOLYDAY, CARD_SERMON);

        $this->ability($this->give(1, CARD_BANG, CARD_BANG), 2);

        $this->assertHp(2, 3);
    }

    /** [H23] */
    public function testElGringoTakesACardFromDoc(): void
    {
        $this->table(DOC_HOLYDAY, second: EL_GRINGO);

        [$beer, $saloon] = $this->give(1, CARD_BEER, CARD_SALOON, CARD_DUEL);

        $this->ability([$beer, $saloon], 2);

        $this->assertHp(2, 2);
        $this->assertCount(1, $this->hand(1));
        $this->assertCount(1, $this->hand(2));
        $this->assertLog('(El Gringo ability)');
    }

    public function testDocIsPaidForAnOutlawHeShoots(): void
    {
        $this->table(DOC_HOLYDAY);
        $this->hp(2, 1);

        $this->ability($this->give(1, CARD_BEER, CARD_SALOON), 2);

        $this->assertTrue($this->player(2, fn($player) => $player->isEliminated()));
        $this->assertCount(1 + 3, $this->hand(1));
    }

    /** DC p.5: against Apache Kid one of the two must not be a Diamond, so that one stands for the shot */
    #[DataProvider('pairsOfCards')]
    public function testTheShotHasTheSuitThatCountsAgainstApacheKid(array $cards, string $suit): void
    {
        $this->table(DOC_HOLYDAY);
        $this->give(2, CARD_MISSED);

        $this->ability($this->give(1, ...$cards), 2);

        $this->assertSame($suit, $this->h->read(fn() => Globals::getStackCtx()['src']['color']));
    }

    public static function pairsOfCards(): array
    {
        return [
            'a Diamond first' => [['9D', '9C'], 'C'], 'a Diamond second' => [['9C', '9D'], 'C'], 'two Diamonds' => [['9D', '10D'], 'D'],
        ];
    }

    public function testDocMayDiscardTheHighlightedCard(): void
    {
        $scope = $this->lawOfTheWest(DOC_HOLYDAY, CARD_SCOPE);
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);

        $this->ability($this->hand(2), 3, seat: 2);

        $this->assertContains($scope, $this->discardPile());
        $this->assertHp(3, 3);
        // Nothing is left to play
        $this->assertState('playCard', seat: 3);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(int $first, ?int $event = null, int $second = WILLY_THE_KID, array $options = []): void
    {
        if ($event !== null) {
            $options += [OPTION_EXPANSIONS => $event < CARD_RANCH ? OPTION_HIGH_NOON_ONLY : OPTION_FISTFUL_OF_CARDS_ONLY];
        }
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options, characters: [
            1 => $first, 2 => $second, 3 => LUCKY_DUKE, 4 => CALAMITY_JANET,
        ]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
        if ($event !== null) {
            $this->event($event);
        }
    }

    /** Seat 2 has drawn a Saloon and then the card asked for. Returns its id */
    private function lawOfTheWest(int $second, int $highlighted): int
    {
        $this->table(VULTURE_SAM, CARD_LAW_OF_THE_WEST, $second);
        [, $id] = $this->stackDeck([CARD_SALOON, $highlighted]);
        $this->endTurn(1);
        $this->assertState('playCard', seat: 2);

        return $id;
    }

    /** What the client is offered besides the cards to play */
    private function offered(int $seat = 1): array
    {
        return $this->player($seat, fn($player) => $player->getHandOptions());
    }

    private function ability(array $cards, ?int $target = null, int $seat = 1): void
    {
        $this->actAs($seat, 'actUseAbility', array_filter([
            'cards' => implode(';', $cards),
            'player' => $target === null ? null : $this->playerId($target),
        ], fn($value) => $value !== null));
    }

    private function assertAbilityRefused(array $cards, ?int $target = null, int $seat = 1): void
    {
        $table = fn(): array => [
            $this->state(),
            array_map($this->hand(...), range(1, 4)),
            array_map(fn(int $s) => $this->player($s, fn($player) => $player->getHp()), range(1, 4)),
        ];
        $before = $table();
        $this->assertRefused(fn() => $this->ability($cards, $target, $seat), \Bga\GameFramework\VisibleSystemException::class);
        $this->assertSame($before, $table());
    }
}
