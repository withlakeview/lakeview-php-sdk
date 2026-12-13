<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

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

/**
 * An `encoder` event comes back with the ingest credentials in the document's
 * `meta.ingest`, the only answer that carries them.
 *
 * @implements ProducesDto<LiveEventData>
 */
final class CreateLiveEventRequest extends Request implements HasBody, ProducesDto
{
    use HasIdempotencyKey;
    use HydratesData;
    use SendsPayload;

    #[Override]
    protected Method $method = Method::POST;

    /** @param  array{source: 'encoder'|'meeting'|'studio'|'video', title: string, scheduled_start_at: string, timezone?: string, meeting_url?: string, layout?: 'speaker'|'gallery', screen_share?: 'overlap'|'beside'|'hide', in_english?: bool, keep_recording?: bool, video_id?: string, prerecorded_label?: string, custom_fields?: array<string, mixed>}  $payload */
    public function __construct(private readonly array $payload, ?string $idempotencyKey = null)
    {
        $this->idempotencyKey = $idempotencyKey;
    }

    public function resolveEndpoint(): string
    {
        return '/live-events';
    }

    public function createDtoFromResponse(Response $response): LiveEventData
    {
        return $this->oneFrom($response, fn (array $data, array $included, array $meta): LiveEventData => LiveEventData::fromJsonApi($data, documentMeta: $meta));
    }
}
