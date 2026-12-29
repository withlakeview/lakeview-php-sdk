<?php

declare(strict_types=1);

namespace Lakeview\Sdk;

use JsonException;
use Lakeview\Sdk\Data\WireAttributes;
use RuntimeException;
use Saloon\Http\Response;
use Throwable;
use TypeError;

/**
 * The one error this SDK throws. `$kind` says what went wrong: a code of the API
 * (`resource_not_found`, `rate_limited`), `unknown` for an error answer with another code
 * or none, or one of the SDK's own:
 *
 * - `transport`: no answer arrived on any try, or a 2xx answer was not a JSON:API document.
 * - `missing_field`: a 2xx answer left out, or sent as null, a field the API always sends
 *   (`$field`). The request may have done its work on the server.
 * - `list_paging`: a paged list could not be read whole.
 * - `storage`: a request to a presigned storage URL failed for good.
 * - `invalid_argument`: the caller's input cannot work; nothing was sent.
 */
final class LakeviewException extends RuntimeException
{
    /** The category of each code the API sends, for an error answer without `meta.category`. */
    private const array CATEGORIES = [
        'validation_failed' => 'invalid_request',
        'resource_not_found' => 'invalid_request',
        'method_not_allowed' => 'invalid_request',
        'idempotency_key_reused' => 'invalid_request',
        'idempotency_conflict_in_flight' => 'invalid_request',
        'live_stream_state_conflict' => 'invalid_request',
        'live_event_not_live' => 'invalid_request',
        'event_file_wrong_type' => 'invalid_request',
        'event_file_too_large' => 'invalid_request',
        'event_file_limit_reached' => 'invalid_request',
        'event_file_infected' => 'invalid_request',
        'conflict' => 'invalid_request',
        'request_rejected' => 'invalid_request',
        'forbidden' => 'authorization',
        'missing_ability' => 'authorization',
        'team_blocked' => 'authorization',
        'unauthenticated' => 'authentication',
        'rate_limited' => 'rate_limit',
        'storage_quota_exceeded' => 'quota',
        'feature_not_on_plan' => 'quota',
        'allowance_exceeded' => 'quota',
        'overage_budget_exceeded' => 'quota',
        'overage_limit_reached' => 'quota',
        'live_allowance_exhausted' => 'quota',
        'live_concurrency_limit_reached' => 'quota',
        'provider_budget_exhausted' => 'provider',
        'live_capacity_unavailable' => 'provider',
        'live_bridge_dispatch_failed' => 'provider',
        'upload_size_unverified' => 'server',
        'event_file_check_unavailable' => 'server',
        'service_unavailable' => 'server',
        'server_error' => 'server',
    ];

    /**
     * @param  string  $errorCode  The API's `code` as sent; empty when the error is not the API's or has none.
     * @param  ?int  $status  The HTTP status; null when no answer arrived or nothing was sent.
     * @param  bool  $retryable  The API's `meta.retryable`; without it, true only for a 429 or a 5xx.
     * @param  array<string, mixed>  $meta  The error document's top-level `meta`: a quota or budget refusal has the cost estimate under `cost`.
     */
    public function __construct(
        string $message,
        public readonly string $kind,
        public readonly string $errorCode = '',
        public readonly ?int $status = null,
        public readonly ?string $category = null,
        public readonly ?string $title = null,
        public readonly ?string $detail = null,
        public readonly ?string $remediation = null,
        public readonly bool $retryable = false,
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?string $docsUrl = null,
        public readonly ?string $field = null,
        public readonly array $meta = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The error an error answer of the API stands for. A body that is no error document reads as `unknown`.
     *
     * @param  string  $advice  Ends the message when another try can work.
     */
    public static function fromResponse(Response $response, string $advice = ''): self
    {
        try {
            $body = $response->json();
        } catch (JsonException|TypeError) {
            // Saloon throws TypeError on a body that decodes to a scalar; such a body reads as empty.
            $body = [];
        }
        $body = is_array($body) ? $body : [];
        $first = $body['errors'][0] ?? null;
        $error = new WireAttributes(is_array($first) ? $first : []);
        $meta = $error->object('meta');
        $code = $error->stringOrNull('code') ?? '';
        $kind = isset(self::CATEGORIES[$code]) ? $code : 'unknown';
        $status = $response->status();
        $retryable = $meta->raw('retryable');
        $retryable = is_bool($retryable) ? $retryable : ($status === 429 || $status >= 500);
        $seconds = $meta->raw('retry_after_seconds');
        if (! is_numeric($seconds)) {
            $seconds = $response->header('Retry-After');
        }
        $title = $error->stringOrNull('title');
        $detail = $error->stringOrNull('detail');
        $reason = $detail === null || $detail === '' ? (string) $title : $detail;

        return new self(
            message: "Lakeview answered {$status} ({$kind})".($reason === '' ? '.' : ": {$reason}").($retryable ? $advice : ''),
            kind: $kind,
            errorCode: $code,
            status: $status,
            category: $meta->stringOrNull('category') ?? self::CATEGORIES[$code] ?? null,
            title: $title,
            detail: $detail,
            remediation: $meta->stringOrNull('remediation'),
            retryable: $retryable,
            // Rounded up and kept between 1 and 300 seconds, so one hint can neither spin nor hold the caller.
            retryAfterSeconds: is_numeric($seconds) ? (int) max(1, min(300, ceil((float) $seconds))) : null,
            docsUrl: $error->object('links')->stringOrNull('about'),
            meta: is_array($body['meta'] ?? null) ? $body['meta'] : [],
        );
    }

    public static function invalidArgument(string $message): self
    {
        return new self($message, 'invalid_argument');
    }

    public static function missingField(string $field): self
    {
        return new self("No value for `{$field}`, which the API always sends.", 'missing_field', field: $field);
    }

    /** The same error with the status of the answer it was found in. */
    public function withStatus(int $status): self
    {
        return new self($this->getMessage(), $this->kind, status: $status, field: $this->field, previous: $this);
    }
}
