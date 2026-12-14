<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Resources\Generated\FieldSchemasMethods;
use Saloon\Http\BaseResource;

class FieldSchemasResource extends BaseResource
{
    use FieldSchemasMethods;
    use SendsTypedRequests;
}
