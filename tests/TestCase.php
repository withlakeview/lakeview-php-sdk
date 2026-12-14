<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Tests;

use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Lakeview\Sdk\LakeviewSdkServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Saloon\Laravel\SaloonServiceProvider;

abstract class TestCase extends Orchestra
{
    /** @var list<CarbonInterval> */
    private array $slept = [];

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Sleep::whenFakingSleep(function (CarbonInterval $duration): void {
            $this->slept[] = $duration;
        });

        // A storage transfer a test forgot to stub must fail, not reach the network.
        Http::preventStrayRequests();
    }

    /**
     * Every delay slept so far, in milliseconds.
     *
     * @return list<int>
     */
    public function pauses(): array
    {
        return array_map(static fn (CarbonInterval $duration): int => (int) $duration->totalMilliseconds, $this->slept);
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            SaloonServiceProvider::class,
            LakeviewSdkServiceProvider::class,
        ];
    }
}
