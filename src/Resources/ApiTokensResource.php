<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Resources\Generated\ApiTokensMethods;
use Saloon\Http\BaseResource;

class ApiTokensResource extends BaseResource
{
    use ApiTokensMethods;
    use SendsTypedRequests;
}
