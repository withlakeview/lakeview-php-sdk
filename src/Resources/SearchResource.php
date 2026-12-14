<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Resources\Generated\SearchMethods;
use Saloon\Http\BaseResource;

class SearchResource extends BaseResource
{
    use SearchMethods;
    use SendsTypedRequests;
}
