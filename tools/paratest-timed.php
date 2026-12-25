<?php
declare(strict_types=1);

/**
 * tools/paratest-timed.php — drop-in for vendor/bin/paratest_for_phpstorm in the
 * PhpStorm ParaTest run configuration that also prints the real wall-clock time.
 *
 * Under PhpStorm, ParaTest speaks TeamCity and skips its own "Time:" line, so the
 * only total left is PhpStorm's, which sums every test's duration as if the run
 * were single-threaded. This prints the elapsed time of the whole run instead.
 */

$start = hrtime(true);

register_shutdown_function(static function () use ($start): void {
    $seconds = (hrtime(true) - $start) / 1e9;
    printf("\nWall time: %d:%06.3f\n", intdiv((int) $seconds, 60), fmod($seconds, 60));
});

// PhpstormHelper finds its own argv entry by the "/paratest_for_phpstorm" suffix
// (when PhpStorm runs a single test with --filter), so hand it that path.
$_SERVER['argv'][0] = $argv[0] = dirname(__DIR__) . '/vendor/bin/paratest_for_phpstorm';

require $_SERVER['argv'][0];
