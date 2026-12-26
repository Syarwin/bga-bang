<?php
declare(strict_types=1);

namespace BgaTools\Tests\Bot;

use BgaTools\Bot\Share;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ShareTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('BOT_BRANCH');
    }

    public function testALargerShareKeepsEveryGameASmallerOnePicked(): void
    {
        $picked = fn(string $share) => array_filter(range(1, 400), function (int $seed) use ($share): bool {
            putenv("BOT_BRANCH={$share}");

            return Share::picks('BOT_BRANCH', $seed, ['players' => 3]);
        });

        $this->assertSame([], $picked('0'));
        $this->assertCount(400, $picked('1'));
        $quarter = $picked('');
        $this->assertEqualsWithDelta(100, count($quarter), 40);
        $this->assertSame([], array_diff($quarter, $picked('0.5')));
    }

    public function testPurposesAndGamesDrawApart(): void
    {
        $draw = fn(string $purpose, int $seed, array $game) => Share::random($purpose, $seed, $game)->getInt(0, PHP_INT_MAX);

        $this->assertSame($draw('bot', 1, ['players' => 2]), $draw('bot', 1, ['players' => 2]));
        $this->assertCount(4, array_unique([
            $draw('bot', 1, ['players' => 2]), $draw('BOT_QUIT', 1, ['players' => 2]), $draw('bot', 2, ['players' => 2]), $draw('bot', 1, ['players' => 3]),
        ]));
    }

    #[TestWith(['0,5'])]
    #[TestWith(['1.5'])]
    #[TestWith(['-1'])]
    #[TestWith(['yes'])]
    public function testABadShareStopsTheRun(string $share): void
    {
        putenv("BOT_BRANCH={$share}");
        $this->expectExceptionMessage("BOT_BRANCH={$share}: a share of the games, from 0 to 1");
        Share::checkAll();
    }
}
