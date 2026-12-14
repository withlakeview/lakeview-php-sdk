<?php

declare(strict_types=1);

/**
 * `pollAfter` sets the operation's own `poll_after_seconds`, which wins when set.
 * `metaPollAfter` sets the top-level `meta.poll_after_seconds`, used when the first is null.
 *
 * @param  array<string, mixed>|null  $result
 * @param  array{class?: string|null, reason?: string|null}|null  $error
 */
function operationEnvelope(
    string $status,
    ?int $pollAfter = null,
    ?array $result = null,
    ?array $error = null,
    string $id = 'op-1',
    string $type = 'media.transcode',
    ?int $metaPollAfter = null,
    ?string $statusReason = null,
): array {
    return [
        'data' => [
            'id' => $id,
            'type' => 'operations',
            'attributes' => [
                'type' => $type,
                'status' => $status,
                'status_reason' => $statusReason,
                'progress' => [
                    'percentage' => 0,
                    'stages' => ['transcode' => ['status' => 'pending', 'percentage' => 0]],
                ],
                'result' => $result,
                'error' => $error,
                'poll_after_seconds' => $pollAfter,
            ],
        ],
        'meta' => ['poll_after_seconds' => $metaPollAfter],
    ];
}
