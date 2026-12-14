<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests;

use Lakeview\Sdk\Concerns\HydratesData;
use Lakeview\Sdk\Data\CapabilitiesData;
use Lakeview\Sdk\Http\ProducesDto;
use Override;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * The answer carries a `meta` beside its list, so it is read as one document.
 *
 * @implements ProducesDto<CapabilitiesData>
 */
final class GetCapabilitiesRequest extends Request implements ProducesDto
{
    use HydratesData;

    #[Override]
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/capabilities';
    }

    public function createDtoFromResponse(Response $response): CapabilitiesData
    {
        return $this->oneFrom($response, CapabilitiesData::fromDocument(...));
    }
}
