<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Secrets;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Nobody is told a card, a role or a character they may not know: {@see Secrets}, first over whole games, then itself. */
final class HiddenInformationTest extends TestCase
{
    use PlaysWholeGames;

    /** Everybody who draws, takes or flips cards in their own way. */
    private const CHARACTERS = [
        'resting' => [KIT_CARLSON, BLACK_JACK, JESSE_JONES, PEDRO_RAMIREZ, LUCKY_DUKE],
        'fighting' => [JESSE_JONES, LUCKY_DUKE, SUZY_LAFAYETTE, KIT_CARLSON, BLACK_JACK, EL_GRINGO, PEDRO_RAMIREZ],
    ];

    private const EVENTS = [
        'base game' => [],
        'High Noon' => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY],
        'Fistful' => [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY],
        'both, with ghosts' => [
            OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC,
            OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS,
        ],
    ];

    #[DataProvider('games')]
    public function testAWholeGameKeepsItsSecrets(string $style, array $options): void
    {
        $characters = self::CHARACTERS[$style];
        $this->newGame(count($characters), $options, array_combine(range(1, count($characters)), $characters));
        $this->h->keepNotifications = false;
        $this->h->requestSeed = 1;
        $this->watchSecrets(count($characters));

        $this->playToTheEnd(isShooting: $options === [], isFighting: $style === 'fighting');
        $this->assertState('gameEnd');
    }

    public static function games(): array
    {
        $games = [];
        foreach (array_keys(self::CHARACTERS) as $style) {
            foreach (self::EVENTS as $name => $options) {
                $games["{$style}, {$name}"] = [$style, $options];
            }
        }

        return $games;
    }

    public function testCharactersStaySecretUntilEverybodyHasChosen(): void
    {
        $this->chooseCharacters();
        $this->watchSecrets(4, everyPage: true);

        foreach (range(1, 4) as $seat) {
            $offered = $this->h->loadPage($this->playerId($seat))['args']['_private']['characters'];
            $this->h->act($this->playerId($seat), 'actChooseCharacter', ['character' => $offered[$seat % 2]['characterId']]);
        }

        $this->assertNotSame(ST_CHOOSE_CHARACTER, $this->h->stateId());
    }

    public function testACardAGhostPlayedMayBeNamedWhenVultureSamTakesIt(): void
    {
        $this->newGame(
            options: [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY, OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN],
            characters: [1 => VULTURE_SAM],
        );
        $this->emptyHand(2);
        [$bang] = $this->give(1, CARD_BANG);
        $this->hp(2, 1);
        $this->play(1, $bang, target: 2);
        $this->event(CARD_GHOST_TOWN);
        $this->emptyHand(1);
        $this->endTurn(1);
        $this->emptyHand(2);
        [$barrel] = $this->give(2, CARD_BARREL);
        $this->watchSecrets(4);

        $this->play(2, $barrel);

        $this->assertContains($barrel, $this->hand(1));
    }

    /** Looks at what every request sends, and at the page of a spectator and of one player after it. */
    private function watchSecrets(int $players, bool $everyPage = false): void
    {
        $before = Secrets::of($this->h);
        $requests = 0;
        $checkPayloads = $this->h->afterNotifications;
        $this->h->afterNotifications = function (string $label, array $sent) use ($players, $everyPage, $checkPayloads, &$before, &$requests): void {
            $checkPayloads($label, $sent);
            $after = Secrets::of($this->h);
            $leaks = Secrets::inNotifications($sent, $before, $after);
            $seats = $everyPage ? range(1, $players) : [$requests++ % $players + 1];
            foreach ([Secrets::SPECTATOR, ...array_map($this->playerId(...), $seats)] as $viewer) {
                array_push($leaks, ...$after->inPage($viewer, $this->h->loadPage($viewer)));
            }
            $this->assertSame([], $leaks, "Secrets after {$label}");
            $before = $after;
        };
    }

    private function chooseCharacters(): void
    {
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang');
        Watch::over($this->h);
        $this->h->createTable(array_map($this->playerId(...), range(1, 4)), [OPTION_CHOOSE_CHARACTERS => CHARACTERS_CHOOSE]);
    }

    // ── Secrets itself ───────────────────────────────────────────────────────

    public function testALeakIsNoticed(): void
    {
        $this->newGame();
        [$held] = $this->give(2, CARD_BEER);
        [$next] = $this->stackDeck([CARD_BANG]);
        [$scope] = $this->inPlay(3, CARD_SCOPE);
        $card = fn(int $id, int $type): array => ['id' => $id, 'type' => $type, 'color' => 'H', 'value' => '6'];
        $beer = $card($held, CARD_BEER);
        [$one, $two] = [$this->playerId(1), $this->playerId(2)];
        $args = fn(array $args): array => ['active_player' => (string) $two, 'args' => $args];

        $cases = [
            'a card in a hand' => [['H1'], null, 'updateHand', ['card' => $beer]],
            'a card in the deck' => [['H1'], null, 'cardLostToDeck', ['card' => $card($next, CARD_BANG)]],
            'a card in play' => [[], null, 'message', ['card' => $card($scope, CARD_SCOPE)]],
            'to its owner' => [[], $two, 'updateHand', ['card' => $beer]],
            'to somebody else' => [['H1'], $one, 'updateHand', ['card' => $beer]],
            'kept for the log' => [['H1'], null, 'message', ['preserve' => [2 => $beer]]],
            'the card that was played' => [[], null, 'gameStateChange', $args(['src' => $beer])],
            'drawn, shown by nobody' => [['H1'], null, 'cardsGained', ['card' => $beer, 'src' => 'deck', 'amount' => 1, 'player_id' => $two]],
            'in the line inside another' => [['H1'], null, 'updateHand', ['log_line' => ['log' => '${card_name}', 'args' => ['card' => $beer]]]],
            'an option' => [['H1'], null, 'gameStateChange', $args(['cards' => [['id' => $held, 'options' => null]]])],
            'an option of the active player' => [[], null, 'gameStateChange', $args(['_private' => ['active' => ['cards' => [$beer]]]])],
            'an option of another player' => [['H1'], null, 'gameStateChange', $args(['_private' => [$one => ['cards' => [$beer]]]])],
            'a bare id' => [['H1'], null, 'gameStateChange', $args(['targetCardId' => $held])],
            'a number nobody knows' => [['H4'], null, 'message', ['chosenId' => $held]],
            'a role' => [['H2'], null, 'updatePlayers', ['players' => [$two => ['id' => $two, 'handCount' => 5, 'role' => OUTLAW]]]],
            'a role by name' => [['H2'], null, 'updatePlayers', ['player_id' => $two, 'role_name' => 'Outlaw']],
            'the role of the Sheriff' => [[], null, 'updatePlayers', ['player_id' => $one, 'role_name' => 'Sheriff']],
            'a character not chosen' => [['H3'], null, 'characterChosen', ['player_id' => $two, 'character' => ['characterId' => LUCKY_DUKE]]],
        ];
        $now = Secrets::of($this->h);
        foreach ($cases as $name => [$rules, $receiver, $type, $sent]) {
            $leaks = Secrets::inNotifications([['player' => $receiver, 'type' => $type, 'log' => '', 'args' => $sent]], $now, $now);
            $this->assertSame($rules, self::rules($leaks), $name);
        }

        $page = $this->h->loadPage($two);
        $this->assertSame([], $now->inPage($two, $page));
        $this->assertSame(['H1', 'H2'], self::rules($now->inPage($one, $page)));
    }

    public function testGeneralStoreLaysItsCardsFaceUp(): void
    {
        $this->newGame();
        [$held] = $this->give(2, CARD_BEER);
        $now = Secrets::of($this->h);
        $card = ['id' => $held, 'type' => CARD_BEER, 'color' => 'H', 'value' => '6'];
        $taken = ['player' => null, 'type' => 'updateHand', 'log' => '', 'args' => ['card' => $card]];
        $laidOut = fn(string $src): array => [
            'player' => null,
            'type' => 'gameStateChange',
            'log' => '',
            'args' => ['id' => ST_SELECT_CARD, 'args' => ['cards' => [$card], 'src' => $src]],
        ];

        $this->assertSame([], Secrets::inNotifications([$laidOut('General Store'), $taken], $now, $now));
        $this->assertSame(['H1'], self::rules(Secrets::inNotifications([$laidOut('Kit Carlson'), $taken], $now, $now)));
    }

    public function testARoleOnceShownStaysShown(): void
    {
        $this->newGame();
        $two = $this->playerId(2);
        $this->emptyHand(2);
        $alive = Secrets::of($this->h);
        $this->h->arrange(fn() => Db::query("UPDATE `player` SET `player_unconscious` = 1 WHERE `player_id` = {$two}"));
        $ghost = Secrets::of($this->h);
        $told = [['player' => null, 'type' => 'updatePlayers', 'log' => '', 'args' => ['player_id' => $two, 'role_name' => 'Outlaw']]];

        $this->assertSame([], Secrets::inNotifications($told, $ghost, $alive));
        $this->assertSame(['H2'], self::rules(Secrets::inNotifications($told, $alive, $alive)));
    }

    public function testACharacterChosenEarlyIsNoticed(): void
    {
        $this->chooseCharacters();
        $now = Secrets::of($this->h);
        $two = $this->playerId(2);
        $page = $this->h->loadPage($two);

        $this->assertSame([], $now->inPage($two, $page));
        $this->assertContains('H3', self::rules($now->inPage($this->playerId(1), $page)));
    }

    /** Returns the ids of the rules broken */
    private static function rules(array $leaks): array
    {
        $rules = array_values(array_unique(array_map(fn(string $leak) => strstr($leak, ':', true), $leaks)));
        sort($rules);

        return $rules;
    }
}
