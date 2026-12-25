<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Checks;

use BgaTools\Harness\Harness;
use PHPUnit\Framework\Assert;

/** Hangs {@see Validate} and {@see Payloads} on every request of a harness. */
final class Watch
{
    public static function over(Harness $h): void
    {
        $h->afterNotifications = function (string $label, array $notifications): void {
            Assert::assertSame([], Payloads::failures($notifications), "Payloads after {$label}");
        };
        $h->afterRequest = function (string $label) use ($h): void {
            Assert::assertSame([], Validate::failures($h), "Validate after {$label}");
        };
    }
}
