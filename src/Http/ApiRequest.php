<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Http;

use Closure;
use Illuminate\Support\Str;
use Lakeview\Sdk\LakeviewException;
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

    protected ?string $idempotencyKey = null;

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
            $pendingRequest->headers()->add('Idempotency-Key', $this->idempotencyKey ??= (string) Str::uuid());
        }

        if ($pendingRequest->body() instanceof MultipartBodyRepository) {
            $pendingRequest->config()->add('timeout', self::FILE_REQUEST_TIMEOUT);
        }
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
        $data = (array) $response->json('data');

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
}
