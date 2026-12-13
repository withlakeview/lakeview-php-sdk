<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Requests\LiveEvents;

use Lakeview\Sdk\Concerns\EncodesPathParameters;
use Lakeview\Sdk\Concerns\HasIdempotencyKey;
use Override;
use Saloon\Enums\Method;
use Saloon\Http\Request;

final class RevokeStudioGuestLinkRequest extends Request
{
    use EncodesPathParameters;
    use HasIdempotencyKey;

    #[Override]
    protected Method $method = Method::DELETE;

    public function __construct(private readonly string $liveEventId) {}

    public function resolveEndpoint(): string
    {
        return "/live-events/{$this->encodePathParameter($this->liveEventId)}/studio/guest-link";
    }
}
