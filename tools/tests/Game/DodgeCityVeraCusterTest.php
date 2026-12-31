<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Core\Globals;
use Bga\Games\Bang\Managers\Players;
use Bga\Games\Bang\Rules\VeraCopy;
use BgaTools\Harness\Db;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Vera Custer (DC p.5, [H5], Dodge City FAQ Q03). Seat 1 is the Sheriff, seats 2 and 3 are Outlaws, seat 4 the Renegade. She
 * sits second, and whom she copies third.
 */
final class DodgeCityVeraCusterTest extends TestCase
{
    use PlaysWholeGames;

    private const GHOST_TOWN = [
        OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY,
        OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN,
    ];

    private const DEAD_MAN = [
        OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY,
        OPTION_FISTFUL_OF_CARDS_EXPANSION => OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN,
    ];

    // ── The choice ───────────────────────────────────────────────────────────

    public function testSheChoosesOneOfTheOtherCharactersBeforeDrawing(): void
    {
        $this->table([3 => PIXIE_PETE, 4 => PAUL_REGRET]);

        $this->endTurn(1);

        $this->assertState('veraChoose', seat: 2);
        $this->assertSame([], $this->hand(2));
        $this->assertSame([1 => WILLY_THE_KID, 3 => PIXIE_PETE, 4 => PAUL_REGRET], $this->offered());

        $this->choose(PIXIE_PETE);

        $this->assertState('playCard', seat: 2);
        $this->assertCount(3, $this->hand(2));
        $this->assertLog('Player2 has the ability of Pixie Pete until their next turn (Vera Custer ability)');
        $this->assertLog('(Pixie Pete ability)');
    }

    #[DataProvider('charactersNotOffered')]
    public function testNobodyElseCanBeChosen(int $character): void
    {
        $this->table([3 => PIXIE_PETE]);
        $this->endTurn(1);

        $this->assertRefused(fn() => $this->choose($character));
        $this->assertState('veraChoose', seat: 2);
    }

    public static function charactersNotOffered(): array
    {
        return ['herself' => [VERA_CUSTER], 'somebody not in play' => [BART_CASSIDY], 'nobody' => [-1]];
    }

    public function testAnEliminatedCharacterIsNotOffered(): void
    {
        $this->table([3 => PIXIE_PETE]);
        $this->eliminate(3);

        $this->endTurn(1);

        $this->assertSame([1, 4], array_keys($this->offered()));
    }

    public function testWithOneOtherPlayerLeftSheIsNotAsked(): void
    {
        $this->table([1 => PIXIE_PETE]);
        $this->eliminate(3);
        $this->eliminate(4);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertSame(PIXIE_PETE, $this->copied());
        $this->assertCount(3, $this->hand(2));
    }

    public function testSheHasNoAbilityBeforeHerFirstTurn(): void
    {
        $this->table([3 => BART_CASSIDY]);

        $this->shoot(2);

        $this->assertHp(2, 2);
        $this->assertSame([], $this->hand(2));
        $this->assertNull($this->copied());
    }

    public function testTheAbilityLastsUntilHerNextTurn(): void
    {
        $this->verasTurn(BART_CASSIDY);
        $this->endTurn(2);
        $this->endTurn(3);
        $this->endTurn(4);
        $this->assertSame(BART_CASSIDY, $this->copied());

        $this->endTurn(1);

        $this->assertState('veraChoose', seat: 2);
        $this->assertNull($this->copied());
        $this->choose(WILLY_THE_KID);
        $this->assertSame(WILLY_THE_KID, $this->copied());
    }

    /** [H5] */
    public function testTheAbilityOutlivesTheCharacterItCameFrom(): void
    {
        $this->verasTurn(BART_CASSIDY);
        $this->eliminate(3);
        $this->endTurn(2);

        $this->assertState('playCard', seat: 4);
        $this->assertSame(BART_CASSIDY, $this->copied());
        $this->assertTrue($this->player(2, fn($player) => $player->isCharacter(BART_CASSIDY)));
    }

