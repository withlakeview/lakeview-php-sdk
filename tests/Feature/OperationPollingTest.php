<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Enums\OperationStatus;
use Lakeview\Sdk\Exceptions\OperationFailedException;
use Lakeview\Sdk\Exceptions\OperationTimedOutException;
use Lakeview\Sdk\Exceptions\UnexpectedOperationStatusException;
use Lakeview\Sdk\Facades\Lakeview;
use Lakeview\Sdk\Operations\Operation;
use Lakeview\Sdk\Requests\Operations\GetOperationRequest;
use Saloon\Http\Faking\MockResponse;
use Saloon\Laravel\Facades\Saloon;

it('polls until terminal, sleeping each poll_after_seconds, then returns the success result', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('queued', pollAfter: 1), 200),
        MockResponse::make(operationEnvelope('running', pollAfter: 2), 200),
        MockResponse::make(operationEnvelope('succeeded', result: [
            'partial' => false,
            'renditions' => 3,
            'assets' => 2,
        ]), 200),
    ]);

    $operation = new Operation(fakeConnector(), 'op-1');

    $result = $operation->wait();

    // It waited the delay each poll asked for, in order, and did not sleep after the
    // succeeded poll.
    expect($this->pauses())->toBe([1000, 2000]);

    expect($result->status)->toBe('succeeded')
        ->and(OperationStatus::of($result))->toBe(OperationStatus::Succeeded)
        ->and($result->result)->toBe([
            'partial' => false,
            'renditions' => 3,
            'assets' => 2,
        ]);

    Saloon::assertSentCount(3);
});

it('raises the terminal error when the Operation fails', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('running', pollAfter: 1), 200),
        MockResponse::make(operationEnvelope('failed', error: [
            'class' => 'App\\Exceptions\\TranscodeFailed',
            'reason' => 'source codec unsupported',
        ]), 200),
    ]);

    $operation = new Operation(fakeConnector(), 'op-1');

    try {
        $operation->wait();
        $this->fail('Expected OperationFailedException to be raised.');
    } catch (OperationFailedException $exception) {
        expect($exception->status)->toBe(OperationStatus::Failed)
            ->and($exception->operationId)->toBe('op-1')
            ->and($exception->operationType)->toBe('media.transcode')
            ->and($exception->errorClass)->toBe('App\\Exceptions\\TranscodeFailed')
            ->and($exception->errorReason)->toBe('source codec unsupported');
    }

    // It slept the delay the running poll asked for, then stopped at the failure.
    expect($this->pauses())->toBe([1000]);
});

it('raises when the Operation is cancelled', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('cancelled'), 200),
    ]);

    $operation = new Operation(fakeConnector(), 'op-1');

    try {
        $operation->wait();
        $this->fail('Expected OperationFailedException to be raised.');
    } catch (OperationFailedException $exception) {
        expect($exception->status)->toBe(OperationStatus::Cancelled);
    }

    // The first poll already had a final status, so it never slept.
    expect($this->pauses())->toBe([]);
});

it('falls back to meta.poll_after_seconds when the attribute hint is null', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('running', metaPollAfter: 5), 200),
        MockResponse::make(operationEnvelope('succeeded'), 200),
    ]);

    new Operation(fakeConnector(), 'op-1')->wait();

    expect($this->pauses())->toBe([5000]);
});

it('uses a small default wait when the server supplies no poll_after_seconds', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('running'), 200),
        MockResponse::make(operationEnvelope('succeeded'), 200),
    ]);

    new Operation(fakeConnector(), 'op-1')->wait();

    expect($this->pauses())->toBe([2000]);
});

it('raises a distinct timeout exception when the Operation never reaches a terminal status', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('running', pollAfter: 1), 200),
        MockResponse::make(operationEnvelope('running', pollAfter: 1), 200),
        MockResponse::make(operationEnvelope('running', pollAfter: 1), 200),
    ]);

    $operation = new Operation(fakeConnector(), 'op-1');

    try {
        $operation->wait(maxPolls: 3);
        $this->fail('Expected OperationTimedOutException to be raised.');
    } catch (OperationTimedOutException $exception) {
        expect($exception->operationId)->toBe('op-1')
            ->and($exception->lastStatus)->toBe(OperationStatus::Running)
            ->and($exception->maxPolls)->toBe(3);
    }

    expect($exception)->not->toBeInstanceOf(OperationFailedException::class);

    // No sleep after the final poll, so one fewer sleep than polls.
    Saloon::assertSentCount(3);
    expect($this->pauses())->toBe([1000, 1000]);
});

