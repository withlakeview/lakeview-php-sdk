<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Resources\Generated\WebhookEndpointsMethods;
use Saloon\Http\BaseResource;

class WebhookEndpointsResource extends BaseResource
{
    use SendsTypedRequests;
    use WebhookEndpointsMethods;
}
