<?php

declare(strict_types=1);

use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewException;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Lakeview\Sdk\Tests\Support\TestClock;
use Saloon\Config;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

beforeEach(function (): void {
    $clock = TestClock::at(new DateTimeImmutable);
    Config::sleepUsing($clock->advance(...));
});

/**
 * Lakeview gives these answers in turn, each after its number of seconds. A try whose time limit
 * is shorter ends without one, and so does a try with a null answer.
 *
 * @param  list<array{float, ?MockResponse}>  $answers
 * @return ArrayObject<int, array{limit: float, key: ?string}> The tries, as they were sent.
 */
function lakeviewAnswersAfter(array $answers): ArrayObject
{
    $tries = new ArrayObject;
    fakeLakeview(['*' => function (PendingRequest $request) use (&$answers, $tries): MockResponse {
        $limit = (float) $request->config()->get('timeout');
        $tries[] = ['limit' => round($limit, 3), 'key' => $request->headers()->get('Idempotency-Key')];
        [$seconds, $answer] = array_shift($answers) ?? throw new LogicException('No answer is left for this try.');
        Config::sleep((int) (min($seconds, $limit) * 1_000_000));

        return $answer !== null && $seconds <= $limit
            ? $answer
            : MockResponse::make()->throw(static fn (PendingRequest $pending): FatalRequestException => new FatalRequestException(new RuntimeException('no answer'), $pending));
    }]);

    return $tries;
}

function uploadRefusal(int $status, string $code, int $retryAfter): MockResponse
{
    return MockResponse::make(['errors' => [['code' => $code, 'status' => (string) $status, 'title' => 'Not yet', 'meta' => ['retryable' => true, 'retry_after_seconds' => $retryAfter]]]], $status);
}

/** The error the call threw, and how many seconds it took. */
function failureOf(Closure $call): array
{
    $started = (float) Config::now()->format('U.u');
    try {
        $call(new Lakeview('https://example.test/api/v1', 'tok'));
    } catch (LakeviewException $exception) {
        return [$exception, round((float) Config::now()->format('U.u') - $started, 2)];
    }

    throw new LogicException('The call did not fail.');
}

dataset('calls that finish an upload', [
    'finalize' => ['v1.uploads.finalize', static fn (Lakeview $lakeview): mixed => $lakeview->uploads()->finalize('ses-1', ['parts' => []]), "uploads()->get('ses-1')"],
    'finalize an audio track' => ['v1.videos.audio-track-uploads.finalize', static fn (Lakeview $lakeview): mixed => $lakeview->audioTracks()->finalizeUpload('vid-1', 'ses-1', ['parts' => [], 'declared_duration_seconds' => 9]), "uploads()->get('ses-1')"],
    'replace the Source' => ['v1.videos.replaceSource', static fn (Lakeview $lakeview): mixed => $lakeview->videos()->replaceSource('vid-1', ['upload_session_id' => 'ses-1', 'parts' => []]), 'the Upload Session you sent'],
]);

it('waits for an answer that takes 25 seconds', function (string $operation, Closure $call): void {
    [$status, $body] = OpenApiSpec::answer($operation);
    $tries = lakeviewAnswersAfter([[25.0, MockResponse::make($body, $status)]]);

    expect($call(new Lakeview('https://example.test/api/v1', 'tok'))->id)->toBe($body['data']['id'])
        ->and(array_column($tries->getArrayCopy(), 'limit'))->toBe([26.0]);
})->with('calls that finish an upload');

it('ends within 29 seconds and says where to look, when no answer comes', function (string $operation, Closure $call, string $advice): void {
    $tries = lakeviewAnswersAfter([[60.0, null], [60.0, null], [60.0, null]]);

    [$error, $seconds] = failureOf($call);

    expect([$error->kind, $error->retryable, $seconds])->toBe(['transport', true, 29.0])
        ->and($error->getMessage())->toContain("Don't upload the file again", 'finalizing', 'failed', $advice)
        ->and(array_column($tries->getArrayCopy(), 'limit'))->toBe([26.0, 2.75])
        ->and($tries[0]['key'])->not->toBeNull()
        ->and($tries[1]['key'])->toBe($tries[0]['key']);
})->with('calls that finish an upload');

