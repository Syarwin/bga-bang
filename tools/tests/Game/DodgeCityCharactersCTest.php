<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\UserException;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pat Brennan, Belle Star and Apache Kid (DC p.5 and the Dodge City FAQ). Seat 1 is the Sheriff, seats 2 and 3 are Outlaws,
 * seat 4 the Renegade.
 */
final class DodgeCityCharactersCTest extends TestCase
{
    use PlaysTheGame;

    private const HIGH_NOON_WITH_GHOSTS = [
        OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY,
        OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN,
    ];

    #[DataProvider('characters')]
    public function testACharacterStartsWithTheLifePointsOnTheirCard(int $character, int $lifePoints): void
    {
        $this->table([2 => $character]);

        $this->assertHp(2, $lifePoints);
    }

    public static function characters(): array
    {
        return ['Pat Brennan' => [PAT_BRENNAN, 4], 'Belle Star' => [BELLE_STAR, 4], 'Apache Kid' => [APACHE_KID, 3]];
    }

    // ── Pat Brennan ──────────────────────────────────────────────────────────

    #[DataProvider('cardsForPat')]
    public function testPatTakesOneCardInPlayInsteadOfDrawing(int $card, int $owner): void
    {
        $this->table([2 => PAT_BRENNAN]);
        [$id] = $this->inPlay($owner, $card);
        $this->endTurn(1);
        $this->assertState('drawCard', seat: 2);

        $this->draw(2, "card{$id}");

        $this->assertState('playCard', seat: 2);
        $this->assertSame([$id], $this->hand(2));
        $this->assertSame([], $this->cardsInPlay($owner));
    }

    public static function cardsForPat(): array
    {
        return [
            'a blue card' => [CARD_MUSTANG, 3],
            'a weapon' => [CARD_WINCHESTER, 1],
            'a green card' => [CARD_SOMBRERO, 4],
            'a Jail' => [CARD_JAIL, 3],
            'his own card [H6]' => [CARD_BARREL, 2],
        ];
    }

    public function testPatMayDrawTheUsualTwoCards(): void
    {
        $this->table([2 => PAT_BRENNAN]);
        [$mustang] = $this->inPlay(3, CARD_MUSTANG);
        $drawn = $this->stackDeck([CARD_SALOON, CARD_DUEL]);
        $this->endTurn(1);

        $this->draw(2, LOCATION_DECK);

        $this->assertEqualsCanonicalizing($drawn, $this->hand(2));
        $this->assertSame([$mustang], $this->cardsInPlay(3));
        $this->assertNoLog('ability)');
    }

    public function testPatIsNotAskedWithNoCardInPlay(): void
    {
        $this->table([2 => PAT_BRENNAN]);
        $drawn = $this->stackDeck([CARD_SALOON, CARD_DUEL]);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertEqualsCanonicalizing($drawn, $this->hand(2));
    }

    public function testPatIsRefusedACardThatIsNotInPlay(): void
    {
        $this->table([2 => PAT_BRENNAN]);
        [$inHand] = $this->give(3, CARD_MUSTANG);
        [$sombrero] = $this->inPlay(3, CARD_SOMBRERO);
        $this->endTurn(1);

        foreach (["card{$inHand}", (string) $sombrero, (string) $this->playerId(3), 'card', LOCATION_DISCARD] as $selected) {
            $this->assertRefused(fn() => $this->draw(2, $selected), VisibleSystemException::class);
        }
        $this->assertState('drawCard', seat: 2);
    }

    public function testTheLogNamesTheCardPatTookAndHisAbility(): void
    {
        $this->table([2 => PAT_BRENNAN]);
        [$id] = $this->inPlay(3, CARD_MUSTANG);
        $this->endTurn(1);

        $this->draw(2, "card{$id}");

        $this->assertLog('You stole Mustang from Player3 (Pat Brennan ability)');
        $this->assertLog('Player2 stole your Mustang (Pat Brennan ability)');
        $this->assertLog('Player2 stole Mustang from Player3 (Pat Brennan ability)');
        $this->assertContains('updateDistances', array_column($this->sent, 'type'));
    }

    public function testPatIsToldOnceAboutHisOwnCard(): void
    {
        $this->table([2 => PAT_BRENNAN]);
        [$id] = $this->inPlay(2, CARD_MUSTANG);
        $this->endTurn(1);

        $this->draw(2, "card{$id}");

        $told = array_filter($this->sent, fn(array $n) => $n['type'] === 'cardsGained' && $n['player'] === $this->playerId(2));
        $this->assertCount(1, $told);
    }

