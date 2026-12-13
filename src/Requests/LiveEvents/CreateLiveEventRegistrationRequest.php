<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

use Lakeview\Sdk\Concerns\EncodesPathParameters;
use Lakeview\Sdk\Concerns\HasIdempotencyKey;
use Lakeview\Sdk\Concerns\HydratesData;
use Lakeview\Sdk\Concerns\SendsPayload;
use Lakeview\Sdk\Data\LiveEventRegistrationData;
use Lakeview\Sdk\Http\ProducesDto;
use Override;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * A new registration is a 201 and an email already signed up a 200; both carry the
 * registration with its join link.
 *
 * @implements ProducesDto<LiveEventRegistrationData>
 */
final class CreateLiveEventRegistrationRequest extends Request implements HasBody, ProducesDto
{
    use EncodesPathParameters;
    use HasIdempotencyKey;
    use HydratesData;
    use SendsPayload;

    #[Override]
    protected Method $method = Method::POST;

    /** @param  array{first_name: string, last_name: string, email: string, notify?: bool}  $payload */
    public function __construct(
        private readonly string $liveEventId,
        private readonly array $payload,
        ?string $idempotencyKey = null,
    ) {
        $this->idempotencyKey = $idempotencyKey;
    }

    public function resolveEndpoint(): string
    {
        return "/live-events/{$this->encodePathParameter($this->liveEventId)}/registrations";
    }

    public function createDtoFromResponse(Response $response): LiveEventRegistrationData
    {
        return $this->oneFrom($response, LiveEventRegistrationData::fromJsonApi(...));
    }
}