it('resolves an already-terminal handle without an opening network poll', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('succeeded'), 200),
    ]);

    $snapshot = OperationData::fromJsonApi(operationEnvelope('succeeded', result: ['renditions' => 1])['data']);
    $handle = Operation::fromData(fakeConnector(), $snapshot);

    $result = $handle->wait();

    expect($result)->toBe($snapshot)
        ->and($result->result)->toBe(['renditions' => 1]);

    // The snapshot already had a final status, so wait() returned it without polling.
    Saloon::assertSentCount(0);
});

it('raises from an already-terminal failed handle without an opening network poll', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('succeeded'), 200),
    ]);

    $snapshot = OperationData::fromJsonApi(operationEnvelope('failed', error: [
        'class' => 'App\\Exceptions\\TranscodeFailed',
        'reason' => 'source codec unsupported',
    ])['data']);
    $handle = Operation::fromData(fakeConnector(), $snapshot);

    expect(fn (): OperationData => $handle->wait())
        ->toThrow(OperationFailedException::class);

    Saloon::assertSentCount(0);
});

it('reads the Operation as the spec writes it, with the answer meta beside the attribute poll hint', function (): void {
    $data = OperationData::fromJsonApi(
        data: operationEnvelope('running', pollAfter: 3, metaPollAfter: 9)['data'],
        meta: ['poll_after_seconds' => 9],
    );

    expect($data->id)->toBe('op-1')
        ->and($data->type)->toBe('media.transcode')
        ->and($data->status)->toBe('running')
        ->and($data->pollAfterSeconds)->toBe(3)
        ->and($data->meta)->toBe(['poll_after_seconds' => 9])
        ->and(OperationStatus::of($data)->isTerminal())->toBeFalse();
});

it('carries why a queued Operation is waiting', function (): void {
    $waiting = OperationData::fromJsonApi(operationEnvelope('queued', statusReason: 'awaiting_capacity')['data']);
    $running = OperationData::fromJsonApi(operationEnvelope('running')['data']);

    expect($waiting->statusReason)->toBe('awaiting_capacity')
        ->and($running->statusReason)->toBeNull();
});

it('marks succeeded, failed, and cancelled as terminal but queued and running as not', function (): void {
    $terminal = fn (string $status): bool => OperationStatus::of(OperationData::fromJsonApi(
        operationEnvelope($status)['data'],
    ))->isTerminal();

    expect($terminal('succeeded'))->toBeTrue()
        ->and($terminal('failed'))->toBeTrue()
        ->and($terminal('cancelled'))->toBeTrue()
        ->and($terminal('queued'))->toBeFalse()
        ->and($terminal('running'))->toBeFalse();
});

it('builds a handle from an async mutation snapshot ready to wait', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('succeeded'), 200),
    ]);

    $snapshot = OperationData::fromJsonApi(operationEnvelope('queued', id: 'op-7')['data']);
    $handle = Operation::fromData(fakeConnector(), $snapshot);

    expect($handle->id)->toBe('op-7')
        ->and($handle->latest())->toBe($snapshot);

    expect($handle->wait()->status)->toBe('succeeded');
});

it('Lakeview::operations() returns a resource that waits an Operation to a terminal status', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('succeeded', result: ['renditions' => 1]), 200),
    ]);

    $result = Lakeview::operations()->wait('op-1');

    expect($result->status)->toBe('succeeded')
        ->and($result->result)->toBe(['renditions' => 1]);

    Saloon::assertSent(GetOperationRequest::class);
});

it('bounds the server poll delay between one second and five minutes', function (int $hint, int $milliseconds): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('running', pollAfter: $hint), 200),
        MockResponse::make(operationEnvelope('succeeded'), 200),
    ]);

    new Operation(fakeConnector(), 'op-1')->wait();

    expect($this->pauses())->toBe([$milliseconds]);
})->with(['zero' => [0, 1000], 'negative' => [-2, 1000], 'huge' => [9000, 300000]]);

it('stops at once when an Operation has an unknown status', function (): void {
    Saloon::fake([
        MockResponse::make(operationEnvelope('awaiting_worker'), 200),
        MockResponse::make(operationEnvelope('succeeded'), 200),
    ]);

    try {
        new Operation(fakeConnector(), 'op-1')->wait();
        $this->fail('Expected UnexpectedOperationStatusException.');
    } catch (UnexpectedOperationStatusException $exception) {
        expect($exception->operationId)->toBe('op-1')
            ->and($exception->status)->toBe('awaiting_worker');
    }

    Saloon::assertSentCount(1);
    expect($this->pauses())->toBe([]);
});

it('refuses a wait that allows no poll, before anything is sent', function (int $maxPolls): void {
    $mock = Saloon::fake([MockResponse::make(operationEnvelope('succeeded'), 200)]);

    expect(fn (): OperationData => new Operation(fakeConnector(), 'op-1')->wait(maxPolls: $maxPolls))
        ->toThrow(InvalidArgumentException::class);

    $mock->assertNothingSent();
})->with([0, -1]);
