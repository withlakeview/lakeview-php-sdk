<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Tests\Support\Conformance;

use Carbon\CarbonInterval;
use Exception;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use JsonException;
use Saloon\Config;
use Saloon\Contracts\Body\BodyRepository;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Laravel\Facades\Saloon;
use stdClass;

/**
 * Plays one case's `exchanges` in order: each request the SDK sends, to the API or to
 * storage, is checked against the next exchange and answered with its response.
 *
 * A request that does not match is written to `problems()` and still answered. Throwing
 * from here would not fail the test: the SDK catches what a transfer throws and retries.
 */
final class ScriptedHttp
{
    /** A wait may run over by this much: the hub lets an SDK add a random delay of at most a second. */
    private const float JITTER_MS = 1000.0;

    private int $next = 0;

    private float $sleptMs = 0.0;

    /** @var list<string> */
    private array $problems = [];

    /** @var array<string, string> The `Idempotency-Key` seen for each label. */
    private array $keys = [];

    /** @param  list<array<string, mixed>>  $exchanges */
    public function __construct(private readonly array $exchanges) {}

    public static function uninstall(): void
    {
        Config::sleepUsing(null);
    }

    /** Call after the test case's own `Sleep::fake()`, which drops the callbacks registered before it. */
    public function install(): void
    {
        Saloon::fake(['*' => $this->answerApi(...)]);
        Http::fake(fn (Request $request): PromiseInterface => $this->answerStorage($request));

        Sleep::whenFakingSleep(function (CarbonInterval $duration): void {
            $this->sleptMs += $duration->totalMilliseconds;
        });
        Config::sleepUsing(function (int $microseconds): void {
            $this->sleptMs += $microseconds / 1000;
        });
    }

