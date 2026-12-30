<?php

declare(strict_types=1);

namespace Lakeview\Sdk;

use Closure;
use Composer\InstalledVersions;
use JsonException;
use Lakeview\Sdk\Data\WireAttributes;
use Lakeview\Sdk\Http\ApiRequest;
use Saloon\Config;
use Saloon\Contracts\Authenticator;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Auth\TokenAuthenticator;
use Saloon\Http\Connector;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\Traits\Plugins\HasTimeout;
use SensitiveParameter;
use TypeError;

final class LakeviewConnector extends Connector
{
    use HasTimeout;

    /** How many times in all a page-numbered list is read from page 1 before the SDK gives up on one that keeps getting shorter. */
    private const int PAGED_LIST_READS = 3;

    public ?int $tries = 3;

    public ?int $retryInterval = 250;

    public ?bool $useExponentialBackoff = true;

    /** An error answer that won't be tried again comes back as a Response; `ask()` turns it into a LakeviewException. */
    public ?bool $throwOnMaxTries = false;

    /** Seconds to reach Lakeview. A caller often waits inside a web request, so an unreachable Lakeview must fail fast. */
    protected int $connectTimeout = 3;

    /** Seconds per try for a GET. Exports, writes and file transfers set their own limits. */
    protected int $requestTimeout = 8;

    public function __construct(
        protected string $baseUrl,
        #[SensitiveParameter] protected ?string $token = null,
    ) {}

    public function resolveBaseUrl(): string
    {
        return rtrim($this->baseUrl, '/');
    }

    /**
     * Sends a request, with retries, and reads its answer.
     *
     * @template T
     *
     * @param  ApiRequest<T>  $request
     * @return T
     *
     * @throws LakeviewException
     */
    public function ask(ApiRequest $request): mixed
    {
        return $this->read($request, $this->answerTo($request));
    }

    /**
     * Asks for page 1, 2 and on up to `meta.last_page`, and returns every item as one list.
     * Pages are counted by position, so an item deleted between two requests moves a later
     * item onto a page already read. So when `meta.total` drops below the highest total
     * seen, the list is read again from page 1, up to PAGED_LIST_READS reads in all. A list
     * that grows is not read again: an added item only pushes one already read onto the
     * next page, and that item is kept once, as it was last read.
     *
     * @template T of object{id: string}
     *
     * @param  Closure(): ApiRequest<list<T>>  $newRequest
     * @return list<T>
     *
     * @throws LakeviewException
     */
    public function pages(Closure $newRequest): array
    {
        for ($read = 1; ; $read++) {
            $items = $this->pagesOnce($newRequest);
            if ($items !== null) {
                return $items;
            }
            if ($read === self::PAGED_LIST_READS) {
                throw new LakeviewException('The list kept getting shorter while its pages were read, so it cannot be read whole. Ask for it again later.', 'list_paging', retryable: true);
            }
        }
    }

    /**
     * Asks again with each `meta.next_cursor` until the server sends null, and returns every item as one list.
     *
     * @template T
     *
     * @param  Closure(): ApiRequest<list<T>>  $newRequest
     * @return list<T>
     *
     * @throws LakeviewException
     */
    public function cursorPages(Closure $newRequest): array
    {
        $items = [];
        $cursor = null;
        $followed = [];
        do {
            $request = $newRequest();
            if ($cursor !== null) {
                $request->query()->add('cursor', $cursor);
            }
            $response = $this->answerTo($request);
            $items = [...$items, ...$this->read($request, $response)];
            $meta = (array) $response->json('meta');
            // Only a null says no page follows; a missing key says nothing.
            if (! array_key_exists('next_cursor', $meta)) {
                throw LakeviewException::missingField('next_cursor')->withStatus($response->status());
            }
            $cursor = $meta['next_cursor'];
            if ($cursor !== null && ! is_scalar($cursor)) {
                throw new LakeviewException('The server sent a `meta.next_cursor` that is neither text nor a number, so the rest of the list cannot be read.', 'list_paging');
            }
            $cursor = $cursor === null ? null : (string) $cursor;
            // Following an empty cursor, or one already followed, would ask for the same pages without end.
            if ($cursor === '' || ($cursor !== null && isset($followed[$cursor]))) {
                throw new LakeviewException('The server sent an empty `meta.next_cursor`, or one it had already sent, so the rest of the list cannot be read.', 'list_paging');
            }
            $followed[(string) $cursor] = true;
        } while ($cursor !== null);

        return $items;
    }

