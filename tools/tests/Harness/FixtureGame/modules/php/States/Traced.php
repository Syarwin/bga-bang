<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame\States;

use BgaTools\FixtureGame\Trace;

/** A trait in States/: BGA's loader skips it, so must the harness. */
trait Traced
{
    private function trace(string $entry): void
    {
        Trace::add($entry);
    }
}
