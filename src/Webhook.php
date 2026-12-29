<?php

declare(strict_types=1);

namespace Lakeview\Sdk;

use Saloon\Config;
use SensitiveParameter;

/**
 * Tells whether Lakeview sent a webhook delivery.
 *
 * Lakeview sends two signature headers. `Lakeview-Signature` is `t=<seconds>,v1=<hex>`: the time
 * of sending, and the HMAC-SHA256 of that time, a dot and the body. `Signature` is the
 * HMAC-SHA256 of the body alone and says nothing about time.
 */
final class Webhook
{
    /**
     * True when the delivery is signed with one of the secrets. When `Lakeview-Signature` is present,
     * its signature must match and its time must be within the tolerance of this server's clock.
     * A delivery without `Lakeview-Signature` is refused.
     *
     * `requireTimestamp: false` lets a delivery without it pass on `Signature` alone, which anyone who
     * captured the delivery can send again at any time.
     *
     * Also ignore an event id you have already handled: inside the tolerance a captured delivery
     * still passes, and Lakeview can deliver an event twice.
     *
     * @param  string|array<array-key, mixed>  $secrets  The endpoint's signing secret, or a list of the new and the old one while you rotate it.
     * @param  string  $body  The request body exactly as it arrived, not decoded and encoded again.
     * @param  array<array-key, mixed>  $headers  The request headers by name, in any case; a value is a string or a list of them.
     * @param  int  $tolerance  How many seconds the time in `Lakeview-Signature` may differ from this server's clock.
     */
    public static function verify(#[SensitiveParameter] string|array $secrets, string $body, array $headers, int $tolerance = 300, bool $requireTimestamp = true): bool
    {
        // An empty secret would accept a delivery that anyone can sign.
        $secrets = array_filter((array) $secrets, static fn (#[SensitiveParameter] mixed $secret): bool => is_string($secret) && $secret !== '');

        $timestamped = self::header($headers, 'lakeview-signature');
        // A present header decides alone. Falling back to `Signature` here would let a captured
        // delivery pass again with its `Lakeview-Signature` spoiled on purpose.
        if ($timestamped !== null) {
            return self::timestampedSignatureIsGood($timestamped, $body, $secrets, $tolerance);
        }

        $signature = self::header($headers, 'signature');

        return ! $requireTimestamp && $signature !== null && self::isSigned($body, [$signature], $secrets);
    }

    /** @param  array<array-key, string>  $secrets */
    private static function timestampedSignatureIsGood(string $header, string $body, #[SensitiveParameter] array $secrets, int $tolerance): bool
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

        return count($times) === 1
            && preg_match('/\A[0-9]{1,15}\z/', $times[0]) === 1
            && abs(Config::now()->getTimestamp() - (int) $times[0]) <= $tolerance
            && self::isSigned($times[0].'.'.$body, $signatures, $secrets);
    }

    /**
     * @param  list<string>  $signatures
     * @param  array<array-key, string>  $secrets
     */
    private static function isSigned(string $signed, array $signatures, #[SensitiveParameter] array $secrets): bool
    {
        foreach ($secrets as $secret) {
            $expected = hash_hmac('sha256', $signed, $secret);
            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The first value of a header, or null when the request does not have it.
     *
     * @param  array<array-key, mixed>  $headers
     */
    private static function header(array $headers, string $name): ?string
    {
        $value = array_change_key_case($headers)[$name] ?? null;
        $value = is_array($value) ? array_values($value)[0] ?? null : $value;

        return is_string($value) ? $value : null;
    }
}
