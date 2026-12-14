<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\WebhookSecretData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\WebhookEndpoints\RotateWebhookEndpointSecretRequest;
use Lakeview\Sdk\Resources\Generated\WebhookEndpointsMethods;
use Saloon\Http\BaseResource;

class WebhookEndpointsResource extends BaseResource
{
    use SendsTypedRequests;
    use WebhookEndpointsMethods;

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
}
