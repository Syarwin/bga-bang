<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\States\GameState;
use Bga\Games\Bang\Game;
use BgaTools\Harness\Harness;
use PHPUnit\Framework\TestCase;

/** The random-play bot knows every move: {@see RandomPlayer}. */
final class BotCompletenessTest extends TestCase
{
    use PlaysTheGame;

    /** Sent from any state, so no `possibleactions` names them. */
    private const AT_ANY_TIME = ['actAgreedToDisclaimer', 'actChangePref'];

    public function testTheBotSendsEveryActionOrSaysWhyNot(): void
    {
        $actions = array_values(array_unique(array_merge(self::AT_ANY_TIME, ...array_column($this->states(), 'possibleactions'))));
        $listed = [...RandomPlayer::PLAYED, ...array_keys(RandomPlayer::NOT_PLAYED)];
        sort($actions);
        sort($listed);

        $this->assertSame($actions, $listed, 'RandomPlayer::PLAYED and NOT_PLAYED, against the states');
    }

    public function testTheBotHasAMoveInEveryStatePlayersActIn(): void
    {
        $states = array_keys(array_filter($this->states(), fn(array $state) => ($state['possibleactions'] ?? []) !== []));

        $this->assertEqualsCanonicalizing($states, RandomPlayer::STATES);
    }

    public function testTheBotKnowsEveryWayToTargetACard(): void
    {
        require_once dirname(__DIR__, 3) . '/modules/php/constants.inc.php';
        $types = array_filter(get_defined_constants(true)['user'], fn(string $name) => str_starts_with($name, 'TARGET_'), ARRAY_FILTER_USE_KEY);

        $this->assertEqualsCanonicalizing(array_values($types), RandomPlayer::TARGET_TYPES);
    }

    /** @return array<int, array{possibleactions: list<string>}> */
    private function states(): array
    {
        $this->newGame();

        return $this->h->read(fn(Game $game) => array_map(
            fn(GameState $state) => ['possibleactions' => Harness::possibleActions($state)],
            $game->gamestate->states(),
        ));
    }
}