it('takes the stored answer on a second try when the first ran out of time', function (string $operation, Closure $call): void {
    [$status, $body] = OpenApiSpec::answer($operation);
    lakeviewAnswersAfter([[60.0, null], [0.1, MockResponse::make($body, $status)]]);

    expect($call(new Lakeview('https://example.test/api/v1', 'tok'))->id)->toBe($body['data']['id']);
})->with('calls that finish an upload');

it('ends at once when the wait Lakeview asks for does not fit', function (float $after, int $retryAfter): void {
    lakeviewAnswersAfter([[$after, uploadRefusal(503, 'service_unavailable', $retryAfter)]]);

    [$error, $seconds] = failureOf(static fn (Lakeview $lakeview): mixed => $lakeview->uploads()->finalize('ses-1', ['parts' => []]));

    expect([$error->kind, $error->status, $error->retryable, $error->retryAfterSeconds, $seconds])->toBe(['service_unavailable', 503, true, $retryAfter, $after])
        ->and($error->getMessage())->toContain("uploads()->get('ses-1')");
})->with(['late' => [25.0, 5], 'a long wait' => [0.5, 60]]);

it('still tries three times when each try fails fast', function (): void {
    $tries = lakeviewAnswersAfter([[3.0, null], [3.0, null], [3.0, null]]);

    [$error, $seconds] = failureOf(static fn (Lakeview $lakeview): mixed => $lakeview->uploads()->finalize('ses-1', ['parts' => []]));

    expect([$error->kind, $seconds])->toBe(['transport', 9.75])
        ->and(array_column($tries->getArrayCopy(), 'limit'))->toBe([26.0, 25.75, 22.25]);
});

it('adds no advice to a refusal that another try cannot change', function (): void {
    fakeLakeview(['*' => MockResponse::make(['errors' => [['code' => 'conflict', 'title' => 'Upload Session is not in uploading state.']]], 409)]);

    [$error] = failureOf(static fn (Lakeview $lakeview): mixed => $lakeview->uploads()->finalize('ses-1', ['parts' => []]));

    expect($error->getMessage())->toBe('Lakeview answered 409 (conflict): Upload Session is not in uploading state.');
});

it('keeps 8 seconds for each of three tries of a plain GET', function (): void {
    $tries = lakeviewAnswersAfter([[12.0, null], [12.0, null], [12.0, null]]);

    [$error, $seconds] = failureOf(static fn (Lakeview $lakeview): mixed => $lakeview->videos()->get('vid-1'));

    expect([$error->getMessage(), $seconds])->toBe(['No answer arrived from Lakeview on any try.', 24.75])
        ->and(array_column($tries->getArrayCopy(), 'limit'))->toBe([8.0, 8.0, 8.0]);
});

it('allows writes and exports 29 seconds including retries', function (Closure $call, array $limits, float $total): void {
    $tries = lakeviewAnswersAfter([[60.0, null], [60.0, null], [60.0, null]]);

    [$error, $seconds] = failureOf($call);

    expect([$error->getMessage(), $seconds])->toBe(['No answer arrived from Lakeview on any try.', $total])
        ->and(array_column($tries->getArrayCopy(), 'limit'))->toBe($limits);
})->with([
    'delete a Video' => [static fn (Lakeview $lakeview): mixed => $lakeview->videos()->delete('vid-1'), [26.0, 2.75], 29.0],
    'export a Video' => [static fn (Lakeview $lakeview): mixed => $lakeview->exports()->manifestForVideo('vid-1'), [26.0], 26.0],
    'get an Export' => [static fn (Lakeview $lakeview): mixed => $lakeview->exports()->get('exp-1'), [26.0], 26.0],
]);

it('honours Retry-After up to five seconds', function (int $wait, array $limits, float $total): void {
    $limited = MockResponse::make(['errors' => [['code' => 'rate_limited']]], 429, ['Retry-After' => (string) $wait]);
    $tries = lakeviewAnswersAfter([[0.0, $limited], [0.0, $limited], [0.0, $limited]]);

    [$error, $seconds] = failureOf(static fn (Lakeview $lakeview): mixed => $lakeview->exports()->get('exp-1'));

    expect([$error->status, $error->retryAfterSeconds, $seconds])->toBe([429, $wait, $total])
        ->and(array_column($tries->getArrayCopy(), 'limit'))->toBe($limits);
})->with([
    'five seconds' => [5, [26.0, 23.75, 18.25], 10.75],
    'six seconds' => [6, [26.0], 0.0],
]);