    #[DataProvider('eventsOfPhaseOne')]
    public function testPatDuringAnEventOfPhaseOne(int $event, int $fromDeck, int $besideTheCard): void
    {
        foreach ([$fromDeck => false, $besideTheCard + 1 => true] as $expected => $isCardTaken) {
            $this->table([2 => PAT_BRENNAN], $event);
            [$id] = $this->inPlay(3, CARD_MUSTANG);
            $this->discard(CARD_SALOON, CARD_DUEL, CARD_PANIC);
            $this->endTurn(1);

            $pile = $event === CARD_ABANDONED_MINE ? LOCATION_DISCARD : LOCATION_DECK;
            $this->draw(2, $isCardTaken ? "card{$id}" : $pile);

            $this->assertCount($expected, $this->hand(2));
            $this->h->dropTable();
        }
    }

    public static function eventsOfPhaseOne(): array
    {
        return [
            'Thirst' => [CARD_THIRST, 1, 0],
            'Train Arrival' => [CARD_TRAIN_ARRIVAL, 3, 1],
            'Abandoned Mine' => [CARD_ABANDONED_MINE, 2, 0],
        ];
    }

    public function testPatDrawsLikeAnybodyDuringHangover(): void
    {
        $this->table([2 => PAT_BRENNAN], CARD_HANGOVER);
        $this->inPlay(3, CARD_MUSTANG);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertCount(2, $this->hand(2));
    }

    #[DataProvider('ghostsDraws')]
    public function testAGhostOfPat(bool $isCardTaken, int $expected): void
    {
        $this->table([2 => PAT_BRENNAN], CARD_GHOST_TOWN, options: self::HIGH_NOON_WITH_GHOSTS);
        [$id] = $this->inPlay(3, CARD_MUSTANG);
        $this->h->arrange(fn() => Players::DB()->update(['player_unconscious' => DEAD_GHOST, 'player_hp' => 0], $this->playerId(2)));
        $this->endTurn(1);

        $this->draw(2, $isCardTaken ? "card{$id}" : LOCATION_DECK);

        $this->assertState('playCard', seat: 2);
        $this->assertCount($expected, $this->hand(2));
    }

    public static function ghostsDraws(): array
    {
        return ['three cards from the deck' => [false, 3], 'one card in play' => [true, 1]];
    }

    public function testPatHasNoSecondCardToShowWhenHeTakesOneInPlay(): void
    {
        $this->table([2 => PAT_BRENNAN], CARD_LAW_OF_THE_WEST);
        [$id] = $this->inPlay(3, CARD_MUSTANG);
        $this->endTurn(1);

        $this->draw(2, "card{$id}");

        $this->assertSame([$id], $this->hand(2));
        $this->assertSame([0, false], $this->h->read(fn() => [Globals::getMustPlayCardId(), Globals::getIsMustPlayCard()]));
        $this->endTurn(2);
    }

    #[DataProvider('cardsToTakeOrNot')]
    public function testPatShowsAndPlaysTheSecondCardHeDraws(bool $isAsked): void
    {
        $this->table([2 => PAT_BRENNAN], CARD_LAW_OF_THE_WEST);
        [, $scope] = $this->stackDeck([CARD_MISSED, CARD_SCOPE]);
        if ($isAsked) {
            $this->inPlay(3, CARD_MUSTANG);
        }
        $this->endTurn(1);
        if ($isAsked) {
            $this->draw(2, LOCATION_DECK);
        }

        $this->assertSame([$scope], $this->cardsShownToEverybody());
        $this->assertCount(2, $this->hand(2));
        $this->assertRefused(fn() => $this->endTurn(2), UserException::class);
    }

    public static function cardsToTakeOrNot(): array
    {
        return ['a card in play' => [true], 'no card in play' => [false]];
    }

    // ── Belle Star ───────────────────────────────────────────────────────────

    public function testDistancesOnlyCountBelleStarsOwnCardsInHerTurn(): void
    {
        $this->table([2 => BELLE_STAR]);
        $this->inPlay(3, CARD_MUSTANG, CARD_HIDEOUT);
        $this->inPlay(4, CARD_SCOPE);
        $this->assertSame([3, 1], [$this->distance(2, 3), $this->distance(4, 2)]);

        $this->endTurn(1);
        $this->assertContains('updateDistances', array_column($this->sent, 'type'));
        $this->assertSame([1, 2], [$this->distance(2, 3), $this->distance(4, 2)]);
        $this->inPlay(2, CARD_BINOCULAR);
        $this->assertSame(1, $this->distance(2, 4));

        $this->endTurn(2);
        $this->assertContains('updateDistances', array_column($this->sent, 'type'));
        $this->assertSame([2, 1], [$this->distance(2, 3), $this->distance(4, 2)]);
    }

