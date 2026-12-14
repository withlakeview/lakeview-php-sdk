<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Resources\Generated\TestAccountsMethods;
use Saloon\Http\BaseResource;

class TestAccountsResource extends BaseResource
{
    use SendsTypedRequests;
    use TestAccountsMethods;
}