    public function testNameLifePointsAndPictureStayHers(): void
    {
        $this->verasTurn(PAUL_REGRET);

        foreach ([1, 2] as $viewer) {
            $shown = $this->h->loadPage($this->playerId($viewer))['gamedatas']['players'][$this->playerId(2)];
            $this->assertSame([VERA_CUSTER, 'Vera Custer', PAUL_REGRET], [$shown['characterId'], $shown['character'], $shown['copiedCharacterId']]);
            $this->assertSame([3, 3], [$shown['hp'], $shown['bullets']]);
            $this->assertStringContainsString('she chooses another character', $shown['powers'][0]);
        }
        $others = $this->h->loadPage($this->playerId(1))['gamedatas']['players'][$this->playerId(3)];
        $this->assertArrayNotHasKey('copiedCharacterId', $others);
    }

    public function testATableFromBeforeTheGlobalGoesOn(): void
    {
        $this->table([3 => PIXIE_PETE]);
        Db::query("DELETE FROM `global_variables` WHERE `name` = 'veraCopy'");

        $this->endTurn(1);
        $this->choose(PIXIE_PETE);

        $this->assertSame(PIXIE_PETE, $this->copied());
    }

    public function testSheQuitsWhileChoosing(): void
    {
        $this->table([3 => PIXIE_PETE]);
        $this->endTurn(1);

        $this->h->zombie($this->playerId(2));

        $this->assertTrue($this->player(2, fn($player) => $player->isEliminated()));
        $this->assertState('playCard', seat: 3);
    }

    public function testTheCopyIsGoneOnceSheIsEliminated(): void
    {
        $this->table([3 => PAUL_REGRET]);
        $this->copy(2, PAUL_REGRET);
        $this->hp(2, 1);
        $this->inPlay(1, CARD_WINCHESTER);

        $this->shoot(2);

        $this->assertNull($this->copied());
        $this->assertContains('characterCopied', array_column($this->sent, 'type'));
    }

    // ── When, and what about events ──────────────────────────────────────────

    /** [H5] The Dynamite is drawn for with the ability just chosen */
    public function testSheChoosesBeforeTheDynamite(): void
    {
        $this->table([3 => LUCKY_DUKE]);
        $this->inPlay(2, CARD_DYNAMITE);
        $this->endTurn(1);
        $this->assertState('veraChoose', seat: 2);

        $this->choose(LUCKY_DUKE);

        $this->assertState('selectCard', seat: 2);
        $this->assertCount(2, $this->selection());
    }

    public function testSheChoosesBeforeHighNoonTakesALifePoint(): void
    {
        $this->table([3 => BART_CASSIDY], CARD_HIGH_NOON);
        $this->endTurn(1);
        $this->assertHp(2, 3);

        $this->choose(BART_CASSIDY);

        $this->assertHp(2, 2);
        $this->assertCount(3, $this->hand(2));
    }

    /** [H5] */
    public function testDuringHangoverSheIsNotAskedAndLosesTheAbility(): void
    {
        $this->table([3 => PIXIE_PETE], CARD_HANGOVER);
        $this->copy(2, PIXIE_PETE);

        $this->endTurn(1);

        $this->assertState('playCard', seat: 2);
        $this->assertNull($this->copied());
        $this->assertCount(2, $this->hand(2));
    }

    #[DataProvider('eventsRevealedInHerTurn')]
    public function testAsTheSheriffSheChoosesAfterTheEventIsRevealed(int $event, string $state): void
    {
        $this->table([1 => VERA_CUSTER, 2 => WILLY_THE_KID, 3 => PIXIE_PETE], $event === CARD_HANGOVER ? CARD_BLESSING : CARD_HANGOVER);

        $this->reveal($event);

        $this->assertState($state, seat: 1);
    }

    public static function eventsRevealedInHerTurn(): array
    {
        return ['Hangover begins' => [CARD_HANGOVER, 'playCard'], 'Hangover is over' => [CARD_BLESSING, 'veraChoose']];
    }

