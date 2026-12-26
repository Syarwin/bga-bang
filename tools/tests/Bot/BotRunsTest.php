<?php
declare(strict_types=1);

namespace BgaTools\Tests\Bot;

use BgaTools\Bot\BotCoverage;
use BgaTools\Bot\BotRuns;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BotRunsTest extends TestCase
{
    use InAScratchLog;

    public function testAGameIsLoggedWithItsFieldsAndItsFailureInAFile(): void
    {
        $entry = fn(int $seed, ?string $failure) => BotRuns::entry("1p×2 a/b, seed {$seed}", ['players' => 1, 'variant' => 'a/b'], $seed, ['moves' => 7, 'cards' => ['Axe' => 1]], $failure);
        BotRuns::record('1p×2 a/b, seed 1', $entry(1, null), null);
        BotRuns::record('1p×2 a/b, seed 2', $entry(2, "broken\nin detail"), "broken\nin detail");

        [$passed, $failed] = iterator_to_array(BotRuns::each(), false);
        $this->assertSame(['players' => 1, 'variant' => 'a/b', 'seed' => 1, 'moves' => 7, 'cards' => ['Axe' => 1], 'result' => 'pass', 'failure' => null, 'file' => null], array_slice($passed, 3));
        $this->assertSame(['fail', 'broken', "{$this->dir}/failures/1p-2-a-b-seed-2-test.txt"], [$failed['result'], $failed['failure'], $failed['file']]);
        $this->assertStringEqualsFile($failed['file'], "broken\nin detail");
        $this->assertArrayNotHasKey('cards', BotRuns::games()[0]);
        $this->assertSame([], BotRuns::games('another run'));
        $this->assertSame([3, 4], BotRuns::newSeeds(2));
    }

    public function testCardsNoGameUsed(): void
    {
        $this->assertSame(['Rope', 'Saw'], BotCoverage::unusedCards([['cards' => ['Saw' => 0, 'Axe' => 1]], ['cards' => ['Axe' => 0, 'Rope' => 0]]]));
        $this->assertNull(BotCoverage::unusedCards([['moves' => 3]]));
    }

    public function testNoLogYet(): void
    {
        $this->assertSame([], BotRuns::games());
        $this->assertSame([1, 2], BotRuns::newSeeds(2));
    }

    public function testSeeds(): void
    {
        $this->assertSame([1, 2, 3, 7], BotRuns::parseSeeds('1-3, 7'));
    }

    #[TestWith(['new:5'])]
    #[TestWith(['5-1'])]
    #[TestWith([''])]
    public function testBadSeeds(string $spec): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BotRuns::parseSeeds($spec);
    }

    public function testTheReplayLine(): void
    {
        $this->assertSame(
            "BOT_SEEDS=7 BOT_BRANCH=1 BOT_QUIT=0 XDEBUG_MODE=off vendor/bin/phpunit -c tools/tests/phpunit.xml --group bot --filter '2p \\(solo\\), seed 7$'",
            BotRuns::replayCommand('2p (solo), seed 7', 7, ['BOT_BRANCH' => 1, 'BOT_QUIT' => 0]),
        );
    }

    public function testTheCodeIsTheCommitWhenTheFarmDoesNotNameIt(): void
    {
        putenv('BOT_CODE');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{10}(\+[0-9a-f]{8})?$/', BotRuns::code());
    }
}
