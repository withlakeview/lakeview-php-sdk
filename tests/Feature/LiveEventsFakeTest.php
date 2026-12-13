<?php

declare(strict_types=1);

use Lakeview\Sdk\Facades\Lakeview;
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
use Lakeview\Sdk\Requests\Team\GetTeamUsageRequest;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Response;
use Saloon\Laravel\Facades\Saloon;

function sentLiveEventRequest(string $class, Method $method, string $path, ?array $body = null, ?array $query = null): void
{
    Saloon::assertSent(function ($request, Response $response) use ($class, $method, $path, $body, $query): bool {
        $sent = $response->getPendingRequest();

        return $request instanceof $class
            && $sent->getMethod() === $method
            && $sent->getUrl() === "https://withlakeview.com/api/v1/live-events{$path}"
            && ($body === null || $sent->body()?->all() === $body)
            && ($query === null || $sent->query()->all() === $query);
    });
}

it('creates an encoder event and reads the ingest credentials from the document meta', function (): void {
    Saloon::fake([CreateLiveEventRequest::class => MockResponse::make([
        'data' => liveEventResource(),
        'meta' => ['ingest' => ['server_url' => 'rtmps://ingest.example.test/live', 'stream_key' => 'sk-1']],
    ], 201)]);
    $payload = ['source' => 'encoder', 'title' => 'Product launch', 'scheduled_start_at' => '2026-12-20T15:00:00Z', 'timezone' => 'Europe/Amsterdam'];

    $event = Lakeview::liveEvents()->create($payload);

    expect($event->toArray())->toBe([
        'id' => 'lev-1',
        'title' => 'Product launch',
        'source' => 'encoder',
        'state' => 'scheduled',
        'scheduledStartAt' => '2026-12-20T15:00:00.000000Z',
        'timezone' => 'Europe/Amsterdam',
        'wentLiveAt' => null,
        'endedAt' => null,
        'pageUrl' => 'https://media.example.test/live/r/lev-1',
        'liveStreamId' => 'ls-1',
        'replayVideoId' => null,
        'ingestServerUrl' => 'rtmps://ingest.example.test/live',
        'ingestStreamKey' => 'sk-1',
    ]);
    sentLiveEventRequest(CreateLiveEventRequest::class, Method::POST, '', $payload);
});

it('sends the caller\'s own idempotency key on create', function (): void {
    Saloon::fake([CreateLiveEventRequest::class => MockResponse::make(['data' => liveEventResource('lev-1', ['source' => 'studio'])], 201)]);

    $event = Lakeview::liveEvents()->create(['source' => 'studio', 'title' => 'Panel', 'scheduled_start_at' => '2026-12-20T15:00:00Z'], 'my-key');

    expect($event->ingestServerUrl)->toBeNull()
        ->and($event->ingestStreamKey)->toBeNull();
    Saloon::assertSent(fn ($request, Response $response): bool => $response->getPendingRequest()->headers()->get('Idempotency-Key') === 'my-key');
});

it('lists events with their filters across cursor pages', function (): void {
    Saloon::fake([ListLiveEventsRequest::class => MockResponse::make(cursorPage([liveEventResource('lev-1')]), 200)]);

    $events = Lakeview::liveEvents()->list(state: 'scheduled', from: '2026-12-01', to: '2026-12-31');

    expect(array_map(fn (\Lakeview\Sdk\Data\LiveEventData $event): string => $event->id, $events))->toBe(['lev-1']);
    sentLiveEventRequest(ListLiveEventsRequest::class, Method::GET, '', query: ['filter[state]' => 'scheduled', 'filter[from]' => '2026-12-01', 'filter[to]' => '2026-12-31']);
});

it('reads, updates, reschedules and cancels an event', function (): void {
    Saloon::fake([
        GetLiveEventRequest::class => MockResponse::make(['data' => liveEventResource()], 200),
        UpdateLiveEventRequest::class => MockResponse::make(['data' => liveEventResource('lev-1', ['title' => 'Renamed'])], 200),
        RescheduleLiveEventRequest::class => MockResponse::make(['data' => liveEventResource('lev-1', ['live_stream_id' => 'ls-2'])], 200),
        CancelLiveEventRequest::class => MockResponse::make(['data' => liveEventResource('lev-1', ['state' => 'cancelled'])], 200),
    ]);
    $events = Lakeview::liveEvents();

    expect($events->get('lev-1')->pageUrl)->toBe('https://media.example.test/live/r/lev-1')
        ->and($events->update('lev-1', ['title' => 'Renamed', 'room_features' => ['qa' => true]])->title)->toBe('Renamed')
        ->and($events->reschedule('lev-1', '2026-12-21T15:00:00Z')->liveStreamId)->toBe('ls-2')
        ->and($events->cancel('lev-1')->state)->toBe('cancelled');

    sentLiveEventRequest(GetLiveEventRequest::class, Method::GET, '/lev-1');
    sentLiveEventRequest(UpdateLiveEventRequest::class, Method::PATCH, '/lev-1', ['title' => 'Renamed', 'room_features' => ['qa' => true]]);
    sentLiveEventRequest(RescheduleLiveEventRequest::class, Method::POST, '/lev-1/reschedule', ['scheduled_start_at' => '2026-12-21T15:00:00Z']);
    sentLiveEventRequest(CancelLiveEventRequest::class, Method::POST, '/lev-1/cancel');
});