    public function testInTheExtraTurnOfAVendettaSheChoosesAgain(): void
    {
        $this->table([3 => PIXIE_PETE], CARD_VENDETTA);
        $this->endTurn(1);
        $this->choose(PIXIE_PETE);
        $this->emptyHand(2);
        $this->stackDeck(['6H']);

        $this->endTurn(2);

        $this->assertState('veraChoose', seat: 2);
        $this->assertNull($this->copied());
    }

    #[DataProvider('returns')]
    public function testBackInPlaySheChoosesFirst(int $event, array $options, int $before, int $after): void
    {
        $this->table([3 => PIXIE_PETE], $event, $options);
        $this->h->arrange(function (): void {
            Players::DB()->update(['player_unconscious' => DEAD_GHOST, 'player_hp' => 0], $this->playerId(2));
            Globals::setEliminatedFirstPId($this->playerId(2));
        });

        $this->endTurn(1);

        $this->assertState('veraChoose', seat: 2);
        $this->assertCount($before, $this->hand(2));
        $this->choose(PIXIE_PETE);
        $this->assertState('playCard', seat: 2);
        $this->assertCount($after, $this->hand(2));
    }

    public static function returns(): array
    {
        return ['Ghost Town' => [CARD_GHOST_TOWN, self::GHOST_TOWN, 0, 3], 'Dead Man' => [CARD_DEAD_MAN, self::DEAD_MAN, 2, 5]];
    }

    public function testAGhostLosesTheAbilityWhenSheLeaves(): void
    {
        $this->table([3 => PIXIE_PETE], CARD_GHOST_TOWN, self::GHOST_TOWN);
        $this->h->arrange(fn() => Players::DB()->update(['player_unconscious' => DEAD_GHOST, 'player_hp' => 0], $this->playerId(2)));
        $this->endTurn(1);
        $this->choose(PIXIE_PETE);
        $this->emptyHand(2);

        $this->endTurn(2);

        $this->assertNull($this->copied());
        $this->assertState('playCard', seat: 3);
    }

    // ── Every character ──────────────────────────────────────────────────────

    #[DataProvider('everybody')]
    public function testSheCanCopyAnybodyForARound(int $character): void
    {
        $this->table([3 => $character]);
        $this->endTurn(1);
        $this->choose($character);

        $this->assertTrue($this->player(2, fn($player) => $player->isCharacter($character)));
        $this->assertFalse($this->player(2, fn($player) => $player->isCharacter(VERA_CUSTER)));
        $this->assertHp(2, 3);
        for ($moves = 0; $this->state() !== 'veraChoose'; $moves++) {
            $this->assertLessThan(100, $moves, "Her next turn never comes: {$this->state()}");
            $this->assertSame($character, $this->copied());
            $this->rest(isFighting: $moves < 5);
        }
        $this->assertNull($this->copied());
    }

    public static function everybody(): array
    {
        return array_map(fn(int $character) => [$character], array_values(array_diff(range(PAUL_REGRET, GREG_DIGGER), [VERA_CUSTER])));
    }

    // ── Abilities in the others' turns ───────────────────────────────────────

    public function testAsPaulRegretSheIsFurtherAway(): void
    {
        $this->table([3 => BART_CASSIDY, 4 => PAUL_REGRET]);
        $this->endTurn(1);
        $before = $this->distance(1, 2);

        $this->choose(PAUL_REGRET);

        $this->assertSame($before + 1, $this->distance(1, 2));
        $this->assertContains('updateDistances', array_column($this->sent, 'type'));
    }

    public function testAsRoseDoolanSheSeesTheOthersCloser(): void
    {
        $this->table([3 => ROSE_DOOLAN]);
        $this->endTurn(1);
        $before = $this->distance(2, 4);

        $this->choose(ROSE_DOOLAN);

        $this->assertSame($before - 1, $this->distance(2, 4));
    }

    #[DataProvider('drawsWhenHit')]
    public function testSheDrawsWhenHit(int $character, string $line): void
    {
        $this->table([3 => $character]);
        $this->copy(2, $character);

        $this->shoot(2);

        $this->assertHp(2, 2);
        $this->assertCount(1, $this->hand(2));
        $this->assertLog($line);
    }

