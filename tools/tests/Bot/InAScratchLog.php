<?php
declare(strict_types=1);

namespace BgaTools\Tests\Bot;

use Botfarm\Kit\FarmResults;

/** The bot's log in a folder of the test's own, and its variables put back afterwards. */
trait InAScratchLog
{
    private const VARIABLES = ['BOT_RUNS_DIR', 'BOT_CODE', 'BOT_RUN', 'BOT_SEEDS', 'BOT_BRANCH', 'BOT_CANT_LOSE', 'BOT_QUIT', 'BOTFARM_JOBS', 'BOTFARM_RESULTS'];

    private string $dir;
    /** @var array<string, string|false> */
    private array $before = [];

    protected function setUp(): void
    {
        foreach (self::VARIABLES as $name) {
            $this->before[$name] = getenv($name);
            putenv($name);
        }
        $this->dir = sys_get_temp_dir() . '/bot-runs-' . bin2hex(random_bytes(6));
        putenv("BOT_RUNS_DIR={$this->dir}");
        putenv('BOT_CODE=test');
    }

    protected function tearDown(): void
    {
        foreach ($this->before as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
        FarmResults::forget();
        foreach ([...glob("{$this->dir}/failures/*"), ...glob("{$this->dir}/*.*")] as $file) {
            unlink($file);
        }
        @rmdir("{$this->dir}/failures");
        @rmdir($this->dir);
    }
}
