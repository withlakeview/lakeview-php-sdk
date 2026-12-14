<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Resources\Generated\CapabilitiesMethods;
use Saloon\Http\BaseResource;

class CapabilitiesResource extends BaseResource
{
    use CapabilitiesMethods;
    use SendsTypedRequests;
}
