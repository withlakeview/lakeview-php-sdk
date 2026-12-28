<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Tests;

use PHPUnit\Framework\TestCase as PhpUnitTestCase;
use Saloon\Config;
use Saloon\Http\Faking\MockClient;

abstract class TestCase extends PhpUnitTestCase
{
    /** @var list<int> */
    private array $pauses = [];

    protected function setUp(): void
    {
        parent::setUp();

        Config::sleepUsing(function (int $microseconds): void {
            $this->pauses[] = intdiv($microseconds, 1000);
        });

        // A call a test forgot to fake must fail, not reach the network.
        fakeLakeview([]);
    }

    protected function tearDown(): void
    {
        MockClient::destroyGlobal();
        Config::sleepUsing(null);
        Config::setClock(null);

        parent::tearDown();
    }

    /**
     * Every wait so far, in milliseconds.
     *
     * @return list<int>
     */
    public function pauses(): array
    {
        return $this->pauses;
    }
}
