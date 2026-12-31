<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cards and life points a character gets from the own ability say so at the end of the log line, for everybody who reads
 * it; the same from a card, a reward or an event doesn't. Seat 1 is the Sheriff, seats 2 and 3 Outlaws, seat 4 the Renegade.
 */
final class AbilityLogTest extends TestCase
{
    use PlaysTheGame;

    // ── Drawn cards ──────────────────────────────────────────────────────────

    public function testBartCassidy(): void
    {
        $this->table(BART_CASSIDY);
        $this->stackDeck([CARD_SALOON]);

        $this->shoot(2);

        $this->assertAbilityLines(2, 'You draw Saloon from the deck (Bart Cassidy ability)');
        $this->assertAbilityLines(1, 'Player2 draws a card from the deck (Bart Cassidy ability)');
        $this->assertAbilityLines(3, 'Player2 draws a card from the deck (Bart Cassidy ability)');
    }

    public function testWhatTheAnimationReadsStaysWhereItWas(): void
    {
        $this->table(BART_CASSIDY);
        [$saloon] = $this->stackDeck([CARD_SALOON]);

        $this->shoot(2);

        $gained = array_values(array_filter($this->sent, fn(array $n) => $n['type'] === 'cardsGained'));
        $this->assertSame([$this->playerId(2), null], array_column($gained, 'player'));
        foreach ($gained as $notification) {
            $args = $notification['args'];
            $this->assertSame($this->playerId(2), $args['player_id']);
            $this->assertSame([1, LOCATION_DECK, LOCATION_HAND], [$args['amount'], $args['src'], $args['target']]);
        }
        $this->assertSame($saloon, $gained[0]['args']['card']->getId());
        $this->assertSame([$this->playerId(2)], $gained[1]['args']['ignore']);
        $this->assertArrayNotHasKey('card', $gained[1]['args']);
        $this->assertArrayNotHasKey('card', $gained[1]['args']['log_line']['args']);
    }

    public function testSuzyLafayette(): void
    {
        $this->table(WILLY_THE_KID, first: SUZY_LAFAYETTE);
        $this->emptyHand(1);
        [$scope] = $this->give(1, CARD_SCOPE);
        $this->stackDeck([CARD_SALOON]);

        $this->play(1, $scope);

        $this->assertAbilityLines(1, 'You draw Saloon from the deck (Suzy Lafayette ability)');
        $this->assertAbilityLines(2, 'Player1 draws a card from the deck (Suzy Lafayette ability)');
    }

    public function testHerbHunter(): void
    {
        $this->table(HERB_HUNTER);
        $this->hp(4, 1);

        $this->shoot(4);

        $this->assertAbilityLines(2, 'You draw 2 cards from the deck (Herb Hunter ability)');
        $this->assertAbilityLines(1, 'Player2 draws 2 cards from the deck (Herb Hunter ability)');
    }

    #[DataProvider('secondCardsOfBlackJack')]
    public function testBlackJack(?int $event, int $second, array $own, array $others): void
    {
        $this->table(BLACK_JACK, $event);
        $drawn = $this->stackDeck([CARD_GATLING, $second, CARD_SALOON, CARD_PANIC]);

        $this->endTurn(1);

        $this->assertAbilityLines(2, ...array_map(fn(string $line) => "{$line} (Black Jack ability)", $own));
        $this->assertAbilityLines(3, ...array_map(fn(string $line) => "{$line} (Black Jack ability)", $others));
        $cards = count($own) + 1 + ($event === CARD_TRAIN_ARRIVAL ? 1 : 0);
        $this->assertEqualsCanonicalizing(array_slice($drawn, 0, $cards), $this->hand(2));
        $this->assertSame([$drawn[1]], $this->cardsShownToEverybody());
    }

    public static function secondCardsOfBlackJack(): array
    {
        $shown = [['You draw Stagecoach! from the deck'], ['Player2 draws Stagecoach! from the deck']];
        $both = [
            ['You draw Wells Fargo from the deck', 'You draw Saloon from the deck'],
            ['Player2 draws Wells Fargo from the deck', 'Player2 draws a card from the deck'],
        ];

        return [
            'a Spade' => [null, CARD_STAGECOACH, ...$shown],
            'a Heart' => [null, CARD_WELLS_FARGO, ...$both],
            'a Spade, Train Arrival' => [CARD_TRAIN_ARRIVAL, CARD_STAGECOACH, ...$shown],
            'a Heart, Train Arrival' => [CARD_TRAIN_ARRIVAL, CARD_WELLS_FARGO, ...$both],
            'a Heart, Law Of The West' => [CARD_LAW_OF_THE_WEST, CARD_WELLS_FARGO, ...$both],
        ];
    }