it('sends the timezone on reschedule only when given', function (): void {
    Saloon::fake([RescheduleLiveEventRequest::class => MockResponse::make(['data' => liveEventResource()], 200)]);

    Lakeview::liveEvents()->reschedule('lev-1', '2026-12-21T15:00:00Z', 'Europe/London');

    sentLiveEventRequest(RescheduleLiveEventRequest::class, Method::POST, '/lev-1/reschedule', ['scheduled_start_at' => '2026-12-21T15:00:00Z', 'timezone' => 'Europe/London']);
});

it('adds a registration and returns its join link', function (): void {
    Saloon::fake([CreateLiveEventRegistrationRequest::class => MockResponse::make(['data' => registrationResource('reg-1', [
        'attended' => false, 'first_joined_at' => null, 'minutes_watched' => 0, 'join_url' => 'https://media.example.test/live/r/reg-1?join=jt-1',
    ])], 201)]);

    $registration = Lakeview::liveEvents()->createRegistration('lev-1', 'Ada', 'Lovelace', 'ada@example.com', notify: false);

    expect($registration->toArray())->toBe([
        'id' => 'reg-1',
        'liveEventId' => 'lev-1',
        'firstName' => 'Ada',
        'lastName' => 'Lovelace',
        'email' => 'ada@example.com',
        'registeredAt' => '2026-12-14T09:30:00.000000Z',
        'attended' => false,
        'firstJoinedAt' => null,
        'minutesWatched' => 0.0,
        'joinUrl' => 'https://media.example.test/live/r/reg-1?join=jt-1',
    ]);
    sentLiveEventRequest(CreateLiveEventRegistrationRequest::class, Method::POST, '/lev-1/registrations', [
        'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada@example.com', 'notify' => false,
    ]);
});

it('reads registrations with their attendance and no join link', function (): void {
    Saloon::fake([
        ListLiveEventRegistrationsRequest::class => MockResponse::make(cursorPage([registrationResource('reg-1'), registrationResource('reg-2', ['first_name' => null, 'last_name' => null, 'email' => null])]), 200),
        GetLiveEventRegistrationRequest::class => MockResponse::make(['data' => registrationResource()], 200),
    ]);

    $registrations = Lakeview::liveEvents()->registrations('lev-1');
    $registration = Lakeview::liveEvents()->getRegistration('lev-1', 'reg-1');

    expect($registrations)->toHaveCount(2)
        ->and($registrations[1]->email)->toBeNull()
        ->and($registration->attended)->toBeTrue()
        ->and($registration->minutesWatched)->toBe(42.5)
        ->and($registration->joinUrl)->toBeNull();
    sentLiveEventRequest(ListLiveEventRegistrationsRequest::class, Method::GET, '/lev-1/registrations');
    sentLiveEventRequest(GetLiveEventRegistrationRequest::class, Method::GET, '/lev-1/registrations/reg-1');
});

it('removes a registration', function (): void {
    Saloon::fake([DeleteLiveEventRegistrationRequest::class => MockResponse::make('', 204)]);

    Lakeview::liveEvents()->deleteRegistration('lev-1', 'reg-1');

    sentLiveEventRequest(DeleteLiveEventRegistrationRequest::class, Method::DELETE, '/lev-1/registrations/reg-1');
});

it('makes and revokes a Studio guest link', function (): void {
    Saloon::fake([
        CreateStudioGuestLinkRequest::class => MockResponse::make(['data' => [
            'id' => 'lev-1', 'type' => 'studio-guest-links',
            'attributes' => ['url' => 'https://media.example.test/studio/guest/abc', 'expires_at' => '2026-12-21T15:00:00Z'],
        ]], 201),
        RevokeStudioGuestLinkRequest::class => MockResponse::make('', 204),
    ]);

    $link = Lakeview::liveEvents()->createGuestLink('lev-1');
    Lakeview::liveEvents()->revokeGuestLink('lev-1');

    expect($link->toArray())->toBe(['id' => 'lev-1', 'url' => 'https://media.example.test/studio/guest/abc', 'expiresAt' => '2026-12-21T15:00:00Z']);
    sentLiveEventRequest(CreateStudioGuestLinkRequest::class, Method::POST, '/lev-1/studio/guest-link');
    sentLiveEventRequest(RevokeStudioGuestLinkRequest::class, Method::DELETE, '/lev-1/studio/guest-link');
});

it('reads the Live plan levels on usage, and null on a plan without webinars', function (): void {
    Saloon::fake([GetTeamUsageRequest::class => MockResponse::make(usageEnvelope(), 200)]);

    $live = Lakeview::team()->usage()->live;

    expect($live?->guestsOnStage)->toBe(4)
        ->and($live?->roomLevel)->toBe(2000)
        ->and($live?->webinarEmails->toArray())->toBe(['month' => '2026-12', 'sent' => 1250, 'level' => 100_000]);

    Saloon::fake([GetTeamUsageRequest::class => MockResponse::make(usageEnvelope(['live' => null]), 200)]);

    expect(Lakeview::team()->usage()->live)->toBeNull();
});
