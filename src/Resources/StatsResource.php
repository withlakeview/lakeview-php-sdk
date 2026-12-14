<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Resources\Generated\StatsMethods;
use Saloon\Http\BaseResource;

class StatsResource extends BaseResource
{
    use SendsTypedRequests;
    use StatsMethods;
}
