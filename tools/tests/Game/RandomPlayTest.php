<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\Table;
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

    /** By name: the expansions, with all of their cards. */
    private const EVENTS = [
        'base' => [],
        'noon' => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY, OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN],
        'fistful' => [
            OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY,
            OPTION_FISTFUL_OF_CARDS_EXPANSION => OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN,
        ],
        'both' => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC, OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS],
    ];

    private const CHOICES = ['random' => CHARACTERS_RANDOM, 'choose' => CHARACTERS_CHOOSE];

    /** A turn that takes this many requests goes round in circles. */
    private const MAX_REQUESTS_OF_A_TURN = 200;

    /** One request in this many is checked for secrets told: it takes two page loads. */
    private const SECRETS_SAMPLE = 10;

    /** A known bug: quitting here leaves cards in the selection or the game without an end. */
    private const NO_ZOMBIE = [ST_SELECT_CARD, ST_REACT_BEER, ST_PRE_ELIMINATE, ST_VICE_PENALTY];

    protected static function fields(): array
    {
        return ['players', 'events', 'choice'];
    }

    protected static function gamesOf(int $seed): iterable
    {
        foreach ([4, 5, 6, 7] as $players) {
            foreach (['base', 'noon', 'fistful', 'both'] as $events) {
                foreach (['random', 'choose'] as $choice) {
                    yield "{$players}p {$events} {$choice}" => [$players, $events, $choice];
                }
            }
        }
    }

    protected function seats(array $game): array
    {
        return range(self::FIRST_PLAYER, self::FIRST_PLAYER + $game['players'] - 1);
    }

    protected function options(array $game): array
    {
        return [OPTION_CHOOSE_CHARACTERS => self::CHOICES[$game['choice']]] + self::EVENTS[$game['events']];
    }

    protected function newHarness(): Harness
    {
        $h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang');
        Watch::over($h);
        $this->watchTurns($h);
        $this->watchSecrets($h);

        return $h;
    }

    protected function newBot(int $seed): Bot
    {
        return new RandomPlayer($seed);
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

    protected function quitterStillPlays(int $stateId): bool
    {
        return in_array($stateId, self::NO_ZOMBIE, true);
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
            $requests = $now === $turn ? $requests + 1 : 1;
            $turn = $now;
            $this->assertLessThanOrEqual(self::MAX_REQUESTS_OF_A_TURN, $requests, "{$label}: the turn does not end");
        };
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
