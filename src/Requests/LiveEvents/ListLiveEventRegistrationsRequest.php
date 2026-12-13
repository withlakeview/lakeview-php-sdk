<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

use Lakeview\Sdk\Concerns\EncodesPathParameters;
use Lakeview\Sdk\Concerns\HydratesDataList;
use Lakeview\Sdk\Data\LiveEventRegistrationData;
use Lakeview\Sdk\Http\ProducesDto;
use Override;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * One cursor page of a Live Event's registrations, oldest first. The caller adds the
 * `cursor` from the page before, and asks again while `meta.next_cursor` is set.
 *
 * @implements ProducesDto<list<LiveEventRegistrationData>>
 */
final class ListLiveEventRegistrationsRequest extends Request implements ProducesDto
{
    use EncodesPathParameters;
    use HydratesDataList;

    #[Override]
    protected Method $method = Method::GET;

    public function __construct(private readonly string $liveEventId) {}

    public function resolveEndpoint(): string
    {
        return "/live-events/{$this->encodePathParameter($this->liveEventId)}/registrations";
    }

    /** @return list<LiveEventRegistrationData> */
    public function createDtoFromResponse(Response $response): array
    {
        return $this->listFrom($response, LiveEventRegistrationData::fromJsonApi(...));
    }
}
