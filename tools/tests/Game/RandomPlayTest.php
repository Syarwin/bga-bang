<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\Table;
use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\EventCards;
use Bga\Games\Bang\Managers\Players;
use BgaTools\Bot\Bot;
use BgaTools\Bot\BotTestCase;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Secrets;
use BgaTools\Tests\Game\Checks\Watch;

/** The random-play bot's games: {@see BotTestCase} plays them, this says what they are. */
class RandomPlayTest extends BotTestCase
{
    private const FIRST_PLAYER = 2001;

    /** By name: the event expansions, with all of their cards. */
    private const EXPANSIONS = [
        'base' => [],
        'noon' => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY, OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN],
        'fistful' => [
            OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY,
            OPTION_FISTFUL_OF_CARDS_EXPANSION => OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN,
        ],
        'both' => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC, OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS],
    ];

    /** Dodge City goes with each of them: `dodge`, `dodge-noon`... */
    private const DODGE_CITY = 'dodge';

    private const CHOICES = ['random' => CHARACTERS_RANDOM, 'choose' => CHARACTERS_CHOOSE];

    /** A turn that takes this many requests goes round in circles. */
    private const MAX_REQUESTS_OF_A_TURN = 200;

    /** One request in this many is checked for secrets told: it takes two page loads. */
    private const SECRETS_SAMPLE = 10;

    /**
     * How often each card was played or flipped for its effect, and how many turns each character and event saw.
     *
     * @var array{cards: array<string, int>, characters: array<string, int>, events: array<int, int>}
     */
    private array $counted = ['cards' => [], 'characters' => [], 'events' => []];

    protected static function fields(): array
    {
        return ['players', 'expansion', 'choice'];
    }

    protected static function gamesOf(int $seed): iterable
    {
        // The farm lists the games without the test bootstrap
        require_once dirname(__DIR__, 3) . '/modules/php/constants.inc.php';
        foreach ([4, 5, 6, 7] as $players) {
            foreach (self::expansions() as $expansion) {
                foreach (['random', 'choose'] as $choice) {
                    yield "{$players}p {$expansion} {$choice}" => [$players, $expansion, $choice];
                }
            }
        }
    }

    private static function expansions(): array
    {
        $events = array_keys(self::EXPANSIONS);

        return [...$events, ...array_map(fn(string $name) => $name === 'base' ? self::DODGE_CITY : self::DODGE_CITY . "-{$name}", $events)];
    }

    private static function hasDodgeCity(string $expansion): bool
    {
        return str_starts_with($expansion, self::DODGE_CITY);
    }

    protected function seats(array $game): array
    {
        return range(self::FIRST_PLAYER, self::FIRST_PLAYER + $game['players'] - 1);
    }

    protected function options(array $game): array
    {
        [$first, $second] = $this->pair($game);
        $isDodgeCity = self::hasDodgeCity($game['expansion']);
        $events = $isDodgeCity ? (substr($game['expansion'], strlen(self::DODGE_CITY) + 1) ?: 'base') : $game['expansion'];

        return [OPTION_CHOOSE_CHARACTERS => self::CHOICES[$game['choice']], OPTION_CHAR_1 => $first, OPTION_CHAR_2 => $second]
            + ($isDodgeCity ? [OPTION_DODGE_CITY => 1] : [])
            + self::EXPANSIONS[$events];
    }

    /**
     * Two characters dealt at this table whatever the chance, so that every two meet: each game of each seed takes the
     * next pair of the list, which is gone through in 4 seeds, with Dodge City in 15.
     */
    private function pair(array $game): array
    {
        $isDodgeCity = self::hasDodgeCity($game['expansion']);
        $last = $isDodgeCity ? GREG_DIGGER : LUCKY_DUKE;
        $pairs = [];
        foreach (range(PAUL_REGRET, $last) as $first) {
            foreach ($first === $last ? [] : range($first + 1, $last) as $second) {
                $pairs[] = [$first, $second];
            }
        }
        $names = array_keys(array_filter(
            iterator_to_array(self::gamesOf($this->seed)),
            fn(array $other) => self::hasDodgeCity($other[1]) === $isDodgeCity,
        ));
        $index = array_search("{$game['players']}p {$game['expansion']} {$game['choice']}", $names, true);

        return $pairs[($this->seed * count($names) + $index) % count($pairs)];
    }

    protected function newHarness(): Harness
    {
        $h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang');
        $this->counted = ['cards' => [], 'characters' => [], 'events' => []];
        Watch::over($h);
        $this->watchTurns($h);
        $this->watchSecrets($h);
        $this->countCards($h);

        return $h;
    }

    protected function newBot(int $seed): Bot
    {
        return new RandomPlayer($seed, $this->pair($this->game));
    }

    protected function maxMoves(array $game): int
    {
        return 3000;
    }

    protected function reached(Table $game, bool $ended): array
    {
        $round = (int) json_decode((string) Db::value("SELECT `value` FROM `global_variables` WHERE `name` = 'roundNumber'"));

        return ['round' => $round, 'end' => $ended ? self::winners() : null];
    }

    protected function logged(): array
    {
        $labelled = fn(array $classes, array $counts): array => array_combine(
            $classes,
            array_map(fn(int $type) => $counts[$type] ?? 0, array_keys($classes)),
        );
        $inGame = array_flip(array_map('intval', array_column(Db::rows('SELECT `type` FROM `events`'), 'type')));

        return [
            // A card no game counts is one nobody could play: `never-run.txt` lists those
            'cards' => array_replace(array_fill_keys(Cards::$classes, 0), $this->counted['cards']),
            'characters' => array_replace(array_fill_keys(Players::$classes, 0), $this->counted['characters']),
            'events' => $labelled(array_intersect_key(EventCards::$classes, $inGame), $this->counted['events']),
        ];
    }

    protected function quitLatest(array $game): ?int
    {
        return 30 * $game['players'];
    }

    protected function finalProgression(): ?int
    {
        // It counts lost life points, and the winners keep theirs
        return null;
    }

    protected function isSilent(string $action): bool
    {
        return $action === 'actAgreedToDisclaimer';
    }

    private static function winners(): string
    {
        $living = array_map('intval', array_column(
            Db::rows('SELECT `player_role` FROM `player` WHERE `player_eliminated` = 0 AND `player_hp` > 0'),
            'player_role',
        ));

        return match (true) {
            in_array(SHERIFF, $living, true) => 'sheriff',
            $living === [RENEGADE] => 'renegade',
            default => 'outlaws',
        };
    }

    private function watchTurns(Harness $h): void
    {
        $turn = null;
        $requests = 0;
        $check = $h->afterRequest;
        $h->afterRequest = function (string $label) use ($check, &$turn, &$requests): void {
            $check($label);
            // Every turn has its own row of rules
            $now = Db::value('SELECT MAX(`id`) FROM `rules`');
            if ($now !== $turn && $now !== null) {
                $this->countTurn();
            }
            $requests = $now === $turn ? $requests + 1 : 1;
            $turn = $now;
            $this->assertLessThanOrEqual(self::MAX_REQUESTS_OF_A_TURN, $requests, "{$label}: the turn does not end");
        };
    }

    private function countTurn(): void
    {
        $character = (int) Db::value(
            'SELECT `player_character` FROM `player` WHERE `player_id` = (SELECT `player_id` FROM `rules` ORDER BY `id` DESC LIMIT 1)',
        );
        self::tally($this->counted['characters'], Players::$classes[$character]);
        $event = Db::value("SELECT `type` FROM `events` WHERE `card_location` = 'eventDiscard' ORDER BY `card_state` DESC LIMIT 1");
        if ($event !== null) {
            self::tally($this->counted['events'], (int) $event);
        }
    }

    private function countCards(Harness $h): void
    {
        $check = $h->afterNotifications;
        $h->afterNotifications = function (string $label, array $sent) use ($check): void {
            $check($label, $sent);
            foreach ($sent as $notification) {
                $args = $notification['args'];
                $card = match ($notification['type']) {
                    'cardPlayed' => self::isForItsEffect($notification)
                        ? Cards::$classes[json_decode(json_encode($args['card']), true)['type']] ?? null
                        : null,
                    // Jail, Dynamite and Barrel work by a flip; the other flips are a character's or an event's
                    'flipCard' => in_array($args['src_name'], Cards::$classes, true) ? $args['src_name'] : null,
                    default => null,
                };
                if ($card !== null) {
                    self::tally($this->counted['cards'], $card);
                }
            }
        };
    }

    /** Not a green card that is only put in play, nor any card of Elena Fuente's used as a Missed! */
    private static function isForItsEffect(array $cardPlayed): bool
    {
        return !($cardPlayed['args']['isWaiting'] ?? false) && !str_contains($cardPlayed['log'], 'as a Missed!');
    }

    private static function tally(array &$counts, int|string $what): void
    {
        $counts[$what] = ($counts[$what] ?? 0) + 1;
    }

    private function watchSecrets(Harness $h): void
    {
        $before = null;
        $requests = 0;
        $check = $h->afterNotifications;
        $h->afterNotifications = function (string $label, array $sent) use ($h, $check, &$before, &$requests): void {
            $check($label, $sent);
            $requests++;
            if ($before !== null) {
                $after = Secrets::of($h);
                $leaks = Secrets::inNotifications($sent, $before, $after);
                // The spectator and one of the first four seats in turn
                $seat = self::FIRST_PLAYER + intdiv($requests, self::SECRETS_SAMPLE) % 4;
                foreach ([Secrets::SPECTATOR, $seat] as $viewer) {
                    array_push($leaks, ...$after->inPage($viewer, $h->loadPage($viewer)));
                }
                $this->assertSame([], $leaks, "Secrets after {$label}");
                $before = null;
            }
            if ($requests % self::SECRETS_SAMPLE === self::SECRETS_SAMPLE - 1) {
                $before = Secrets::of($h);
            }
        };
    }
}
