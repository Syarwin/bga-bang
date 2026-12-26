<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\Table;
use BgaTools\Bot\Share;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;

/** A whole game of random moves for each seed of `BOT_SEEDS` (`7`, `1-20`). Not in `composer test`: group `bot`. */
final class RandomPlayTest extends TestCase
{
    use PlaysTheGame;

    private const MAX_MOVES = 3000;

    /** The chance, at each move, that somebody quits. */
    private const QUIT = 0.001;

    /** A known bug: quitting here leaves cards in the selection or the game without an end. They play on themselves. */
    private const NO_ZOMBIE = [ST_SELECT_CARD, ST_REACT_BEER, ST_PRE_ELIMINATE, ST_VICE_PENALTY];

    private const OPTIONS = [
        OPTION_CHOOSE_CHARACTERS => CHARACTERS_CHOOSE,
        OPTION_EXPANSIONS => OPTION_HIGH_NOON_AND_FOC,
        OPTION_HIGH_NOON_AND_FOC_EXPANSION => OPTION_BOTH_EVENTS_WITH_GHOSTS,
    ];

    #[Group('bot')]
    #[DataProvider('seeds')]
    public function testARandomGameEndsClean(int $seed): void
    {
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Bang');
        Watch::over($this->h);
        $this->h->keepNotifications = false;
        // Five players: the fewest with a Deputy, so the Sheriff can be punished for killing one
        $seats = [1, 2, 3, 4, 5];
        $this->h->createTable(array_map($this->playerId(...), $seats), self::OPTIONS, $seed);
        $bot = new RandomPlayer($seed);
        $quitting = Share::random('quit', $seed, []);
        $hasQuitter = false;

        $moves = [];
        try {
            while ($this->h->stateId() !== ST_GAME_END) {
                $this->assertLessThan(self::MAX_MOVES, count($moves), 'The game never ends');
                $stateId = $this->h->stateId();
                $active = $this->h->read(fn(Table $game) => array_map('intval', $game->gamestate->getActivePlayerList()));
                if (!$hasQuitter && $quitting->nextFloat() < self::QUIT) {
                    $hasQuitter = true;
                    $this->quit($quitting->getInt(0, 4) + self::FIRST_PLAYER);
                    $moves[] = 'somebody quits';
                }
                $zombie = in_array($stateId, self::NO_ZOMBIE, true) ? null : array_find($active, fn(int $id) => $this->isZombie($id));
                if ($zombie !== null) {
                    $moves[] = "{$zombie} [{$stateId}] zombie";
                    $this->h->zombie($zombie);
                    continue;
                }
                $move = $bot->next($stateId, $active, $this->h->loadPage(...));
                $moves[] = sprintf('%d [%d] %s %s', $move['player'], $stateId, $move['action'], json_encode($move['args']));
                $this->h->act($move['player'], $move['action'], $move['args']);
            }
        } catch (\Throwable $e) {
            // What the checks found is in the diff of the assertion, not in its message
            $what = $e instanceof ExpectationFailedException ? $e->getMessage() . $e->getComparisonFailure()?->getDiff() : (string) $e;
            $this->fail(sprintf("Seed %d, move %d: %s\n\n%s", $seed, count($moves), $what, implode("\n", array_slice($moves, -20))));
        }
        $this->assertNotEmpty($moves);
    }

    public static function seeds(): iterable
    {
        $spec = getenv('BOT_SEEDS') ?: '1';
        [$first, $last] = explode('-', $spec) + [1 => $spec];
        foreach (range((int) $first, (int) $last) as $seed) {
            yield "seed {$seed}" => [$seed];
        }
    }

    private function quit(int $playerId): void
    {
        $this->h->arrange(function (Table $game) use ($playerId): void {
            Db::query("UPDATE `player` SET `player_zombie` = 1 WHERE `player_id` = {$playerId}");
            $game->reloadPlayersBasicInfos();
        });
    }

    private function isZombie(int $playerId): bool
    {
        return $this->h->read(fn() => (int) Db::value("SELECT `player_zombie` FROM `player` WHERE `player_id` = {$playerId}") === 1);
    }
}
