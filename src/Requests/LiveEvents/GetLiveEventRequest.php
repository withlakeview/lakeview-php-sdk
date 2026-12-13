<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

use Lakeview\Sdk\Concerns\EncodesPathParameters;
use Lakeview\Sdk\Concerns\HydratesData;
use Lakeview\Sdk\Data\LiveEventData;
use Lakeview\Sdk\Http\ProducesDto;
use Override;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/** @implements ProducesDto<LiveEventData> */
final class GetLiveEventRequest extends Request implements ProducesDto
{
    use EncodesPathParameters;
    use HydratesData;

    #[Override]
    protected Method $method = Method::GET;

    public function __construct(private readonly string $liveEventId) {}

    public function resolveEndpoint(): string
    {
        return "/live-events/{$this->encodePathParameter($this->liveEventId)}";
    }

    public function createDtoFromResponse(Response $response): LiveEventData
    {
        return $this->oneFrom($response, fn (array $data): LiveEventData => LiveEventData::fromJsonApi($data));
    }
}