    public static function drawsWhenHit(): array
    {
        return [
            'Bart Cassidy' => [BART_CASSIDY, 'draws a card from the deck (Bart Cassidy ability)'],
            'El Gringo' => [EL_GRINGO, 'stole a card from Player1 (El Gringo ability)'],
        ];
    }

    public function testAsJourdonnaisSheHasABarrel(): void
    {
        $this->table([3 => JOURDONNAIS]);
        $this->copy(2, JOURDONNAIS);
        $this->bang(2);
        $this->stackDeck(['QH']);

        $this->useAbility(2);

        $this->assertHp(2, 3);
        $this->assertLog("for Jourdonnais's effect");
        $this->assertState('playCard', seat: 1);
    }

    #[DataProvider('cardsUsedAsMissed')]
    public function testSheUsesAnotherCardAsAMissed(int $character, int $card): void
    {
        $this->table([3 => $character]);
        $this->copy(2, $character);
        [$id] = $this->give(2, $card);
        $this->bang(2);

        $this->react(2, $id);

        $this->assertHp(2, 3);
        $this->assertContains($id, $this->discardPile());
    }

    public static function cardsUsedAsMissed(): array
    {
        return ['Calamity Janet' => [CALAMITY_JANET, CARD_BANG], 'Elena Fuente' => [ELENA_FUENTE, CARD_JAIL]];
    }

    #[DataProvider('drawsForAnAnswer')]
    public function testSheDrawsForACardUsed(int $character): void
    {
        $this->table([3 => $character]);
        $this->copy(2, $character);
        [$missed] = $this->give(2, CARD_MISSED);
        [$top] = $this->stackDeck([CARD_JAIL]);
        $this->bang(2);

        $this->react(2, $missed);

        $this->assertSame([$top], $this->hand(2));
    }

    public static function drawsForAnAnswer(): array
    {
        return ['Suzy Lafayette' => [SUZY_LAFAYETTE], 'Molly Stark' => [MOLLY_STARK]];
    }

    public function testAsApacheKidSheIsNoTargetForDiamonds(): void
    {
        $this->table([3 => APACHE_KID]);
        [$diamond, $club] = $this->give(1, '2D', '2C');
        $this->assertContains($this->playerId(2), $this->offeredTargets(1, $diamond));

        $this->copy(2, APACHE_KID);

        $this->assertNotContains($this->playerId(2), $this->options(1)[$diamond]['targets'] ?? []);
        $this->assertContains($this->playerId(2), $this->offeredTargets(1, $club));
    }

    public function testAsHerbHunterOrGregDiggerSheProfitsFromAnElimination(): void
    {
        foreach ([HERB_HUNTER => [2, 1], GREG_DIGGER => [0, 3]] as $character => [$cards, $hp]) {
            $this->table([3 => $character]);
            $this->copy(2, $character);
            $this->hp(2, 1);
            $this->hp(4, 1);
            $this->inPlay(1, CARD_WINCHESTER);

            $this->shoot(4);

            $this->assertCount($cards, $this->hand(2));
            $this->assertHp(2, $hp);
            $this->tearDown();
        }
    }

    /** At 0 life points, two cards for a life point */
    public function testAsSidKetchumSheSavesHerself(): void
    {
        $this->table([3 => SID_KETCHUM]);
        $this->copy(2, SID_KETCHUM);
        $this->hp(2, 1);
        $cards = $this->give(2, CARD_JAIL, CARD_SALOON);
        $this->shoot(2);
        $this->assertState('reactBeer', seat: 2);

        $this->useAbility(2, ...$cards);

        $this->assertHp(2, 1);
        $this->assertState('playCard', seat: 1);
    }

    // ── Abilities in her own turn ────────────────────────────────────────────

    #[DataProvider('amountsDrawn')]
    public function testSheDrawsAsManyCardsAsTheCharacter(int $character, int $hp, int $amount): void
    {
        $this->table([3 => $character]);
        $this->hp(2, $hp);
        $this->endTurn(1);

        $this->choose($character);

        $this->assertCount($amount, $this->hand(2));
    }

