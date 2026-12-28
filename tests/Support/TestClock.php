<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Saloon\Config;

/** The clock the SDK reads while a test runs. It stands still until the test moves it. */
final class TestClock implements ClockInterface
{
    private function __construct(private DateTimeImmutable $now) {}

    public static function at(DateTimeImmutable $now): self
    {
        $clock = new self($now);
        Config::setClock($clock);

        return $clock;
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(int $microseconds): void
    {
        $this->now = $this->now->modify("+{$microseconds} microseconds");
    }
}
