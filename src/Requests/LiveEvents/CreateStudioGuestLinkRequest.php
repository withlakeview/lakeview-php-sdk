<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

use Lakeview\Sdk\Concerns\EncodesPathParameters;
use Lakeview\Sdk\Concerns\HasIdempotencyKey;
use Lakeview\Sdk\Concerns\HydratesData;
use Lakeview\Sdk\Data\StudioGuestLinkData;
use Lakeview\Sdk\Http\ProducesDto;
use Override;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/** @implements ProducesDto<StudioGuestLinkData> */
final class CreateStudioGuestLinkRequest extends Request implements ProducesDto
{
    use EncodesPathParameters;
    use HasIdempotencyKey;
    use HydratesData;

    #[Override]
    protected Method $method = Method::POST;

    public function __construct(private readonly string $liveEventId) {}

    public function resolveEndpoint(): string
    {
        return "/live-events/{$this->encodePathParameter($this->liveEventId)}/studio/guest-link";
    }

    public function createDtoFromResponse(Response $response): StudioGuestLinkData
    {
        return $this->oneFrom($response, StudioGuestLinkData::fromJsonApi(...));
    }
}