    /** Bill Noface counts the life points she has lost of her own three */
    public static function amountsDrawn(): array
    {
        return [
            'Pixie Pete' => [PIXIE_PETE, 3, 3],
            'Bill Noface, unhurt' => [BILL_NOFACE, 3, 1],
            'Bill Noface, at 1 life point' => [BILL_NOFACE, 1, 3],
            'Suzy Lafayette draws for her empty hand first' => [SUZY_LAFAYETTE, 3, 3],
        ];
    }

    public function testAsBlackJackSheShowsTheSecondCard(): void
    {
        $this->table([3 => BLACK_JACK]);
        [, $second] = $this->stackDeck([CARD_JAIL, 'QH', CARD_SALOON]);
        $this->endTurn(1);

        $this->choose(BLACK_JACK);

        $this->assertContains($second, $this->cardsShownToEverybody());
        $this->assertCount(3, $this->hand(2));
    }

    public function testAsKitCarlsonSheChoosesTwoOfThreeCards(): void
    {
        $cards = $this->verasPhaseOne(KIT_CARLSON, 'selectCard');

        $this->select(2, $cards[0], $cards[2]);

        $this->assertEqualsCanonicalizing([$cards[0], $cards[2]], $this->hand(2));
        $this->assertState('playCard', seat: 2);
    }

    #[DataProvider('firstCards')]
    public function testSheDrawsTheFirstCardFromSomewhereElse(int $character, string $from): void
    {
        $this->table([3 => $character]);
        [$beer] = $this->give(4, CARD_BEER);
        $this->inPlay(4, CARD_SCOPE);
        $this->endTurn(1);
        [$discarded] = $this->discard(CARD_DUEL);
        $scope = $this->cardsInPlay(4)[0];
        [$selected, $expected] = match ($from) {
            'a hand' => [(string) $this->playerId(4), $beer],
            'the discard pile' => [LOCATION_DISCARD, $discarded],
            'a card in play' => ["card{$scope}", $scope],
        };

        $this->choose($character);
        $this->assertState('drawCard', seat: 2);
        $this->actAs(2, 'actDraw', ['selected' => $selected]);

        $this->assertContains($expected, $this->hand(2));
        $this->assertCount($character === PAT_BRENNAN ? 1 : 2, $this->hand(2));
    }

    public static function firstCards(): array
    {
        return [
            'Jesse Jones' => [JESSE_JONES, 'a hand'],
            'Pedro Ramirez' => [PEDRO_RAMIREZ, 'the discard pile'],
            'Pat Brennan' => [PAT_BRENNAN, 'a card in play'],
        ];
    }

    public function testAsWillyTheKidShePlaysTwoBangs(): void
    {
        $this->verasTurn(WILLY_THE_KID);
        [$first, $second] = $this->give(2, CARD_BANG, CARD_BANG);

        $this->play(2, $first, target: 3);
        $this->play(2, $second, target: 3);

        $this->assertHp(3, 2);
    }

    public function testAsSlabTheKillerSheAsksForTwoMissed(): void
    {
        $this->verasTurn(SLAB_THE_KILLER);
        [$bang] = $this->give(2, CARD_BANG);
        [$missed] = $this->give(3, CARD_MISSED, CARD_MISSED);
        $this->play(2, $bang, target: 3);

        $this->react(3, $missed);

        $this->assertState('react', seat: 3);
    }

    public function testAsCalamityJanetSheShootsWithAMissed(): void
    {
        $this->verasTurn(CALAMITY_JANET);
        [$missed] = $this->give(2, CARD_MISSED);

        $this->play(2, $missed, target: 3);

        $this->assertHp(3, 3);
    }

    public function testAsTequilaJoeSheRegainsTwoLifePointsWithABeer(): void
    {
        $this->verasTurn(TEQUILA_JOE);
        $this->hp(2, 1);
        [$beer] = $this->give(2, CARD_BEER);

        $this->play(2, $beer);

        $this->assertHp(2, 3);
    }

    public function testAsSeanMallorySheKeepsTenCards(): void
    {
        $this->verasTurn(SEAN_MALLORY);
        $this->give(2, CARD_BEER, CARD_JAIL, CARD_SALOON, CARD_DUEL);

        $this->endTurn(2);

        $this->assertCount(5, $this->hand(2));
        $this->assertState('playCard', seat: 3);
    }

