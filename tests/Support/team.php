<?php

declare(strict_types=1);

function storageEnvelope(array $attributes = []): array
{
    return [
        'data' => [
            'id' => '42',
            'type' => 'storage-status',
            'attributes' => array_merge([
                'level_bytes' => 10_737_418_240,
                'ledger_bytes' => 10_737_418_240,
                'drift_bytes' => 0,
                'in_sync' => true,
                'synced_at' => '2026-06-22T08:00:00Z',
            ], $attributes),
        ],
    ];
}

function usageEnvelope(array $attributes = []): array
{
    return [
        'data' => [
            'id' => 'team-usage',
            'type' => 'team-usage',
            'attributes' => array_merge([
                'meters' => [
                    ['label' => 'Storage', 'meter' => 'storage', 'unit' => 'bytes', 'used' => 10_737_418_240, 'cap' => 107_374_182_400, 'unlimited' => false, 'projected' => null, 'projected_overage' => false],
                    ['label' => 'Processing', 'meter' => 'processing', 'unit' => 'seconds', 'used' => 42, 'cap' => 1000, 'unlimited' => false, 'projected' => 60, 'projected_overage' => false],
                ],
                'entitlements' => [
                    'live_streaming' => true,
                ],
                'budget' => ['budget_cents' => 5000, 'projected_overage_cents' => 1200, 'headroom_cents' => 3800, 'state' => 'under'],
                'live' => ['guests_on_stage' => 4, 'room_level' => 2000, 'webinar_emails' => ['month' => '2026-12', 'sent' => 1250, 'level' => 100_000]],
            ], $attributes),
        ],
    ];
}

function tokenResource(string $id, string $name, array $abilities): array
{
    return [
        'id' => $id,
        'type' => 'api-tokens',
        'attributes' => [
            'name' => $name,
            'abilities' => $abilities,
            'last_used_at' => '2026-06-20T12:00:00Z',
            'created_at' => '2026-06-01T09:00:00Z',
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function capabilitiesEnvelope(): array
{
    return [
        'data' => [
            [
                'id' => 'show_video',
                'type' => 'capabilities',
                'attributes' => [
                    'ability' => 'videos:read',
                    'feature' => null,
                    'cost_model' => ['meters' => []],
                    'operation' => ['method' => 'get', 'path' => '/v1/videos/{video}'],
                ],
            ],
        ],
        'meta' => ['plan' => ['webinars' => true, 'studio' => true]],
    ];
}
