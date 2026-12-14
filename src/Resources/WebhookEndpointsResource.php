<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\WebhookDeadLetterData;
use Lakeview\Sdk\Data\WebhookDeliveryAttemptData;
use Lakeview\Sdk\Data\WebhookEndpointData;
use Lakeview\Sdk\Data\WebhookSecretData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\ListPagingException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\WebhookEndpoints\CreateWebhookEndpointRequest;
use Lakeview\Sdk\Requests\WebhookEndpoints\DeleteWebhookEndpointRequest;
use Lakeview\Sdk\Requests\WebhookEndpoints\GetWebhookEndpointRequest;
use Lakeview\Sdk\Requests\WebhookEndpoints\ListWebhookDeadLettersRequest;
use Lakeview\Sdk\Requests\WebhookEndpoints\ListWebhookDeliveryAttemptsRequest;
use Lakeview\Sdk\Requests\WebhookEndpoints\ListWebhookEndpointsRequest;
use Lakeview\Sdk\Requests\WebhookEndpoints\ReplayWebhookDeadLetterRequest;
use Lakeview\Sdk\Requests\WebhookEndpoints\RotateWebhookEndpointSecretRequest;
use Lakeview\Sdk\Requests\WebhookEndpoints\UpdateWebhookEndpointRequest;
use Saloon\Http\BaseResource;

class WebhookEndpointsResource extends BaseResource
{
    use SendsTypedRequests;

    /**
     * @return list<WebhookEndpointData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function list(): array
    {
        return $this->sendFor(new ListWebhookEndpointsRequest);
    }

    /**
     * The returned endpoint carries its `signingSecret`. Store it now: no later read returns it.
     *
     * @param  array{url: string, subscriptions: list<string>, status?: string}  $payload
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function create(array $payload): WebhookEndpointData
    {
        return $this->sendFor(new CreateWebhookEndpointRequest($payload));
    }

    /**
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function get(string $webhookEndpointId): WebhookEndpointData
    {
        return $this->sendFor(new GetWebhookEndpointRequest($webhookEndpointId));
    }

    /**
     * Replaces the endpoint's settings: send the full state you want, not only the fields that change.
     *
     * @param  array{url: string, subscriptions: list<string>, status?: string}  $payload
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function update(string $webhookEndpointId, array $payload): WebhookEndpointData
    {
        return $this->sendFor(new UpdateWebhookEndpointRequest($webhookEndpointId, $payload));
    }

    /**
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     */
    public function delete(string $webhookEndpointId): void
    {
        $this->sendForNoContent(new DeleteWebhookEndpointRequest($webhookEndpointId));
    }

    /**
     * Only this response carries the new secret in plain text. Store it now: it can't be read again.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function rotateSecret(string $webhookEndpointId): WebhookSecretData
    {
        return $this->sendFor(new RotateWebhookEndpointSecretRequest($webhookEndpointId));
    }

    /**
     * A dead letter is a webhook delivery that failed on every retry.
     *
     * A list that gets shorter between pages is read again. Adds and deletes
     * between the same two pages, or a reorder, can still hide or misorder an item.
     *
     * @return list<WebhookDeadLetterData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When a page has no items before the last page, or the list keeps changing (retryable).
     */
    public function deadLetters(): array
    {
        return $this->sendForAllPages(fn (): ListWebhookDeadLettersRequest => new ListWebhookDeadLettersRequest);
    }

    /**
     * Resends the payload exactly as it was first sent, not the resource's current state.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function replayDeadLetter(string $deadLetterId): WebhookDeadLetterData
    {
        return $this->sendFor(new ReplayWebhookDeadLetterRequest($deadLetterId));
    }

    /**
     * A list that gets shorter between pages is read again. Adds and deletes
     * between the same two pages, or a reorder, can still hide or misorder an item.
     *
     * @return list<WebhookDeliveryAttemptData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When a page has no items before the last page, or the list keeps changing (retryable).
     */
    public function deliveryAttempts(): array
    {
        return $this->sendForAllPages(fn (): ListWebhookDeliveryAttemptsRequest => new ListWebhookDeliveryAttemptsRequest);
    }
}
