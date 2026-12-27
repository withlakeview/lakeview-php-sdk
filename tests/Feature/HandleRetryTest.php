<?php

declare(strict_types=1);

use Lakeview\Sdk\Requests\Capabilities\ListRequest;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Faking\MockResponse;

/**
 * With tries=1 the send returns the failed Response instead of throwing.
 */
function requestExceptionForStatus(int $status): RequestException
{
    fakeLakeview([
        ListRequest::class => MockResponse::make(['errors' => []], $status),
    ]);

    $connector = fakeConnector(tries: 1);

    $exception = $connector->send(new ListRequest)->toException();

    expect($exception)->toBeInstanceOf(RequestException::class);

    return $exception;
}

it('retries an overloaded API (429)', function (): void {
    $connector = fakeConnector();

    expect($connector->handleRetry(requestExceptionForStatus(429), new ListRequest))->toBeTrue();
});

it('retries a server error (500)', function (): void {
    $connector = fakeConnector();

    expect($connector->handleRetry(requestExceptionForStatus(500), new ListRequest))->toBeTrue();
});

it('does not retry a client error (404)', function (): void {
    $connector = fakeConnector();

    expect($connector->handleRetry(requestExceptionForStatus(404), new ListRequest))->toBeFalse();
});

it('retries a transport fault (FatalRequestException)', function (): void {
    fakeLakeview(['*' => MockResponse::make()]);
    $connector = fakeConnector();

    $pendingRequest = $connector->createPendingRequest(new ListRequest);
    $exception = new FatalRequestException(new Exception('connection reset'), $pendingRequest);

    expect($connector->handleRetry($exception, new ListRequest))->toBeTrue();
});
