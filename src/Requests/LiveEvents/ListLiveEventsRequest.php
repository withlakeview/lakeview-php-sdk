<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

use Lakeview\Sdk\Concerns\HydratesDataList;
use Lakeview\Sdk\Data\LiveEventData;
use Lakeview\Sdk\Http\ProducesDto;
use Override;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * One cursor page of Live Events, latest start first, with its filters. The caller adds
 * the `cursor` from the page before, and asks again while `meta.next_cursor` is set.
 *
 * @implements ProducesDto<list<LiveEventData>>
 */
final class ListLiveEventsRequest extends Request implements ProducesDto
{
    use HydratesDataList;

    #[Override]
    protected Method $method = Method::GET;

    public function __construct(
        private readonly ?string $state = null,
        private readonly ?string $from = null,
        private readonly ?string $to = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/live-events';
    }

    /** @return list<LiveEventData> */
    public function createDtoFromResponse(Response $response): array
    {
        return $this->listFrom($response, LiveEventData::fromJsonApi(...));
    }

    /** @return array<string, string> */
    #[Override]
    protected function defaultQuery(): array
    {
        return array_filter([
            'filter[state]' => $this->state,
            'filter[from]' => $this->from,
            'filter[to]' => $this->to,
        ], static fn (?string $value): bool => $value !== null);
    }
}