    /**
     * Tries again when the answer's `meta.retryable` says so, and without it on a 429 or a 5xx.
     * A longer server wait would tie up a PHP worker. Short waits add to Saloon's backoff.
     * Writes without files and exports skip a try that would exceed their time limit.
     */
    public function handleRetry(FatalRequestException|RequestException $exception, Request $request): bool
    {
        $error = $exception instanceof RequestException ? LakeviewException::fromResponse($exception->getResponse()) : null;
        if ($error instanceof LakeviewException && ! $error->retryable) {
            return false;
        }
        $wait = $error->retryAfterSeconds ?? 0;
        if ($wait > 5 || ($request instanceof ApiRequest && ! $request->allowAnotherTry($wait, noAnswer: $exception instanceof FatalRequestException))) {
            return false;
        }
        if ($wait > 0) {
            Config::sleep($wait * 1_000_000);
        }

        return true;
    }

    /** Without a token the request goes out unauthenticated. */
    protected function defaultAuth(): ?Authenticator
    {
        return $this->token === null || $this->token === '' ? null : new TokenAuthenticator($this->token);
    }

    /** @return array<string, string> */
    protected function defaultHeaders(): array
    {
        $version = InstalledVersions::isInstalled('lakeview/php-sdk') ? InstalledVersions::getPrettyVersion('lakeview/php-sdk') : null;

        return [
            'Accept' => 'application/vnd.api+json',
            'User-Agent' => 'lakeview-php-sdk/'.ltrim($version ?? 'unknown', 'v'),
        ];
    }

    /**
     * One walk from page 1. Null when `meta.total` dropped, so the walk must start over.
     *
     * @template T of object{id: string}
     *
     * @param  Closure(): ApiRequest<list<T>>  $newRequest
     * @return ?list<T>
     */
    private function pagesOnce(Closure $newRequest): ?array
    {
        $items = [];
        $page = 0;
        $highestTotal = null;
        $firstLastPage = null;
        do {
            $page++;
            $request = $newRequest();
            $request->query()->add('page', $page);
            $response = $this->answerTo($request);
            $pageItems = $this->read($request, $response);
            [$lastPage, $total] = $this->read($request, $response, static function (Response $response): array {
                $meta = new WireAttributes((array) $response->json('meta'));

                return [
                    $meta->nullableInt('last_page') ?? throw LakeviewException::missingField('last_page'),
                    $meta->nullableInt('total') ?? throw LakeviewException::missingField('total'),
                ];
            });
            $firstLastPage ??= $lastPage;
            if ($highestTotal !== null && $total < $highestTotal) {
                return null;
            }
            $highestTotal = $total;
            // A wrong, large `last_page` would otherwise be walked to its end through empty pages.
            if ($pageItems === [] && $page < $lastPage) {
                throw new LakeviewException("Page {$page} of {$lastPage} came back with no items, so the rest of the list cannot be read.", 'list_paging');
            }
            foreach ($pageItems as $item) {
                unset($items[$item->id]);
                $items[$item->id] = $item;
            }
            if ($page < $lastPage && $page >= 2 * $firstLastPage) {
                throw new LakeviewException('The list kept growing while its pages were read, so it cannot be read whole. Ask for it again later.', 'list_paging', retryable: true);
            }
        } while ($page < $lastPage);

        return array_values($items);
    }

    /**
     * The successful answer to a request, after its retries.
     *
     * @param  ApiRequest<mixed>  $request
     */
    private function answerTo(ApiRequest $request): Response
    {
        try {
            $response = $this->send($request);
        } catch (FatalRequestException $exception) {
            throw new LakeviewException('No answer arrived from Lakeview on any try.'.$request->adviceAfterFailure(), 'transport', retryable: true, previous: $exception);
        }
        // Not failed(): a redirect that is not followed has no answer in it either.
        if (! $response->successful()) {
            throw LakeviewException::fromResponse($response, $request->adviceAfterFailure());
        }

        return $response;
    }

    /**
     * Keeps the HTTP status when the SDK cannot read a successful answer.
     *
     * @template T
     *
     * @param  ApiRequest<T>  $request
     * @param  ?Closure(Response): mixed  $reader
     * @return ($reader is null ? T : mixed)
     */
    private function read(ApiRequest $request, Response $response, ?Closure $reader = null): mixed
    {
        try {
            return $reader instanceof Closure ? $reader($response) : $request->read($response);
        } catch (LakeviewException $exception) {
            throw $exception->kind === 'missing_field' ? $exception->withStatus($response->status()) : $exception;
        } catch (JsonException|TypeError $exception) {
            throw new LakeviewException("Lakeview answered {$response->status()} with a body that is not a JSON:API document.", 'transport', status: $response->status(), previous: $exception);
        }
    }
}