    public function testBlackJackStillHasToPlayTheCardHeShowsUnderLawOfTheWest(): void
    {
        $this->table(BLACK_JACK, CARD_LAW_OF_THE_WEST);
        [, $shown] = $this->stackDeck([CARD_GATLING, CARD_WELLS_FARGO, CARD_SALOON]);
        $this->endTurn(1);

        $this->assertRefused(fn() => $this->endTurn(2), \BgaUserException::class);
        $this->play(2, $shown);
        $this->endTurn(2);
    }

    public function testBlackJackTakesHisExtraCardFromTheAbandonedMineToo(): void
    {
        $this->table(BLACK_JACK, CARD_ABANDONED_MINE);
        $discarded = $this->discard(CARD_SALOON, CARD_WELLS_FARGO, CARD_GATLING);

        $this->endTurn(1);

        $this->assertEqualsCanonicalizing($discarded, $this->hand(2));
        $this->assertAbilityLines(
            3,
            'Player2 draws Wells Fargo from the discard pile (Black Jack ability)',
            'Player2 draws Saloon from the discard pile (Black Jack ability)',
        );
    }

    #[DataProvider('drawsOfPhaseOne')]
    public function testADrawOfAnotherNumberOfCards(int $character, int $hp, ?int $event, array $others): void
    {
        $this->table($character, $event);
        $this->hp(2, $hp);
        $this->stackDeck([CARD_GATLING, CARD_STAGECOACH, CARD_SALOON, CARD_PANIC]);

        $this->endTurn(1);

        $this->assertAbilityLines(3, ...$others);
        $this->assertCount(count($others), $this->abilityLines(2));
    }

    public static function drawsOfPhaseOne(): array
    {
        $pete = fn(string $what): string => "Player2 draws {$what} from the deck (Pixie Pete ability)";
        $bill = fn(string $what): string => "Player2 draws {$what} from the deck (Bill Noface ability)";

        return [
            'Pixie Pete' => [PIXIE_PETE, 3, null, [$pete('3 cards')]],
            'Pixie Pete, Law Of The West' => [PIXIE_PETE, 3, CARD_LAW_OF_THE_WEST, [$pete('a card'), $pete('Stagecoach!'), $pete('a card')]],
            'Pixie Pete, Hangover' => [PIXIE_PETE, 3, CARD_HANGOVER, []],
            'Bill Noface' => [BILL_NOFACE, 2, null, [$bill('3 cards')]],
            'Bill Noface, unhurt' => [BILL_NOFACE, 4, null, [$bill('a card')]],
            'Bill Noface, Law Of The West' => [BILL_NOFACE, 1, CARD_LAW_OF_THE_WEST, [$bill('a card'), $bill('Stagecoach!'), $bill('2 cards')]],
            'Bill Noface, Hangover' => [BILL_NOFACE, 2, CARD_HANGOVER, []],
        ];
    }