    /** They share the button "Use ability" and the count of uses */
    public function testAsJoseDelgadoSheDiscardsABlueCardTwice(): void
    {
        $this->verasTurn(JOSE_DELGADO);
        $blue = $this->give(2, CARD_BARREL, CARD_SCOPE, CARD_MUSTANG);

        $this->useAbility(2, $blue[0]);
        $this->useAbility(2, $blue[1]);

        $this->assertCount(1 + 1 + 4, $this->hand(2));
        $this->assertRefused(fn() => $this->useAbility(2, $blue[2]));
    }

    public function testAsChuckWengamSheLosesALifePointForTwoCards(): void
    {
        $this->verasTurn(CHUCK_WENGAM);

        $this->useAbility(2);

        $this->assertHp(2, 2);
        $this->assertCount(1 + 2, $this->hand(2));
        $this->assertLog('(Chuck Wengam ability)');
    }

    public function testAsDocHolydaySheShootsWithTwoCards(): void
    {
        $this->verasTurn(DOC_HOLYDAY);
        $cards = $this->give(2, CARD_JAIL, CARD_SALOON);

        $this->actAs(2, 'actUseAbility', ['cards' => implode(';', $cards), 'player' => $this->playerId(3)]);

        $this->assertHp(3, 3);
    }

    public function testAsBelleStarSheTurnsTheOthersCardsOffInHerTurn(): void
    {
        $this->table([3 => BELLE_STAR]);
        $this->inPlay(3, CARD_MUSTANG);
        $this->endTurn(1);
        $this->assertSame(2, $this->distance(2, 3));

        $this->choose(BELLE_STAR);
        $this->assertSame(1, $this->distance(2, 3));

        $this->emptyHand(2);
        $this->endTurn(2);
        $this->assertSame(2, $this->distance(2, 3));
    }

    // ── Vera Custer and Vulture Sam (FAQ Q03) ────────────────────────────────

    #[DataProvider('seatsOfTheTwo')]
    public function testTheyShareTheCardsOfAnEliminatedPlayer(int $vera, int $sam, int $first, int $second): void
    {
        $this->table([$vera => VERA_CUSTER, $sam => VULTURE_SAM]);
        $this->copy($vera, VULTURE_SAM);
        [$barrel, $scope, $mustang] = $this->inPlay(4, CARD_BARREL, CARD_SCOPE, CARD_MUSTANG);
        $held = $this->give(4, CARD_JAIL, CARD_SALOON);

        $this->killSeatFour();
        $this->assertAsked($first, [$barrel, $scope, $mustang], handCount: 2);
        $this->share($first, $scope);
        $this->assertAsked($second, [$barrel, $mustang], handCount: 2);
        $this->share($second);
        $this->assertAsked($first, [$barrel, $mustang], handCount: 1);
        $this->share($first, $barrel);
        $this->assertAsked($second, [$mustang], handCount: 1);
        $this->share($second, $mustang);

        // The last one goes by itself
        $this->assertState('playCard', seat: 1);
        $this->assertCount(3, $this->hand($first));
        $this->assertCount(2, $this->hand($second));
        $this->assertEqualsCanonicalizing([$barrel, $scope, $mustang, ...$held], [...$this->hand($first), ...$this->hand($second)]);
        $this->assertSame([], array_diff([$barrel, $scope], $this->hand($first)));
        $this->assertTrue($this->player(4, fn($player) => $player->isEliminated()));
    }

    /** The next one clockwise from seat 4, past the Sheriff, begins */
    public static function seatsOfTheTwo(): array
    {
        return ['Vera sits closer' => [2, 3, 2, 3], 'Sam sits closer' => [3, 2, 2, 3]];
    }

    public function testCardsOfAHandAreDealtWithoutAsking(): void
    {
        $this->vultures();
        $this->give(4, CARD_JAIL, CARD_SALOON, CARD_DUEL);

        $this->killSeatFour();

        $this->assertState('playCard', seat: 1);
        $this->assertCount(2, $this->hand(2));
        $this->assertCount(1, $this->hand(3));
        $this->assertLog('Player2 stole a card from Player4 (Vulture Sam ability)');
    }

