<?php
declare(strict_types=1);

namespace BgaTools\Tests\Bot;

use BgaTools\Bot\BotRuns;
use BgaTools\Bot\Share;
use BgaTools\Tests\Game\RandomPlayTest;
use PHPUnit\Framework\TestCase;

/** `botfarm.json` against the game: a copied repository keeps the old game's names in it. */
final class BotManifestTest extends TestCase
{
    private array $manifest;

    protected function setUp(): void
    {
        $this->manifest = json_decode((string) file_get_contents(BotRuns::root() . '/botfarm.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testItIsThisGames(): void
    {
        $this->assertSame(1, preg_match('/^namespace Bga\\\\Games\\\\(\w+);/m', (string) file_get_contents(BotRuns::root() . '/modules/php/Game.php'), $m));
        $game = strtolower($m[1]);

        $this->assertSame($game, $this->manifest['name']);
        // The farm does not refuse a prefix two games share, and they would drop each other's tables
        $this->assertSame("bga_harness_{$game}_bot", $this->manifest['bot']['schema_prefix']);
    }

    public function testEveryKnobMayBeSentToTheFarm(): void
    {
        // A knob in a failure's replay line that is missing here stops `farm cluster replay`
        $this->assertSame([], array_diff(array_keys(Share::DEFAULTS), $this->manifest['bot']['env_allowed']));
    }

    public function testAnImportedGameHasTheDataOfTheTest(): void
    {
        $fields = (new \ReflectionMethod(RandomPlayTest::class, 'fields'))->invoke(null);

        $this->assertSame(['seed', ...$fields], $this->manifest['results']['import']['data']);
    }

    public function testItIsNeverUploadedToBga(): void
    {
        $deployment = BotRuns::root() . '/.idea/deployment.xml';
        if (!is_file($deployment)) {
            $this->markTestSkipped('no PhpStorm deployment here');
        }
        $this->assertMatchesRegularExpression('/exclude="([^"]*;)?botfarm\.json[;"]/', (string) file_get_contents($deployment));
    }
}
