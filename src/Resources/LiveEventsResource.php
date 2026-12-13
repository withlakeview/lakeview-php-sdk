<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\LiveEventData;
use Lakeview\Sdk\Data\LiveEventRegistrationData;
use Lakeview\Sdk\Data\StudioGuestLinkData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\ListPagingException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\LiveEvents\CancelLiveEventRequest;
use Lakeview\Sdk\Requests\LiveEvents\CreateLiveEventRegistrationRequest;
use Lakeview\Sdk\Requests\LiveEvents\CreateLiveEventRequest;
use Lakeview\Sdk\Requests\LiveEvents\CreateStudioGuestLinkRequest;
use Lakeview\Sdk\Requests\LiveEvents\DeleteLiveEventRegistrationRequest;
use Lakeview\Sdk\Requests\LiveEvents\GetLiveEventRegistrationRequest;
use Lakeview\Sdk\Requests\LiveEvents\GetLiveEventRequest;
use Lakeview\Sdk\Requests\LiveEvents\ListLiveEventRegistrationsRequest;
use Lakeview\Sdk\Requests\LiveEvents\ListLiveEventsRequest;
use Lakeview\Sdk\Requests\LiveEvents\RescheduleLiveEventRequest;
use Lakeview\Sdk\Requests\LiveEvents\RevokeStudioGuestLinkRequest;
use Lakeview\Sdk\Requests\LiveEvents\UpdateLiveEventRequest;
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
    use SendsTypedRequests;

    /**
     * Every Live Event of your Team, latest start first, in every state and from every
     * source. `$state` keeps one state; `$from` and `$to` (UTC days as `YYYY-MM-DD`) keep
     * the events that start in that range. Walks every cursor page into one list.
     *
     * @return list<LiveEventData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When the server sends an empty `meta.next_cursor`, or one already followed.
     */
    public function list(?string $state = null, ?string $from = null, ?string $to = null): array
    {
        return $this->sendForAllCursorPages(fn (): ListLiveEventsRequest => new ListLiveEventsRequest($state, $from, $to));
    }

    /** Poll this to follow an event. An event of another Team is a 404. */
    public function get(string $liveEventId): LiveEventData
    {
        return $this->sendFor(new GetLiveEventRequest($liveEventId));
    }

    /**
     * Schedules an event that goes live from your encoder, a meeting, the Studio or a ready
     * Video, and shows in Live like one made in the app. A `meeting` event takes
     * `meeting_url`, `layout`, `screen_share` and `in_english`; a `video` event takes
     * `video_id` and `prerecorded_label`. An `encoder` event comes back with
     * `ingestServerUrl` and `ingestStreamKey`; this is the only time the stream key is
     * shown, so store it now. Go live and end with `liveStreams()` and the event's
     * `liveStreamId`.
     *
     * Pass your own `$idempotencyKey` when a retry can come from a new call: the same key
     * within 24 hours returns the first answer, not a second event.
     *
     * @param  array{source: 'encoder'|'meeting'|'studio'|'video', title: string, scheduled_start_at: string, timezone?: string, meeting_url?: string, layout?: 'speaker'|'gallery', screen_share?: 'overlap'|'beside'|'hide', in_english?: bool, keep_recording?: bool, video_id?: string, prerecorded_label?: string, custom_fields?: array<string, mixed>}  $payload
     */
    public function create(array $payload, ?string $idempotencyKey = null): LiveEventData
    {
        return $this->sendFor(new CreateLiveEventRequest($payload, $idempotencyKey));
    }

    /**
     * Changes a scheduled event's title, how people register and which room features are
     * on; fields left out keep their value. How people register is fixed once someone has
     * registered. A `video` event can't be edited here, and an event past `scheduled` is
     * a 409.
     *
     * @param  array{title?: string, registration_mode?: 'open'|'form'|'sso', sso_connections?: list<string>, room_features?: array{chat?: bool, qa?: bool, polls?: bool, reactions?: bool, cta?: bool, qa_hold?: bool}, custom_fields?: array<string, mixed>}  $payload
     */
    public function update(string $liveEventId, array $payload): LiveEventData
    {
        return $this->sendFor(new UpdateLiveEventRequest($liveEventId, $payload));
    }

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
     * Calls off an event before it airs and releases its booking; it then reads as
     * `cancelled`. An event that is already live or over is a 409.
     */
    public function cancel(string $liveEventId): LiveEventData
    {
        return $this->sendFor(new CancelLiveEventRequest($liveEventId));
    }

    /**
     * Everyone signed up for the event, oldest first, with their attendance. The join link
     * is never read back, so `joinUrl` is null on each. Walks every cursor page into one list.
     *
     * @return list<LiveEventRegistrationData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws ListPagingException When the server sends an empty `meta.next_cursor`, or one already followed.
     */
    public function registrations(string $liveEventId): array
    {
        return $this->sendForAllCursorPages(fn (): ListLiveEventRegistrationsRequest => new ListLiveEventRegistrationsRequest($liveEventId));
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

    /** A read never returns the join link, so `joinUrl` is null. */
    public function getRegistration(string $liveEventId, string $registrationId): LiveEventRegistrationData
    {
        return $this->sendFor(new GetLiveEventRegistrationRequest($liveEventId, $registrationId));
    }

    /**
     * Takes the person off the event: their join link stops working and the reminders
     * stop. A person who has already opened the room stays, with their attendance: a 409.
     */
    public function deleteRegistration(string $liveEventId, string $registrationId): void
    {
        $this->sendForNoContent(new DeleteLiveEventRegistrationRequest($liveEventId, $registrationId));
    }

    /**
     * Makes a new link a guest opens to join a Studio event backstage, with no account,
     * and turns off the one before it. The plan's limit on guests on the Stage still holds.
     * An event that is not a Studio event is a 409.
     */
    public function createGuestLink(string $liveEventId): StudioGuestLinkData
    {
        return $this->sendFor(new CreateStudioGuestLinkRequest($liveEventId));
    }

    /**
     * Turns off the event's guest link. A guest already in the Studio stays until they
     * leave. An event that is not a Studio event is a 409.
     */
    public function revokeGuestLink(string $liveEventId): void
    {
        $this->sendForNoContent(new RevokeStudioGuestLinkRequest($liveEventId));
    }
}
