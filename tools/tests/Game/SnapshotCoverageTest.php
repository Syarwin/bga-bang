<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Bang\Game;
use BgaTools\Harness\Db;
use PHPUnit\Framework\TestCase;

/** Every move a player makes can be taken back in Studio: each action stores a snapshot before anything else. */
final class SnapshotCoverageTest extends TestCase
{
    use PlaysTheGame;

    /** What a player chooses about themselves, which is no move of the game. */
    private const NO_MOVES = ['actAgreedToDisclaimer', 'actChangePref'];

    public function testEveryActionBeginsWithASnapshot(): void
    {
        $this->newGame();

        $without = [];
        foreach ($this->actions() as $method) {
            if (in_array($method->name, self::NO_MOVES, true)) {
                continue;
            }
            $lines = file($method->getFileName());
            $source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
            // The client version check only refuses, so it may come first
            $checks = ['$this->checkClientVersion($clientVersion);', '$this->game->checkClientVersion($clientVersion);'];
            $body = str_replace($checks, '', substr($source, strpos($source, "{\n") + 2));
            if (!str_starts_with(ltrim($body), 'Snapshots::take();')) {
                $without[] = $method->name;
            }
        }

        $this->assertSame([], $without);
    }

    /** @return list<\ReflectionMethod> every `act*` of the game and of its state classes */
    private function actions(): array
    {
        $classes = $this->h->read(fn(Game $game) => array_map(fn($state) => $state::class, $game->gamestate->states()));
        $actions = [];
        foreach ([Game::class, ...$classes] as $class) {
            foreach ((new \ReflectionClass($class))->getMethods() as $method) {
                if (preg_match('/^act[A-Z]/', $method->name)) {
                    $actions[] = $method;
                }
            }
        }

        return $actions;
    }

    public function testNoGameCodeCallsAnAction(): void
    {
        $calls = [];
        $files = new \RegexIterator(
            new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/modules/php')),
            '/\.php$/',
        );
        foreach ($files as $file) {
            // One click takes one snapshot: a state or another action calling an action would take a second
            preg_match_all('/(?:->|::)(act[A-Z]\w*)\(/', file_get_contents($file->getPathname()), $matches);
            array_push($calls, ...$matches[1]);
        }

        $this->assertSame([], $calls);
    }

    public function testEveryMoveLeavesOneSnapshot(): void
    {
        $this->environment = 'studio';
        $this->newGame();
        $this->emptyHand(1);
        $this->emptyHand(2);
        [$bang] = $this->give(1, CARD_BANG, CARD_BEER);
        $this->give(2, CARD_MISSED);
        $before = $this->snapshots();

        $this->play(1, $bang, target: 2);
        $this->pass(2);
        $this->endTurn(1);

        $this->assertSame($before + 3, $this->snapshots());
    }

    public function testARefusedMoveLeavesNone(): void
    {
        $this->environment = 'studio';
        $this->newGame();
        $before = $this->snapshots();

        $this->assertRefused(fn() => $this->play(1, 999));

        $this->assertSame($before, $this->snapshots());
    }

    private function snapshots(): int
    {
        return (int) Db::value('SELECT COUNT(*) FROM `bang_snapshot`');
    }
}
