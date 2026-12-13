<?php

declare(strict_types=1);

function liveEventResource(string $id = 'lev-1', array $attributeOverrides = []): array
{
    return [
        'id' => $id,
        'type' => 'live-events',
        'attributes' => array_merge([
            'title' => 'Product launch',
            'source' => 'encoder',
            'state' => 'scheduled',
            'scheduled_start_at' => '2026-12-20T15:00:00.000000Z',
            'timezone' => 'Europe/Amsterdam',
            'went_live_at' => null,
            'ended_at' => null,
            'page_url' => "https://media.example.test/live/r/{$id}",
            'live_stream_id' => 'ls-1',
            'replay_video_id' => null,
        ], $attributeOverrides),
    ];
}

function registrationResource(string $id = 'reg-1', array $attributeOverrides = []): array
{
    return [
        'id' => $id,
        'type' => 'registrations',
        'attributes' => array_merge([
            'live_event_id' => 'lev-1',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@example.com',
            'registered_at' => '2026-12-14T09:30:00.000000Z',
            'attended' => true,
            'first_joined_at' => '2026-12-20T15:01:00.000000Z',
            'minutes_watched' => 42.5,
        ], $attributeOverrides),
    ];
}

/** A cursor page: `$nextCursor` null says no page follows. */
function cursorPage(array $items, ?string $nextCursor = null): array
{
    return [
        'data' => $items,
        'links' => ['first' => null, 'last' => null, 'prev' => null, 'next' => null],
        'meta' => ['path' => 'https://withlakeview.com/api/v1/live-events', 'per_page' => 25, 'next_cursor' => $nextCursor, 'prev_cursor' => null],
    ];
}
