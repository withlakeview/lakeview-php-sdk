<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\LiveEventData;
use Lakeview\Sdk\Data\LiveEventRegistrationData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\LiveEvents\CreateLiveEventRegistrationRequest;
use Lakeview\Sdk\Requests\LiveEvents\RescheduleLiveEventRequest;
use Lakeview\Sdk\Resources\Generated\LiveEventsMethods;
use Saloon\Http\BaseResource;

/**
 * Live Events are webinars: a broadcast at a set time with a registration page and a room.
 * A plan without webinars gets 402 `feature_not_on_plan` on every call.
 *
 * Every method throws {@see LakeviewRequestException} on a 4xx or 5xx response. Every
 * method that returns a value also throws {@see MissingFieldException} when the response
 * leaves out a field the API always sends; the request may have succeeded on the server.
 */
class LiveEventsResource extends BaseResource
{
    use LiveEventsMethods;
    use SendsTypedRequests;

    /**
     * Moves a scheduled event to a new start (ISO 8601), in `$timezone` when given. The
     * event's `liveStreamId` can change, so read it from the answer. An event that is no
     * longer scheduled, or whose booking can't move, is a 409.
     */
    public function reschedule(string $liveEventId, string $scheduledStartAt, ?string $timezone = null): LiveEventData
    {
        $payload = ['scheduled_start_at' => $scheduledStartAt];

        if ($timezone !== null) {
            $payload['timezone'] = $timezone;
        }

        return $this->sendFor(new RescheduleLiveEventRequest($liveEventId, $payload));
    }

    /**
     * Signs a person up and returns their registration with `joinUrl`, their own link into
     * the room, which only this answer carries. Lakeview emails the confirmation and the
     * reminders unless `$notify` is false. An email already signed up returns that
     * registration and sends nothing. An event open to everyone, joined with an SSO login,
     * cancelled or over is a 409.
     */
    public function createRegistration(string $liveEventId, string $firstName, string $lastName, string $email, ?bool $notify = null, ?string $idempotencyKey = null): LiveEventRegistrationData
    {
        $payload = ['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email];

        if ($notify !== null) {
            $payload['notify'] = $notify;
        }

        return $this->sendFor(new CreateLiveEventRegistrationRequest($liveEventId, $payload, $idempotencyKey));
    }
}