    #[DataProvider('defensiveCards')]
    public function testCardsInPlayDoNotSaveAnybodyFromBelleStar(int $card): void
    {
        $this->table([1 => BELLE_STAR]);
        $this->inPlay(2, $card);
        $this->give(2, CARD_MISSED);
        [$bang] = $this->give(1, CARD_BANG);

        $this->play(1, $bang, target: 2);

        $offered = $this->player(2, fn($player) => $player->getDefensiveOptions()['cards']);
        $this->assertSame($this->hand(2), array_column($offered, 'id'));
    }

    public static function defensiveCards(): array
    {
        return ['Barrel' => [CARD_BARREL], 'Sombrero' => [CARD_SOMBRERO], 'Bible' => [CARD_BIBLE]];
    }

    public function testCardsInPlayWorkInTheTurnsOfTheOthers(): void
    {
        $this->table([2 => BELLE_STAR]);
        [$sombrero] = $this->inPlay(4, CARD_SOMBRERO);
        [$bang] = $this->give(1, CARD_BANG);
        $this->play(1, $bang, target: 4);

        $this->react(4, $sombrero);

        $this->assertHp(4, 4);
    }

    public function testBelleStarsOwnCardsWorkInHerTurn(): void
    {
        $this->table([2 => BELLE_STAR]);
        $this->inPlay(2, CARD_VOLCANIC, CARD_JAIL);
        [$knife] = $this->inPlay(2, CARD_KNIFE);
        $this->give(2, CARD_BANG);
        $flipped = $this->stackDeck(['6H']);
        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertSame([], array_diff($flipped, $this->discardPile()));
        $this->assertTrue($this->player(2, fn($player) => $player->hasUnlimitedBangs()));
        $this->play(2, $knife, target: 3);
        $this->assertHp(3, 3);
    }

    public function testHangoverGivesTheOthersTheirCardsBack(): void
    {
        $this->table([1 => BELLE_STAR], CARD_HANGOVER);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        [$bang] = $this->give(1, CARD_BANG);
        $this->play(1, $bang, target: 2);

        $this->react(2, $sombrero);

        $this->assertHp(2, 4);
    }

    public function testDistancesAreNotSentAgainAtATableWithoutBelleStar(): void
    {
        $this->table([2 => PIXIE_PETE]);

        $this->endTurn(1);

        $this->assertNotContains('updateDistances', array_column($this->sent, 'type'));
    }

    // ── Apache Kid ───────────────────────────────────────────────────────────

    #[DataProvider('cardsAtOnePlayer')]
    public function testApacheKidIsNoTargetForADiamond(int $type, string $diamond, string $other): void
    {
        $this->table([2 => APACHE_KID]);
        $this->inPlay(2, CARD_SOMBRERO);
        $refused = $this->copyInHand(1, $type, $diamond);
        $offered = $this->copyInHand(1, $type, $other);

        $this->assertNotContains($this->playerId(2), $this->offeredTargets(1, $refused));
        $this->assertRefused(fn() => $this->play(1, $refused, target: 2), VisibleSystemException::class);
        $this->assertContains($this->playerId(2), $this->offeredTargets(1, $offered));
    }

    public static function cardsAtOnePlayer(): array
    {
        return [
            'BANG!' => [CARD_BANG, '9D', 'QH'],
            'Duel [H3]' => [CARD_DUEL, 'QD', 'JS'],
            'Cat Balou' => [CARD_CAT_BALOU, '10D', 'KH'],
            'Panic!' => [CARD_PANIC, '8D', 'JH'],
        ];
    }

    public function testADiamondTakesNoCardFromInFrontOfApacheKid(): void
    {
        $this->table([2 => APACHE_KID]);
        [$sombrero] = $this->inPlay(2, CARD_SOMBRERO);
        [$conestoga] = $this->inPlay(1, CARD_CONESTOGA);
        $catBalou = $this->copyInHand(1, CARD_CAT_BALOU, '9D');

        foreach ([$conestoga, $catBalou] as $id) {
            $this->assertRefused(fn() => $this->play(1, $id, targetCard: $sombrero), VisibleSystemException::class);
        }
    }