    #[DataProvider('drawsOfPedroRamirez')]
    public function testPedroRamirez(string $from, array $own, array $others): void
    {
        $this->table(PEDRO_RAMIREZ);
        $this->discard(CARD_DUEL);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => $from]);

        $this->assertAbilityLines(2, ...$own);
        $this->assertAbilityLines(3, ...$others);
    }

    public static function drawsOfPedroRamirez(): array
    {
        return [
            'the discard pile' => [
                LOCATION_DISCARD,
                ['You draw Duel from the discard pile (Pedro Ramirez ability)'],
                ['Player2 draws Duel from the discard pile (Pedro Ramirez ability)'],
            ],
            'the deck' => [LOCATION_DECK, [], []],
        ];
    }

    // ── Cards of somebody else ───────────────────────────────────────────────

    public function testElGringo(): void
    {
        $this->table(EL_GRINGO);
        $this->emptyHand(1);
        $this->give(1, CARD_BEER);

        $this->shoot(2);

        $this->assertAbilityLines(2, 'You stole Beer from Player1 (El Gringo ability)');
        $this->assertAbilityLines(1, 'Player2 stole your Beer (El Gringo ability)');
        $this->assertAbilityLines(3, 'Player2 stole a card from Player1 (El Gringo ability)');
    }

    public function testVultureSam(): void
    {
        $this->table(VULTURE_SAM);
        $this->give(4, CARD_SALOON);
        $this->inPlay(4, CARD_SCOPE);
        $this->hp(4, 1);

        $this->shoot(4);

        $this->assertAbilityLines(
            2,
            'You stole Saloon from Player4 (Vulture Sam ability)',
            'You stole Scope from Player4 (Vulture Sam ability)',
        );
        $this->assertAbilityLines(
            3,
            'Player2 stole a card from Player4 (Vulture Sam ability)',
            'Player2 stole Scope from Player4 (Vulture Sam ability)',
        );
    }

    public function testJesseJones(): void
    {
        $this->table(JESSE_JONES);
        $this->give(3, CARD_BEER);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => (string) $this->playerId(3)]);

        $this->assertAbilityLines(2, 'You stole Beer from Player3 (Jesse Jones ability)');
        $this->assertAbilityLines(3, 'Player2 stole your Beer (Jesse Jones ability)');
        $this->assertAbilityLines(4, 'Player2 stole a card from Player3 (Jesse Jones ability)');
    }

    #[DataProvider('ordinaryDrawsOfJesseJones')]
    public function testJesseJonesDrawsLikeAnybodyFrom(string $pile, ?int $event): void
    {
        $this->table(JESSE_JONES, $event);
        $this->discard(CARD_DUEL, CARD_PANIC);
        $this->endTurn(1);

        $this->actAs(2, 'actDraw', ['selected' => $pile]);

        $this->assertCount(2, $this->hand(2));
        $this->assertNoLog('ability)');
    }

    public static function ordinaryDrawsOfJesseJones(): array
    {
        return ['the deck' => [LOCATION_DECK, null], 'the Abandoned Mine' => [LOCATION_DISCARD, CARD_ABANDONED_MINE]];
    }

    // ── Life points ──────────────────────────────────────────────────────────

    #[DataProvider('lifePointsOfGregDigger')]
    public function testGregDigger(int $hp, array $own, array $others): void
    {
        $this->table(GREG_DIGGER);
        $this->hp(2, $hp);
        $this->hp(4, 1);

        $this->shoot(4);

        $this->assertAbilityLines(2, ...$own);
        $this->assertAbilityLines(3, ...$others);
    }

    public static function lifePointsOfGregDigger(): array
    {
        return [
            'two' => [1, ['You gain 2 life points (Greg Digger ability)'], ['Player2 gains 2 life points (Greg Digger ability)']],
            'one' => [3, ['You gain a life point (Greg Digger ability)'], ['Player2 gains a life point (Greg Digger ability)']],
            'none' => [4, [], []],
        ];
    }

    #[DataProvider('drinksOfTequilaJoe')]
    public function testTequilaJoe(int $card, int $hp, ?int $event, array $own): void
    {
        $this->table(WILLY_THE_KID, $event, first: TEQUILA_JOE);
        $this->hp(1, $hp);
        [$id] = $this->give(1, $card);

        $this->play(1, $id);

        $this->assertAbilityLines(1, ...$own);
    }

    public static function drinksOfTequilaJoe(): array
    {
        return [
            'a Beer' => [CARD_BEER, 2, null, ['You gain 2 life points (Tequila Joe ability)']],
            'a Beer that brings one' => [CARD_BEER, 4, null, []],
            'a Beer during Hangover' => [CARD_BEER, 2, CARD_HANGOVER, []],
            'a Saloon' => [CARD_SALOON, 2, null, []],
        ];
    }

    public function testTequilaJoeSavesHimself(): void
    {
        $this->table(TEQUILA_JOE);
        [$beer] = $this->give(2, CARD_BEER);
        $this->hp(2, 1);
        $this->shoot(2);

        $this->react(2, $beer);

        $this->assertAbilityLines(1, 'Player2 gains 2 life points (Tequila Joe ability)');
    }

    // ── Not from an ability ──────────────────────────────────────────────────

    #[DataProvider('cardsAnybodyPlays')]
    public function testACardNamesNoAbility(int $card, string $log): void
    {
        $this->table(ROSE_DOOLAN, first: BART_CASSIDY);
        $this->hp(1, 2);
        [$id] = $this->give(1, $card);

        $this->play(1, $id);

        $this->assertLog($log);
        $this->assertNoLog('ability)');
    }

    public static function cardsAnybodyPlays(): array
    {
        return [
            'Stagecoach' => [CARD_STAGECOACH, 'Player1 draws 2 cards from the deck'],
            'Beer' => [CARD_BEER, 'Player1 gains a life point'],
        ];
    }

    public function testTheRewardForAnOutlawNamesNoAbility(): void
    {
        $this->table(ROSE_DOOLAN, first: BART_CASSIDY);
        $this->hp(2, 1);

        $this->shoot(2);

        $this->assertLog('Player1 draws 3 cards from the deck');
        $this->assertNoLog('ability)');
    }

    #[DataProvider('ordinaryDrawers')]
    public function testAnOrdinaryPhaseOneNamesNoAbility(int $character, ?int $event): void
    {
        $this->table($character, $event);

        $this->endTurn(1);

        $this->assertLog('Player2 draws 2 cards from the deck');
        $this->assertNoLog('ability)');
    }

    public static function ordinaryDrawers(): array
    {
        return [
            'Rose Doolan' => [ROSE_DOOLAN, null],
            'Black Jack during Hangover' => [BLACK_JACK, CARD_HANGOVER],
            'Pedro Ramirez during Hangover' => [PEDRO_RAMIREZ, CARD_HANGOVER],
        ];
    }

    public function testSidKetchumsLineBeforeSaysItAlready(): void
    {
        $this->table(ROSE_DOOLAN, first: SID_KETCHUM);
        $this->hp(1, 2);

        $this->useAbility(1, ...$this->give(1, CARD_SALOON, CARD_PANIC));

        $this->assertLog('Player1 gains a life point');
        $this->assertNoLog('ability)');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Every hand is empty but for a Missed! of seat 1, without which the turn would end by itself. */
    private function table(int $second, ?int $event = null, int $first = WILLY_THE_KID): void
    {
        $options = array_filter([$first, $second], fn(int $character) => $character >= MOLLY_STARK) === [] ? [] : [OPTION_DODGE_CITY => 1];
        if ($event !== null) {
            $options[OPTION_EXPANSIONS] = $event < CARD_RANCH ? OPTION_HIGH_NOON_ONLY : OPTION_FISTFUL_OF_CARDS_ONLY;
        }
        $this->newGame(options: $options, characters: [1 => $first, 2 => $second, 3 => SLAB_THE_KILLER, 4 => CALAMITY_JANET]);
        foreach (range(1, 4) as $seat) {
            $this->emptyHand($seat);
        }
        $this->give(1, CARD_MISSED);
        if ($event !== null) {
            $this->event($event);
        }
    }

    /** Seat 1 shoots; whoever has a card to answer with doesn't. */
    private function shoot(int $target): void
    {
        [$bang] = $this->give(1, CARD_BANG);
        $this->play(1, $bang, target: $target);
        if ($this->state() === 'react') {
            $this->pass($target);
        }
    }

    private function assertAbilityLines(int $seat, string ...$expected): void
    {
        $this->assertSame($expected, $this->abilityLines($seat), "The log of seat {$seat}");
    }

    private function abilityLines(int $seat): array
    {
        return array_values(array_filter($this->logOf($seat), fn(string $line) => str_ends_with($line, 'ability)')));
    }

    /** What the client writes for this player, in English */
    private function logOf(int $seat): array
    {
        $playerId = $this->playerId($seat);
        $lines = [];
        foreach ($this->sent as $n) {
            if (in_array($n['player'], [null, $playerId], true) && !in_array($playerId, $n['args']['ignore'] ?? [], true) && $n['log'] !== '') {
                $lines[] = self::lineFor($playerId, $n['log'], $n['args']);
            }
        }

        return $lines;
    }

    private static function lineFor(int $playerId, string $log, array $args): string
    {
        $log = ($args['player_id'] ?? null) === $playerId ? $args['msgYou'] ?? $log : $log;

        return preg_replace_callback('/\$\{(\w+)}/', function (array $match) use ($playerId, $args): string {
            $value = $match[1] === 'You' ? 'You' : $args[$match[1]];

            return is_array($value) ? self::lineFor($playerId, $value['log'], $value['args']) : (string) $value;
        }, $log);
    }
}
