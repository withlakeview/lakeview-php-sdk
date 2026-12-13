<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

use Lakeview\Sdk\Concerns\EncodesPathParameters;
use Lakeview\Sdk\Concerns\HasIdempotencyKey;
use Lakeview\Sdk\Concerns\HydratesData;
use Lakeview\Sdk\Concerns\SendsPayload;
use Lakeview\Sdk\Data\LiveEventData;
use Lakeview\Sdk\Http\ProducesDto;
use Override;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/** @implements ProducesDto<LiveEventData> */
final class UpdateLiveEventRequest extends Request implements HasBody, ProducesDto
{
    use EncodesPathParameters;
    use HasIdempotencyKey;
    use HydratesData;
    use SendsPayload;

    #[Override]
    protected Method $method = Method::PATCH;

    /** @param  array{title?: string, registration_mode?: 'open'|'form'|'sso', sso_connections?: list<string>, room_features?: array{chat?: bool, qa?: bool, polls?: bool, reactions?: bool, cta?: bool, qa_hold?: bool}, custom_fields?: array<string, mixed>}  $payload */
    public function __construct(
        private readonly string $liveEventId,
        private readonly array $payload,
    ) {}

    public function resolveEndpoint(): string
    {
        return "/live-events/{$this->encodePathParameter($this->liveEventId)}";
    }

    public function createDtoFromResponse(Response $response): LiveEventData
    {
        return $this->oneFrom($response, fn (array $data): LiveEventData => LiveEventData::fromJsonApi($data));
    }
}