    /**
     * Everything that differed from the case, in the order it happened.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = $this->problems;
        $left = count($this->exchanges) - $this->next;

        if ($left > 0) {
            $problems[] = "The last {$left} exchange(s) never happened.";
        }

        if ($this->sleptMs > 0) {
            $problems[] = "Waited {$this->sleptMs} ms after the last exchange.";
        }

        return $problems;
    }

    private static function canonical(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $properties = array_map(self::canonical(...), get_object_vars($value));
            ksort($properties, SORT_STRING);

            return (object) $properties;
        }

        if (is_array($value)) {
            return array_map(self::canonical(...), $value);
        }

        return is_int($value) || is_float($value) ? (float) $value : $value;
    }

    /** Orders object keys, so two JSON values compare equal whatever order their keys came in. */
    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return is_int($value) || is_float($value) ? (float) $value : $value;
        }

        $value = array_map(self::sorted(...), $value);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * One spelling for each JSON value: object keys in order and every number as a float.
     * Objects and lists stay apart, so `{}` is not `[]`. A body that is not JSON comes
     * back as it is, which no case's body equals.
     */
    private function canonicalJson(string $json): string
    {
        try {
            $value = json_decode($json, false, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $json;
        }

        return json_encode(self::canonical($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function answerApi(PendingRequest $request): MockResponse
    {
        $body = $request->body();

        $response = $this->exchange([
            'method' => $request->getMethod()->value,
            'url' => $request->getUrl(),
            'query' => array_map(strval(...), $request->query()->all()),
            'headers' => $request->headers()->all(),
            'body' => $body instanceof BodyRepository ? (string) $body : '',
        ]);

        if ($response === null || ($response['network_error'] ?? false) === true) {
            return MockResponse::make()->throw(
                static fn (PendingRequest $pending): FatalRequestException => new FatalRequestException(new Exception('no answer'), $pending),
            );
        }

        return MockResponse::make($response['body'], $response['status'], $response['headers'] ?? []);
    }

    private function answerStorage(Request $request): PromiseInterface
    {
        [$url, $query] = array_pad(explode('?', $request->url(), 2), 2, '');
        parse_str($query, $queryValues);

        $response = $this->exchange([
            'method' => $request->method(),
            'url' => $url,
            'query' => $queryValues,
            'headers' => array_map(static fn (array $values): string => implode(', ', $values), $request->headers()),
            'body' => $request->body(),
        ]);

        if ($response === null || ($response['network_error'] ?? false) === true) {
            throw new ConnectException('no answer', new PsrRequest($request->method(), $url));
        }

        return Http::response($response['body'], $response['status'], $response['headers'] ?? []);
    }

    /**
     * @param  array{method: string, url: string, query: array<array-key, mixed>, headers: array<string, mixed>, body: string}  $sent
     * @return array<string, mixed>|null The response to give, or null when the case has no exchange left.
     */
    private function exchange(array $sent): ?array
    {
        $number = $this->next + 1;
        $exchange = $this->exchanges[$this->next] ?? null;

        if ($exchange === null) {
            $this->problems[] = "Request {$number} ({$sent['method']} {$sent['url']}) was sent after the last exchange.";

            return null;
        }

        $this->next++;
        $this->checkWait($number, (float) ($exchange['wait_before_ms'] ?? 0));
        $this->checkRequest($number, $exchange['request'], $sent);

        return $exchange['response'];
    }

    private function checkWait(int $number, float $expected): void
    {
        if ($this->sleptMs < $expected || $this->sleptMs > $expected + ($expected > 0 ? self::JITTER_MS : 0)) {
            $this->problems[] = "Exchange {$number}: waited {$this->sleptMs} ms before it, expected {$expected} ms.";
        }

        $this->sleptMs = 0.0;
    }

    /**
     * @param  array<string, mixed>  $expected
     * @param  array{method: string, url: string, query: array<array-key, mixed>, headers: array<string, mixed>, body: string}  $sent
     */
    private function checkRequest(int $number, array $expected, array $sent): void
    {
        $differs = function (string $what, mixed $want, mixed $got) use ($number): void {
            if ($want !== $got) {
                $this->problems[] = "Exchange {$number}: {$what} is ".json_encode($got, JSON_UNESCAPED_SLASHES).', expected '.json_encode($want, JSON_UNESCAPED_SLASHES).'.';
            }
        };

        $differs('method', $expected['method'], $sent['method']);
        $differs('url', $expected['url'], $sent['url']);
        $differs('query', self::sorted($expected['query'] ?? []), self::sorted($sent['query']));

        $headers = array_change_key_case($sent['headers'], CASE_LOWER);

        foreach ($expected['headers'] ?? [] as $name => $value) {
            $differs("header {$name}", $value, $headers[strtolower($name)] ?? null);
        }

        if (array_key_exists('idempotency_key', $expected)) {
            $this->checkIdempotencyKey($number, $expected['idempotency_key'], $headers['idempotency-key'] ?? null);
        }

        if (array_key_exists('json_text', $expected)) {
            $differs('JSON body', $this->canonicalJson($expected['json_text']), $this->canonicalJson($sent['body']));
        }

        if (array_key_exists('text', $expected)) {
            $differs('body', $expected['text'], $sent['body']);
        }
    }

    private function checkIdempotencyKey(int $number, ?string $label, mixed $key): void
    {
        if ($label === null) {
            if ($key !== null) {
                $this->problems[] = "Exchange {$number}: sent an Idempotency-Key, expected none.";
            }

            return;
        }

        if (! is_string($key) || $key === '') {
            $this->problems[] = "Exchange {$number}: sent no Idempotency-Key, expected one.";

            return;
        }

        $this->keys[$label] ??= $key;

        if ($this->keys[$label] !== $key) {
            $this->problems[] = "Exchange {$number}: the Idempotency-Key differs from the one sent before under the label '{$label}'.";
        }

        if (count(array_unique($this->keys)) !== count($this->keys)) {
            $this->problems[] = "Exchange {$number}: two labels share one Idempotency-Key.";
        }
    }
}