    public function testAPlayerWithoutCardsLeavesNothingToShare(): void
    {
        $this->vultures();

        $this->killSeatFour();

        $this->assertState('playCard', seat: 1);
        $this->assertSame([[], []], [$this->hand(2), $this->hand(3)]);
    }

    public function testWhenSamIsEliminatedVeraTakesEverything(): void
    {
        $this->vultures();
        $cards = [...$this->give(3, CARD_JAIL, CARD_SALOON), ...$this->inPlay(3, CARD_SCOPE, CARD_BARREL)];
        $this->hp(3, 1);
        $this->inPlay(1, CARD_WINCHESTER);
        $this->bang(3);

        $this->pass(3);

        $this->assertState('playCard', seat: 1);
        $this->assertEqualsCanonicalizing($cards, $this->hand(2));
    }

    public function testDuringHangoverNobodyTakesAnything(): void
    {
        $this->vultures(CARD_HANGOVER);
        $this->give(4, CARD_JAIL, CARD_SALOON);

        $this->killSeatFour();

        $this->assertSame([[], []], [$this->hand(2), $this->hand(3)]);
    }

    public function testOnlyWhatIsLeftCanBeTaken(): void
    {
        $this->vultures();
        [$sheriffs] = $this->inPlay(1, CARD_MUSTANG);
        [$barrel, $scope] = $this->inPlay(4, CARD_BARREL, CARD_SCOPE);
        $this->killSeatFour();

        $this->assertRefused(fn() => $this->share(2));
        $this->assertRefused(fn() => $this->share(2, $sheriffs));
        $this->assertRefused(fn() => $this->actAs(2, 'actShareCards', ['optionType' => LOCATION_INPLAY]));
        $this->share(2, $barrel);

        $this->assertSame([[$barrel], [$scope]], [$this->hand(2), $this->hand(3)]);
    }

    public function testWhenOneOfThemQuitsTheOtherTakesTheRest(): void
    {
        $this->vultures();
        $cards = [...$this->inPlay(4, CARD_BARREL, CARD_SCOPE), ...$this->give(4, CARD_JAIL)];
        $this->killSeatFour();
        $this->assertState('shareCards', seat: 2);

        $this->h->zombie($this->playerId(2));

        $this->assertState('playCard', seat: 1);
        $this->assertEqualsCanonicalizing($cards, $this->hand(3));
    }

    /** High Noon FAQ Q08: at the end of the turn of a ghost */
    public function testTheyShareTheCardsOfAGhost(): void
    {
        $this->table([2 => VERA_CUSTER, 3 => VULTURE_SAM], CARD_GHOST_TOWN, self::GHOST_TOWN);
        $this->h->arrange(fn() => Players::DB()->update(['player_unconscious' => DEAD_GHOST, 'player_hp' => 0], $this->playerId(4)));
        $this->endTurn(1);
        $this->choose(VULTURE_SAM);
        $this->emptyHand(2);
        $this->endTurn(2);
        $this->emptyHand(3);
        $this->endTurn(3);
        $this->emptyHand(4);
        [$barrel, $scope] = $this->inPlay(4, CARD_BARREL, CARD_SCOPE);

        $this->endTurn(4);
        $this->assertAsked(2, [$barrel, $scope], handCount: 0);
        $this->share(2, $scope);

        $this->assertSame([[$scope], [$barrel]], [$this->hand(2), $this->hand(3)]);
        $this->assertState('playCard', seat: 1);
    }

