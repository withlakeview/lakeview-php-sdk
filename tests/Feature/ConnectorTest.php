<?php

declare(strict_types=1);

use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\LakeviewException;
use Lakeview\Sdk\Requests\Capabilities\ListRequest;
use Lakeview\Sdk\Tests\Support\OpenApiSpec;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

it('sends the token as a Bearer header, and no Authorization header without one', function (): void {
    $mock = OpenApiSpec::fake();

    fakeConnector()->send(new ListRequest);
    expect($mock->getLastPendingRequest()?->headers()->get('Authorization'))->toBe('Bearer tok')
        ->and($mock->getLastPendingRequest()?->headers()->get('Accept'))->toBe('application/vnd.api+json');

    (new LakeviewConnector('https://example.test/api/v1'))->send(new ListRequest);
    expect($mock->getLastPendingRequest()?->headers()->get('Authorization'))->toBeNull();
});

it('sends a caption file and its language as multipart parts', function (): void {
    $mock = OpenApiSpec::fake();
    $file = tempUploadFile("WEBVTT\n\nHi", '.vtt');

    (new Lakeview('https://example.test/api/v1', 'tok'))->assets()->attach('vid-1', ['language' => 'en', 'file' => $file]);

    $parts = $mock->getLastPendingRequest()?->body()?->all();
    expect([$parts[0]->name, $parts[0]->value])->toBe(['language', 'en'])
        ->and([$parts[1]->name, stream_get_contents($parts[1]->value), $parts[1]->filename])->toBe(['file', "WEBVTT\n\nHi", basename($file)]);
});

it('sends an Event File as a multipart part, with 300 seconds for the answer', function (string $method, array $ids): void {
    $mock = OpenApiSpec::fake();
    $path = tempUploadFile('%PDF-1.4 a', '.pdf');

    (new Lakeview('https://example.test/api/v1', 'tok'))->liveEvents()->{$method}(...[...$ids, ['file' => $path]]);

    $sent = $mock->getLastPendingRequest();
    $part = $sent?->body()?->all()[0];
    expect([$part->name, stream_get_contents($part->value), $part->filename])->toBe(['file', '%PDF-1.4 a', basename($path)])
        ->and($sent->config()->all())->toMatchArray(['connect_timeout' => 3, 'timeout' => 300]);
})->with(['add' => ['addFile', ['event-1']], 'replace' => ['replaceFile', ['event-1', 'file-1']]]);

it('refuses a file to send that cannot be read, before anything is sent', function (): void {
    fakeLakeview([]);
    $lakeview = new Lakeview('https://example.test/api/v1', 'tok');

    expect(fn (): mixed => $lakeview->assets()->attach('vid-1', ['language' => 'en', 'file' => '/nonexistent/captions.vtt']))
        ->toThrow(function (LakeviewException $exception): void {
            expect($exception->kind)->toBe('invalid_argument');
        });

    MockClient::getGlobal()->assertNothingSent();
});

it('keeps what stopped the request as the cause when no answer arrives', function (): void {
    $cause = null;
    fakeLakeview(['*' => MockResponse::make()->throw(function (PendingRequest $pending) use (&$cause): FatalRequestException {
        return $cause = new FatalRequestException(new RuntimeException('connection reset'), $pending);
    })]);

    try {
        fakeConnector(tries: 1)->ask(new ListRequest);
    } catch (LakeviewException $exception) {
        expect($exception->kind)->toBe('transport')
            ->and($exception->getPrevious())->toBe($cause);

        return;
    }

    $this->fail('A request without an answer did not throw.');
});

it('exposes the cost estimate from the document meta on a denial', function (): void {
    $cost = ['verdict' => 'denied', 'reason' => 'allowance_exceeded', 'estimated_cost' => 340];
    fakeLakeview(['*' => MockResponse::make(['errors' => [['code' => 'allowance_exceeded', 'status' => '402']], 'meta' => ['cost' => $cost]], 402)]);

    expect(fn (): mixed => fakeConnector()->ask(new ListRequest))
        ->toThrow(function (LakeviewException $exception) use ($cost): void {
            expect($exception->meta)->toBe(['cost' => $cost]);
        });
});

it('throws its one error when a 2xx answer is not a JSON:API document', function (string $body): void {
    fakeLakeview(['*' => MockResponse::make($body, 200)]);

    expect(fn (): mixed => fakeConnector(tries: 1)->ask(new ListRequest))
        ->toThrow(function (LakeviewException $exception): void {
            expect($exception->kind)->toBe('transport')->and($exception->status)->toBe(200);
        });
})->with(['<html></html>', '"x"']);

it('throws on a redirect that was not followed, which carries no answer', function (): void {
    fakeLakeview(['*' => MockResponse::make('', 302, ['Location' => 'https://elsewhere.test'])]);

    expect(fn (): mixed => fakeConnector(tries: 1)->ask(new ListRequest))
        ->toThrow(function (LakeviewException $exception): void {
            expect([$exception->kind, $exception->status, $exception->retryable])->toBe(['unknown', 302, false]);
        });
});

it('ends a list whose next cursor is no text or number', function (): void {
    fakeLakeview(['*' => MockResponse::make(['data' => [], 'meta' => ['next_cursor' => ['page-2']]])]);

    expect(fn (): mixed => (new Lakeview('https://example.test/api/v1', 'tok'))->liveEvents()->list())
        ->toThrow(function (LakeviewException $exception): void {
            expect($exception->kind)->toBe('list_paging');
        });
});

it('names the title in the message when the detail is empty', function (): void {
    fakeLakeview(['*' => MockResponse::make(['errors' => [['code' => 'conflict', 'title' => 'Already running', 'detail' => '']]], 409)]);

    expect(fn (): mixed => fakeConnector(tries: 1)->ask(new ListRequest))
        ->toThrow(LakeviewException::class, 'Lakeview answered 409 (conflict): Already running');
});

it('keeps the included resources out of the stack trace of a reader that does not take them', function (): void {
    $ignored = ini_set('zend.exception_ignore_args', '0');
    fakeLakeview(['*' => MockResponse::make(['data' => ['id' => 'end-1'], 'included' => [['signing_secret' => 'whsec_1']]])]);

    try {
        (new Lakeview('https://example.test/api/v1', 'tok'))->webhookEndpoints()->get('end-1');
        $this->fail('The answer lacks every field.');
    } catch (LakeviewException $exception) {
        $readers = array_filter($exception->getPrevious()?->getTrace() ?? [], fn (array $frame): bool => $frame['function'] === 'fromJsonApi');
        expect(array_map(fn (array $frame): int => count($frame['args'] ?? []), array_values($readers)))->toBe([1]);
    } finally {
        ini_set('zend.exception_ignore_args', (string) $ignored);
    }
});
