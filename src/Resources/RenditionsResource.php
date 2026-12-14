<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Resources\Generated\RenditionsMethods;
use Saloon\Http\BaseResource;

class RenditionsResource extends BaseResource
{
    use RenditionsMethods;
    use SendsTypedRequests;
}