    public function testIndiansPassApacheKidBy(): void
    {
        $this->table([2 => APACHE_KID]);
        [$indians] = $this->give(1, CARD_INDIANS);

        $this->play(1, $indians);

        $this->assertLog('Indians! has no effect on Player2 (Apache Kid ability)');
        $this->assertHp(2, 3);
        $this->assertHp(3, 3);
        $this->assertHp(4, 3);
        $this->assertState('playCard', seat: 1);
    }

    public function testIndiansAgainstApacheKidAlone(): void
    {
        $this->table([2 => APACHE_KID]);
        $this->eliminate(3);
        $this->eliminate(4);
        [$indians] = $this->give(1, CARD_INDIANS);

        $this->play(1, $indians);

        $this->assertHp(2, 3);
        $this->assertState('playCard', seat: 1);
    }

    public function testADiamondDuelIsNotOfferedWithApacheKidAlone(): void
    {
        $this->table([2 => APACHE_KID]);
        $this->eliminate(3);
        $this->eliminate(4);
        $duel = $this->copyInHand(1, CARD_DUEL, 'QD');

        $this->assertNotOffered(1, $duel);
    }

    public function testGatlingIsNoDiamond(): void
    {
        $this->table([2 => APACHE_KID]);
        [$gatling] = $this->give(1, CARD_GATLING);

        $this->play(1, $gatling);

        $this->assertHp(2, 2);
    }

    public function testDiamondsCountInADuelWithApacheKid(): void
    {
        $this->table([2 => APACHE_KID]);
        $duel = $this->copyInHand(1, CARD_DUEL, 'JS');
        $bang = $this->copyInHand(1, CARD_BANG, '9D');
        [$answer] = $this->give(2, CARD_BANG);
        $this->play(1, $duel, target: 2);
        $this->react(2, $answer);

        $this->react(1, $bang);

        $this->assertHp(2, 2);
    }

    /** Dodge City FAQ Q10 */
    public function testADiamondSavesTheOthersFromApacheKid(): void
    {
        $this->table([1 => APACHE_KID]);
        [$bang] = $this->give(1, CARD_BANG);
        $missed = $this->copyInHand(2, CARD_MISSED, '8D');
        $this->play(1, $bang, target: 2);

        $this->react(2, $missed);

        $this->assertHp(2, 4);
    }

    public function testApacheKidPlaysDiamondsOnHimself(): void
    {
        $this->table([1 => APACHE_KID]);
        $catBalou = $this->copyInHand(1, CARD_CAT_BALOU, '10D');
        [$mustang] = $this->inPlay(1, CARD_MUSTANG);

        $this->play(1, $catBalou, targetCard: $mustang);

        $this->assertSame([], $this->cardsInPlay(1));
    }

    #[DataProvider('eventsWithoutDiamonds')]
    public function testADiamondHitsApacheKidDuring(int $event): void
    {
        $this->table([2 => APACHE_KID], $event);
        $bang = $this->copyInHand(1, CARD_BANG, '9D');

        $this->play(1, $bang, target: 2);

        $this->assertHp(2, 2);
    }

    public static function eventsWithoutDiamonds(): array
    {
        return ['Hangover' => [CARD_HANGOVER], 'Blessing [H4]' => [CARD_BLESSING], 'Curse [H4]' => [CARD_CURSE]];
    }

    #[DataProvider('missedOfCalamityJanet')]
    public function testCalamityJanetsMissedAsABangHasItsOwnSuit(string $copy, bool $isTarget): void
    {
        $this->table([1 => CALAMITY_JANET, 2 => APACHE_KID]);
        $this->emptyHand(1);
        $missed = $this->copyInHand(1, CARD_MISSED, $copy);

        $this->assertSame($isTarget, in_array($this->playerId(2), $this->offeredTargets(1, $missed), true));
    }

    public static function missedOfCalamityJanet(): array
    {
        return ['a Diamond' => ['8D', false], 'a Club' => ['10C', true]];
    }

    #[DataProvider('suitsOfARicochet')]
    public function testARicochetAtACardInFrontOfApacheKid(string $bang, bool $isPossible): void
    {
        $this->table([2 => APACHE_KID], CARD_RICOCHET);
        [$mustang] = $this->inPlay(2, CARD_MUSTANG);
        $id = $this->copyInHand(1, CARD_BANG, $bang);

        $this->assertSame($isPossible, in_array($this->playerId(2), $this->options(1)[$id]['card_targets'], true));
        if ($isPossible) {
            $this->play(1, $id, targetCard: $mustang);
            $this->assertSame([], $this->cardsInPlay(2));
        } else {
            $this->assertRefused(fn() => $this->play(1, $id, targetCard: $mustang), VisibleSystemException::class);
        }
    }

