<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Managers\Cards;
use Bga\Games\Bang\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Whole games, from the Sheriff's first turn to the end: every number of players with every choice of events. */
final class RestingGameTest extends TestCase
{
    use PlaysWholeGames;

    private const EVENTS = [
        'base game' => [],
        'High Noon' => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY],
        'High Noon, Ghost Town' => [
            OPTION_EXPANSIONS => OPTION_HIGH_NOON_ONLY,
            OPTION_HIGH_NOON_EXPANSION => OPTION_HIGH_NOON_WITH_GHOST_TOWN,
        ],
        'Fistful' => [OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY],
        'Fistful, Dead Man' => [
            OPTION_EXPANSIONS => OPTION_FISTFUL_OF_CARDS_ONLY,
            OPTION_FISTFUL_OF_CARDS_EXPANSION => OPTION_FISTFUL_OF_CARDS_WITH_DEAD_MAN,
        ],
        'both' => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC],
        'both, with ghosts' => [
            OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC,
            OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS,
        ],
        'either' => [OPTION_EXPANSIONS => OPTION_HIGH_NOON_OR_FOC],
        'either, with ghosts' => [
            OPTION_EXPANSIONS => OPTION_HIGH_NOON_OR_FOC,
            OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS,
        ],
    ];

    /**
     * @param array<int, int> $options
     * @param array<int, int> $characters
     */
    #[DataProvider('tables')]
    public function testTheGameReachesItsEnd(int $players, array $options, array $characters): void
    {
        $this->newGame($players, $options, $characters);
        $this->h->keepNotifications = false;
        $this->h->requestSeed = 1;

        // Without events nobody is ever hurt at a table where everybody rests
        $this->playToTheEnd(isShooting: $options === []);

        $this->assertSame(80, $this->h->read(fn() => Cards::countInLocation('%')));
        $this->assertSame($this->expectedScores(), $this->scores());
        foreach (range(1, $players) as $seat) {
            $this->assertCount($players, $this->h->loadPage($this->playerId($seat))['gamedatas']['players']);
        }
    }

    /** @return array<int, int> seat => score */
    private function scores(): array
    {
        return $this->perSeat(fn($player) => $player->getUiData()['score']);
    }

    /** @return array<int, int> seat => 1 for the winners, by who is left */
    private function expectedScores(): array
    {
        $roles = $this->perSeat(fn($player) => $player->getRole());
        $living = $this->h->read(fn() => array_values(Players::getLivingPlayers()->map(fn($player) => $player->getRole())->toArray()));
        $winners = match (true) {
            in_array(SHERIFF, $living, true) => [SHERIFF, DEPUTY],
            $living === [RENEGADE] => [RENEGADE],
            default => [OUTLAW],
        };
        if ($winners === [SHERIFF, DEPUTY]) {
            $this->assertSame([], array_intersect($living, [OUTLAW, RENEGADE]));
        }

        return array_map(fn(int $role) => in_array($role, $winners, true) ? 1 : 0, $roles);
    }

    /** @return array<int, mixed> seat => what `$fn` returns for the player's model */
    private function perSeat(callable $fn): array
    {
        $seats = range(1, $this->h->read(fn() => count(Players::getAll())));

        return array_combine($seats, array_map(fn(int $seat) => $this->player($seat, $fn), $seats));
    }

    /** Characters go round, so that all 16 are played, each in several games. */
    public static function tables(): array
    {
        $tables = [];
        foreach (self::EVENTS as $name => $options) {
            foreach ([4, 5, 6, 7] as $players) {
                $characters = [];
                foreach (range(1, $players) as $seat) {
                    $characters[$seat] = (count($tables) + 3 * $seat) % (LUCKY_DUKE + 1);
                }
                $tables["{$name}, {$players} players"] = [$players, $options, $characters];
            }
        }

        return $tables;
    }
}
