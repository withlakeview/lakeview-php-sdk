<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Http;

use Closure;
use Lakeview\Sdk\LakeviewException;
use Saloon\Config;
use Saloon\Data\MultipartValue;
use Saloon\Enums\Method;
use Saloon\Http\PendingRequest;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Repositories\Body\MultipartBodyRepository;

/**
 * What every generated request shares: its path ids are encoded, a write carries an
 * Idempotency-Key, and its answer is read into a Data class.
 *
 * @template-covariant T
 */
abstract class ApiRequest extends Request
{
    /** Seconds for Lakeview to answer a request that carries a file: the file has to travel, and Lakeview may check it first. */
    private const int FILE_REQUEST_TIMEOUT = 300;

    /**
     * Seconds for all tries of a write or export, waits included. PHP may end a web
     * request after 30 seconds, and an SDK error tells the caller more than that does.
     */
    private const float CALL_BUDGET = 29.0;

    /** Seconds for one such try. Lakeview may need 25 seconds to list export files or join upload parts. */
    private const float TRY_TIMEOUT = 26.0;

    /** Seconds that must be left for another try: half a second for the longest wait between two tries, and one for the answer. */
    private const float NEXT_TRY = 1.5;

    /** An export GET starts a fresh file listing on every try. A write can get its stored answer. */
    private const float EXPORT_RETRY_MINIMUM = 8.0;

    protected ?string $idempotencyKey = null;

    /** Seconds since 1970, or zero when only the per-try timeout applies. */
    private float $deadline = 0.0;

    /** True from the moment another try is allowed until it is sent. */
    private bool $triesAgain = false;

    /**
     * Reads the successful answer.
     *
     * @return T
     *
     * @throws LakeviewException
     */
    abstract public function read(Response $response): mixed;

    /**
     * Every write carries a key, the caller's or a fresh UUID. Saloon sends the same
     * instance again on a retry, so every try carries the same key and the server applies
     * the write once.
     */
    public function boot(PendingRequest $pendingRequest): void
    {
        if ($this->method !== Method::GET) {
            // Lakeview takes 1 to 255 printable ASCII characters, not all of them spaces. Any other key of the caller's is refused here, before anything is sent.
            if ($this->idempotencyKey !== null && (trim($this->idempotencyKey) === '' || preg_match('/\A[\x20-\x7e]{1,255}\z/', $this->idempotencyKey) !== 1)) {
                throw LakeviewException::invalidArgument('An idempotency key is 1 to 255 printable ASCII characters, and not blank.');
            }
            $pendingRequest->headers()->add('Idempotency-Key', $this->idempotencyKey ??= self::uuid());
        }

        if ($pendingRequest->body() instanceof MultipartBodyRepository) {
            $pendingRequest->config()->add('timeout', self::FILE_REQUEST_TIMEOUT);
        } elseif ($this->method !== Method::GET || str_ends_with($this->resolveEndpoint(), '/export') || str_starts_with($this->resolveEndpoint(), '/exports/')) {
            // The same instance can be sent a second time, and that call has its own time.
            if (! $this->triesAgain) {
                $this->deadline = self::now() + self::CALL_BUDGET;
            }
            $this->triesAgain = false;
            $pendingRequest->config()->add('timeout', min(self::TRY_TIMEOUT, $this->secondsLeft()));
        }
    }

    /**
     * Allows another try after a wait of this many seconds, or refuses it when it does not fit in
     * the time the call has. An allowed try keeps the time of the call it belongs to.
     */
    public function allowAnotherTry(int $wait, bool $noAnswer = false): bool
    {
        $minimum = $noAnswer && $this->method === Method::GET ? self::EXPORT_RETRY_MINIMUM : self::NEXT_TRY;
        $this->triesAgain = $this->deadline === 0.0 || $this->secondsLeft() >= $wait + $minimum;

        return $this->triesAgain;
    }

    /**
     * What to do after a failure of a call that finishes an upload, and nothing for any other
     * call. Lakeview may still do the work, so a caller who uploads the file again can get it twice.
     */
    public function adviceAfterFailure(): string
    {
        if (! $this->finishesUpload()) {
            return '';
        }
        $statuses = '`completed` means it worked, `finalizing` that Lakeview is still working on it, `uploading` that you can send this call again, and `failed` or `cancelled` that you need a new upload.';
        $endpoint = explode('/', $this->resolveEndpoint());

        return array_pop($endpoint) === 'finalize'
            ? " Don't upload the file again before you read its Upload Session with uploads()->get('".array_pop($endpoint)."'): {$statuses}"
            : " Don't upload the file again before you read the Upload Session you sent, with uploads()->get(): {$statuses}";
    }

    /**
     * An id may come from untrusted input: unencoded, a `/`, `?` or `#` in it would send the
     * request, with the caller's token, to another path. Encoding leaves an empty id, `.`
     * and `..` as they are, and a server reads those as another path, so they are refused.
     */
    protected function id(string $id): string
    {
        if (in_array($id, ['', '.', '..'], true)) {
            throw LakeviewException::invalidArgument("'{$id}' cannot be an id: an id is never empty, '.' or '..'.");
        }

        return rawurlencode($id);
    }

    /**
     * @template R
     *
     * @param  Closure(array<string, mixed>, array<int, array<string, mixed>>=): R  $reader
     * @param  bool  $included  False for a reader that doesn't take the answer's `included`: given it all the same, it would
     *                          stand in a stack trace with its credentials in the open.
     * @return R
     */
    protected function one(Response $response, Closure $reader, bool $included = true): mixed
    {
        $data = (array) ($response->json('data') ?? throw LakeviewException::missingField('data'));

        return $included ? $reader($data, (array) $response->json('included')) : $reader($data);
    }

    /**
     * @template R
     *
     * @param  Closure(array<string, mixed>, array<int, array<string, mixed>>=): R  $reader
     * @param  bool  $included  As in `one()`.
     * @return list<R>
     */
    protected function many(Response $response, Closure $reader, bool $included = true): array
    {
        $related = $included ? [(array) $response->json('included')] : [];

        // A loop, not array_map(): a stack trace records the arguments of array_map(), which
        // would be every resource of the answer with its credentials.
        $read = [];
        foreach ((array) $response->json('data') as $resource) {
            $read[] = $reader($resource, ...$related);
        }

        return $read;
    }

    /**
     * A multipart body: each field of `$files` is the path of a file to send, every other a plain value.
     *
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $files
     * @return list<MultipartValue>
     */
    protected function parts(array $payload, array $files): array
    {
        $parts = [];
        foreach ($payload as $name => $value) {
            if (! in_array($name, $files, true)) {
                $parts[] = new MultipartValue($name, (string) $value);

                continue;
            }
            $stream = @fopen((string) $value, 'rb');
            if ($stream === false) {
                throw LakeviewException::invalidArgument("Cannot read '{$value}', the file to send as `{$name}`.");
            }
            $parts[] = new MultipartValue($name, $stream, basename((string) $value));
        }

        return $parts;
    }

    private static function now(): float
    {
        return (float) Config::now()->format('U.u');
    }

    /** A random UUID, version 4. */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        // The version and the variant have fixed bits.
        $bytes[6] = chr(ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /** These calls are answered only when storage has put the uploaded parts together. */
    private function finishesUpload(): bool
    {
        return $this->method === Method::POST && preg_match('#/(finalize|replace-source)$#', $this->resolveEndpoint()) === 1;
    }

    /** At least a millisecond, because a time limit of 0 means none. */
    private function secondsLeft(): float
    {
        return max(0.001, $this->deadline - self::now());
    }
}
