<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Game;
use PHPUnit\Framework\TestCase;

/** An action that doesn't take the client's version lets an old page play on. */
final class ClientVersionTest extends TestCase
{
    use PlaysTheGame;

    public function testEveryActionTakesTheClientVersion(): void
    {
        $without = [];
        $this->newGame();
        $classes = $this->h->read(fn(Game $game) => array_map(fn($state) => $state::class, $game->gamestate->states()));
        $methods = array_merge(...array_map(
            fn(string $class) => (new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC),
            [Game::class, ...$classes],
        ));
        foreach ($methods as $method) {
            $names = array_map(fn(\ReflectionParameter $p) => $p->getName(), $method->getParameters());
            if (preg_match('/^act[A-Z]/', $method->getName()) && !in_array('clientVersion', $names, true)) {
                $without[] = $method->getName();
            }
        }

        self::assertSame([], $without);
    }

    public function testClientAndServerAgree(): void
    {
        $constants = file_get_contents(dirname(__DIR__, 3) . '/src/ts/constants.ts');

        self::assertStringContainsString('CLIENT_VERSION = ' . \CLIENT_VERSION . ';', $constants);
    }
}
