<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Videos\DeleteWatchLinkRequest;
use Lakeview\Sdk\Resources\Generated\ScreeningsMethods;
use Saloon\Http\BaseResource;

/**
 * Screenings play your stored Videos with the regular player: a premiere, "go live now" or a
 * 24/7 channel on Lakeview's server clock, or a playlist with no clock. A playlist or a channel
 * also has HLS links that outside players play. Creating and changing one needs the
 * `screenings` Plan feature (a 402 without it); reading, cancelling and playback do not, so
 * booked Screenings keep playing after a downgrade.
 *
 * Every method throws {@see LakeviewRequestException} on a 4xx or 5xx response, and
 * {@see MissingFieldException} when the response leaves out a field the API always sends.
 */
class ScreeningsResource extends BaseResource
{
    use ScreeningsMethods;
    use SendsTypedRequests;

    /** The link stops playing within about a minute. Revoking twice is harmless. */
    public function revokeHlsLink(string $hlsLinkId): void
    {
        $this->sendForNoContent(new DeleteWatchLinkRequest($hlsLinkId));
    }
}