    public static function suitsOfARicochet(): array
    {
        return ['a Diamond' => ['9D', false], 'a Heart' => ['QH', true]];
    }

    #[DataProvider('pairsForTheSniper')]
    public function testTheSniperNeedsOneCardThatIsNoDiamondForApacheKid(string $first, string $second, bool $isPossible): void
    {
        $this->table([2 => APACHE_KID], CARD_SNIPER);
        $firstId = $this->copyInHand(1, CARD_BANG, $first);
        $secondId = $this->copyInHand(1, CARD_BANG, $second);

        if ($isPossible) {
            $this->play(1, $firstId, target: 2, secondCard: $secondId);
            $this->assertHp(2, 2);
        } else {
            $this->assertRefused(fn() => $this->play(1, $firstId, target: 2, secondCard: $secondId), VisibleSystemException::class);
        }
    }

    /** As for Doc Holyday, whose rule is in the rulebook */
    public static function pairsForTheSniper(): array
    {
        return [
            'two Diamonds' => ['9D', '10D', false],
            'a Diamond first' => ['9D', 'QH', true],
            'a Diamond second' => ['QH', '9D', true],
            'no Diamond' => ['QH', 'KH', true],
        ];
    }

    #[DataProvider('pairsOfDocHolyday')]
    public function testDocHolydayNeedsOneCardThatIsNoDiamondForApacheKid(string $first, string $second, bool $isPossible): void
    {
        $this->table([1 => DOC_HOLYDAY, 2 => APACHE_KID]);
        $ids = $this->give(1, $first, $second);
        $shoot = fn(int $target) => $this->actAs(1, 'actUseAbility', ['cards' => implode(';', $ids), 'player' => $this->playerId($target)]);

        if ($isPossible) {
            $shoot(2);
            $this->assertHp(2, 2);
        } else {
            $this->assertRefused(fn() => $shoot(2), VisibleSystemException::class);
            $shoot(4);
            $this->assertHp(4, 3);
        }
    }

    public static function pairsOfDocHolyday(): array
    {
        return ['two Diamonds' => ['9D', '10D', false], 'one Diamond' => ['9D', 'QH', true], 'none' => ['KH', 'QH', true]];
    }

    public function testDocHolydayWithOnlyDiamondsIsNotOfferedApacheKid(): void
    {
        $this->table([1 => DOC_HOLYDAY, 2 => APACHE_KID]);
        $this->emptyHand(1);
        $this->give(1, '9D', '10D');
        $offered = fn(): array => $this->player(1, fn($player) => $player->getHandOptions());
        $this->assertSame([$this->playerId(4)], $offered()['ability']['targets']);

        $this->eliminate(4);
        $this->eliminate(3);

        $this->assertNull($offered()['character']);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(array $characters, ?int $event = null, array $options = []): void
    {
        if ($event !== null) {
            $options += [OPTION_EXPANSIONS => $event < CARD_RANCH ? OPTION_HIGH_NOON_ONLY : OPTION_FISTFUL_OF_CARDS_ONLY];
        }
        $plain = [1 => WILLY_THE_KID, 2 => SLAB_THE_KILLER, 3 => LUCKY_DUKE, 4 => BART_CASSIDY];
        $this->newGame(options: [OPTION_DODGE_CITY => 1] + $options, characters: $characters + $plain);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
        if ($event !== null) {
            $this->event($event);
        }
    }

    /** `$copy` alone, a value and suit, may be cards of several types. Returns the id */
    private function copyInHand(int $seat, int $type, string $copy): int
    {
        $id = $this->h->read(fn() => Cards::getInLocation(LOCATION_DECK)->merge(Cards::getInLocation(LOCATION_DISCARD))
            ->filter(fn($card) => $card->getType() === $type && $card->getCopyValue() . $card->getSuit() === $copy)->first()->getId());
        $this->placed[$id] = true;
        $this->h->arrange(fn() => Cards::move($id, [LOCATION_HAND, $this->playerId($seat)]));

        return $id;
    }

    private function draw(int $seat, string $selected): void
    {
        $this->actAs($seat, 'actDraw', ['selected' => $selected]);
    }

    /** As the player at `$from` is shown it */
    private function distance(int $from, int $to): int
    {
        return $this->player($from, fn($player) => $player->getDistances())[$this->playerId($to)];
    }
}
