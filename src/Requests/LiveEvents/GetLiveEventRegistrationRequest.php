<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

use Lakeview\Sdk\Concerns\EncodesPathParameters;
use Lakeview\Sdk\Concerns\HydratesData;
use Lakeview\Sdk\Data\LiveEventRegistrationData;
use Lakeview\Sdk\Http\ProducesDto;
use Override;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * A read never returns the join link, so `joinUrl` is always null here.
 *
 * @implements ProducesDto<LiveEventRegistrationData>
 */
final class GetLiveEventRegistrationRequest extends Request implements ProducesDto
{
    use EncodesPathParameters;
    use HydratesData;

    #[Override]
    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $liveEventId,
        private readonly string $registrationId,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/live-events/{$this->encodePathParameter($this->liveEventId)}/registrations/{$this->encodePathParameter($this->registrationId)}";
    }

    public function createDtoFromResponse(Response $response): LiveEventRegistrationData
    {
        return $this->oneFrom($response, LiveEventRegistrationData::fromJsonApi(...));
    }
}
