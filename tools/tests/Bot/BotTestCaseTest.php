<?php
declare(strict_types=1);

namespace BgaTools\Tests\Bot;

use BgaTools\Bot\BotRuns;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;

final class BotTestCaseTest extends TestCase
{
    use InAScratchLog;

    private const GAME = ['players' => 4, 'expansion' => 'base', 'choice' => 'random'];

    public function testASeedReplaysTheSameGame(): void
    {
        $this->knobs();
        $this->play();
        $this->play();
        $this->play(seed: 2);

        [$first, $again, $other] = $this->log();
        unset($first['time'], $again['time']);
        $this->assertSame($first, $again);
        $this->assertSame([4, 'base', 'random', 1, 'pass'], [$first['players'], $first['expansion'], $first['choice'], $first['seed'], $first['result']]);
        $this->assertContains($first['end'], ['sheriff', 'outlaws', 'renegade']);
        $this->assertSame(2, $other['seed']);
    }

    public function testABrokenRuleIsFiledWithItsIdAndAReplayLine(): void
    {
        $this->knobs();
        $results = $this->onTheFarm();
        $shown   = $this->playAndFail('rule');

        $this->assertStringContainsString('P9: 3 cards too many', $shown);
        $failure = $this->results($results)[0]['failure'];
        $this->assertSame(['validate', 'P9'], [$failure['kind'], $failure['check']]);
        $this->assertStringContainsString('Replay: BOT_SEEDS=1 BOT_QUIT=0 ', $failure['text']);
        $this->assertSame([], $this->log(), 'the farm writes the log itself');
    }

    public function testARefusedMoveIsAnException(): void
    {
        $this->knobs();
        $this->playAndFail('refused');

        [$entry] = $this->log();
        $this->assertStringContainsString('actEndTurn is not a possible action', $entry['failure']);
        $file = file_get_contents($entry['file']);
        $this->assertStringContainsString('1. ', $file);
        $this->assertStringContainsString('actEndTurn []', $file);
    }

    public function testAGameThatNeverEndsIsStuck(): void
    {
        $this->knobs();
        $results = $this->onTheFarm();
        $this->playAndFail('endless');

        $this->assertSame('stuck', $this->results($results)[0]['failure']['kind']);
    }

    public function testAPlayerQuitsAndTheOthersFinishTheGame(): void
    {
        $this->knobs(quit: 1);
        foreach (range(1, 6) as $seed) {
            $this->play(seed: $seed);
        }

        $log = $this->log();
        $this->assertSame(array_fill(0, 6, 'pass'), array_column($log, 'result'));
        $this->assertContains(true, array_column($log, 'quit'));
    }

    public function testWhatWasArrangedIsLogged(): void
    {
        $this->knobs();
        $this->play('arranged');

        $this->assertSame(['four of a kind'], array_column($this->log(), 'arranged'));
    }

    public function testAStoppedRunSkipsItsGames(): void
    {
        $this->knobs();
        mkdir($this->dir);
        touch(BotRuns::stopFile());
        try {
            $this->play();
            $this->fail('the game was played');
        } catch (SkippedTest) {
            $this->assertSame([], $this->log());
        } finally {
            unlink(BotRuns::stopFile());
        }
    }

    public function testTheListOfGames(): void
    {
        putenv('BOT_SEEDS=3-4');
        $games = iterator_to_array(SabotagedPlay::games());

        $this->assertSame([3, 4, 'base', 'random'], $games['4p base random, seed 3']);
        $this->assertCount(64, $games);
    }

    private function knobs(float $quit = 0): void
    {
        putenv("BOT_QUIT={$quit}");
    }

    private function play(string $fault = '', int $seed = 1): void
    {
        $test        = new SabotagedPlay('testARandomGameEndsClean');
        $test->fault = $fault;
        $test->setData('4p base random, seed ' . $seed, [$seed, ...array_values(self::GAME)]);
        $test->testARandomGameEndsClean($seed, ...array_values(self::GAME));
    }

    private function playAndFail(string $fault): string
    {
        try {
            $this->play($fault);
        } catch (AssertionFailedError $e) {
            return $e->getMessage();
        }
        $this->fail("the bot did not notice: {$fault}");
    }

    /** @return string the results file */
    private function onTheFarm(): string
    {
        mkdir($this->dir);
        file_put_contents("{$this->dir}/jobs.jsonl", '{"job":1,"name":"4p base random, seed 1","data":[1,4,"base","random"]}');
        putenv("BOTFARM_JOBS={$this->dir}/jobs.jsonl");
        putenv("BOTFARM_RESULTS={$this->dir}/results.jsonl");

        return "{$this->dir}/results.jsonl";
    }

    /** @return list<array<string, mixed>> */
    private function results(string $file): array
    {
        return array_map(fn(string $line) => json_decode($line, true), file($file));
    }

    /** @return list<array<string, mixed>> */
    private function log(): array
    {
        return iterator_to_array(BotRuns::each(), false);
    }
}