    /** The last of the Sheriff's enemies: nothing is asked any more */
    public function testNothingIsSharedWhenTheGameIsOver(): void
    {
        $this->table([1 => VULTURE_SAM, 2 => VERA_CUSTER], roles: [2 => DEPUTY], players: 5);
        $this->copy(2, VULTURE_SAM);
        $this->eliminate(3);
        $this->eliminate(5);
        $this->inPlay(4, CARD_BARREL, CARD_SCOPE);

        $this->killSeatFour();

        $this->assertState('gameEnd');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Vera sits second unless seated elsewhere. Every hand is empty but for a Jail of seat 1, without which the turn would end by itself. */
    private function table(array $characters = [], ?int $event = null, array $options = [], array $roles = [], int $players = 4): void
    {
        if ($event !== null) {
            $options += [OPTION_EXPANSIONS => $event < CARD_RANCH ? OPTION_HIGH_NOON_ONLY : OPTION_FISTFUL_OF_CARDS_ONLY];
        }
        if (!in_array(VERA_CUSTER, $characters, true)) {
            $characters += [2 => VERA_CUSTER];
        }
        $plain = array_diff([1 => WILLY_THE_KID, 4 => SEAN_MALLORY], $characters);
        $this->newGame($players, [OPTION_DODGE_CITY => 1] + $options, $characters + $plain, $roles);
        if ($this->state() === 'veraChoose') {
            $this->actAs(1, 'actChooseVeraCharacter', ['character' => array_values($this->offered())[0]]);
        }
        foreach (range(1, $players) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_JAIL);
        if ($event !== null) {
            $this->event($event);
        }
    }

    private function vultures(?int $event = null): void
    {
        $this->table([3 => VULTURE_SAM], $event);
        $this->copy(2, VULTURE_SAM);
    }

    /** At playCard, with a Stagecoach in hand and nothing else */
    private function verasTurn(int $character): void
    {
        $this->table([3 => $character]);
        $this->endTurn(1);
        $this->choose($character);
        $this->assertState('playCard', seat: 2);
        $this->emptyHand(2);
        $this->give(2, CARD_STAGECOACH);
    }

    /** Returns the three cards on top of the deck */
    private function verasPhaseOne(int $character, string $state): array
    {
        $this->table([3 => $character]);
        $cards = $this->stackDeck([CARD_JAIL, CARD_SALOON, CARD_DUEL]);
        $this->endTurn(1);
        $this->choose($character);
        $this->assertState($state, seat: 2);

        return $cards;
    }

    private function choose(int $character): void
    {
        $this->actAs(2, 'actChooseVeraCharacter', ['character' => $character]);
    }

    /** As if chosen in an earlier turn */
    private function copy(int $seat, int $character): void
    {
        $this->h->arrange(fn() => Globals::setVeraCopy([$this->playerId($seat) => $character]));
    }

    private function copied(): ?int
    {
        return $this->h->read(fn() => VeraCopy::get($this->playerId(2)));
    }

    /** Returns seat => character */
    private function offered(): array
    {
        $rows = $this->h->loadPage($this->playerId(1))['args']['characters'];

        return array_combine(array_map(fn(array $row) => $this->seatOf($row['player_id']), $rows), array_column($rows, 'characterId'));
    }

    private function bang(int $target): void
    {
        [$bang] = $this->give(1, CARD_BANG);
        $this->play(1, $bang, target: $target);
    }

    private function shoot(int $target): void
    {
        $this->bang($target);
        // Without a card to answer with there is nothing to pass
        if ($this->state() === 'react') {
            $this->pass($target);
        }
    }

    private function killSeatFour(): void
    {
        $this->hp(4, 1);
        $this->inPlay(1, CARD_WINCHESTER);
        $this->shoot(4);
    }

    private function assertAsked(int $seat, array $inPlay, int $handCount): void
    {
        $this->assertState('shareCards', seat: $seat);
        $args = $this->h->loadPage($this->playerId($seat))['args'];
        $this->assertSame($this->playerId(4), $args['player_id']);
        $this->assertEqualsCanonicalizing($inPlay, array_column($args['cards'], 'id'));
        $this->assertSame($handCount, $args['handCount']);
    }

    /** Without a card in play: one from the hand */
    private function share(int $seat, ?int $card = null): void
    {
        $this->actAs($seat, 'actShareCards', $card === null ? ['optionType' => 'player'] : ['optionType' => LOCATION_INPLAY, 'optionArg' => $card]);
    }

    private function distance(int $from, int $to): int
    {
        return $this->player($from, fn($player) => $player->getDistances())[$this->playerId($to)];
    }
}
