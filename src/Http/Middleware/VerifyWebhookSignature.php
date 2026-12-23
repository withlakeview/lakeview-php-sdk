<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects a webhook delivery with 403 unless it is signed with one of the configured secrets.
 * The secret comes from config, so a rotated secret takes effect when the app next boots. With
 * cached config, the old secret stays in use until `config:cache` is run again.
 *
 * Lakeview sends two signature headers. `Lakeview-Signature` is `t=<seconds>,v1=<hex>`: the time
 * of sending, and the HMAC-SHA256 of that time, a dot and the body. A delivery that carries it
 * passes only when that signature is good and the time is within `webhook.tolerance` seconds of
 * this server's clock, so a captured delivery stops passing a few minutes later. `Signature` is
 * the HMAC-SHA256 of the body alone and says nothing about time.
 *
 * A delivery without `Lakeview-Signature` passes on `Signature` alone unless
 * `webhook.require_timestamp` is on. Someone replaying a captured delivery can leave the header
 * out, so only that setting stops a replay. Handlers should also ignore an event id they have
 * already handled, which covers a replay inside the tolerance.
 *
 * Configure a list of secrets, new and old, while rotating one.
 */
final class VerifyWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secrets = array_filter(
            (array) config('lakeview-sdk.webhook.secret'),
            fn (mixed $secret): bool => is_string($secret) && $secret !== '',
        );
        $body = $request->getContent();
        $timestamped = $request->headers->get('Lakeview-Signature');

        // A present header decides alone. Falling back to `Signature` here would let a captured
        // delivery pass again with its `Lakeview-Signature` spoiled on purpose.
        if ($timestamped !== null) {
            abort_unless($this->timestampedSignatureIsGood($timestamped, $body, $secrets), 403);

            return $next($request);
        }

        $received = $request->headers->get('Signature');

        if (config('lakeview-sdk.webhook.require_timestamp') || $received === null || $received === '') {
            abort(403);
        }

        foreach ($secrets as $secret) {
            $expected = hash_hmac('sha256', $body, $secret);

            if (hash_equals($expected, $received)) {
                return $next($request);
            }
        }

        abort(403);
    }

    /**
     * @param  array<array-key, string>  $secrets
     */
    private function timestampedSignatureIsGood(string $header, string $body, array $secrets): bool
    {
        $times = [];
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$name, $value] = [...explode('=', $part, 2), ''];

            if ($name === 't') {
                $times[] = $value;
            } elseif ($name === 'v1') {
                $signatures[] = $value;
            }
        }

        if (count($times) !== 1 || preg_match('/\A[0-9]{1,15}\z/', $times[0]) !== 1) {
            return false;
        }

        $tolerance = (int) (config('lakeview-sdk.webhook.tolerance') ?? 300);

        if (abs(Date::now()->getTimestamp() - (int) $times[0]) > $tolerance) {
            return false;
        }

        foreach ($secrets as $secret) {
            $expected = hash_hmac('sha256', $times[0].'.'.$body, $secret);

            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    return true;
                }
            }
        }

        return false;
    }
}
