# Lakeview PHP SDK

The Laravel client for the [Lakeview](https://withlakeview.com) video API. Upload videos, manage your library, run live streams, download exports and receive webhooks, with every call and answer typed.

## Install

```sh
composer require lakeview/laravel-sdk
```

It needs PHP 8.5 or newer and Laravel 13. Laravel finds the service provider and the `Lakeview` facade by itself.

## Quick start

Put an API token from the Lakeview dashboard in `.env`, and a video at `storage/app/intro.mp4`:

```env
LAKEVIEW_SDK_TOKEN=<your token>
```

Add this to `routes/console.php`:

```php
use Illuminate\Support\Facades\Artisan;
use Lakeview\Sdk\Facades\Lakeview;

Artisan::command('lakeview:quick-start', function (): void {
    // Upload the file. The SDK splits it into parts and finishes the upload.
    $upload = Lakeview::uploads()->start(storage_path('app/intro.mp4'));

    // Lakeview now processes the video. Ask every two seconds until it is done.
    $video = Lakeview::videos()->get($upload->video->id);
    while (in_array($video->status, ['pending', 'processing'], true)) {
        sleep(2);
        $video = Lakeview::videos()->get($video->id);
    }

    $this->info("{$video->id} {$video->title} {$video->status}");
});
```

Run it. It prints the video's id, its title and `ready`.

```sh
php artisan lakeview:quick-start
```

## No account yet?

Ask for a test account. This writes its token to `.env` as `LAKEVIEW_SDK_TOKEN` and prints a claim link:

```sh
php artisan lakeview:test-account
```

A test account lasts 12 hours. Its videos carry a TEST mark and play only in embeds on localhost. Open the claim link to keep the account as a free team; otherwise it is deleted with its videos.

## Common tasks

Each snippet uses the `Lakeview` facade. Injecting `Lakeview\Sdk\Lakeview` gives you the same object.

### List videos

`list()` reads every page and returns them as one array.

```php
foreach (Lakeview::videos()->list() as $video) {
    echo $video->id.' '.$video->title.PHP_EOL;
}
```

### Show upload progress

The closure is called after each part. Return `false` from it to pause, and continue later with `uploads()->resume()`.

```php
use Lakeview\Sdk\Data\UploadProgress;

$upload = Lakeview::uploads()->start(storage_path('app/intro.mp4'), function (UploadProgress $progress): bool {
    echo $progress->bytesUploaded.' of '.$progress->totalBytes.PHP_EOL;

    return true;
});
```

### Handle an error

Each API error code has its own exception class, and all of them extend `LakeviewRequestException`. Catch the one you can act on, then the rest.

```php
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\ResourceNotFoundException;

try {
    $video = Lakeview::videos()->get($videoId);
} catch (ResourceNotFoundException) {
    abort(404);
} catch (LakeviewRequestException $exception) {
    report($exception); // errorCode, detail, remediation, retryable, traceId
}
```

### Go live

Only the answer to `reserve()` carries the address and key for your encoder, so store them.

```php
$stream = Lakeview::liveStreams()->reserve(['title' => 'Town hall']);
echo $stream->ingest?->serverUrl.' '.$stream->ingest?->streamKey.PHP_EOL;

// Once the encoder is sending:
Lakeview::liveStreams()->goLive($stream->id);
echo Lakeview::liveStreams()->playback($stream->id)->masterUrl.PHP_EOL;

Lakeview::liveStreams()->end($stream->id);
```

### Run a webinar

A Live Event is a webinar with its own page, where people sign up with a form. Create it, add people yourself if they signed up elsewhere, and see afterwards who watched.

```php
$event = Lakeview::liveEvents()->create([
    'source' => 'encoder',
    'title' => 'Product launch',
    'scheduled_start_at' => '2027-01-20T15:00:00Z',
]);
echo $event->pageUrl.PHP_EOL;
// An encoder event comes with its server address and stream key, in this answer only.
echo $event->meta['ingest']['server_url'].' '.$event->meta['ingest']['stream_key'].PHP_EOL;

// Each person gets their own join link, shown only in the answer that adds them.
// Lakeview emails it to them unless you pass notify: false.
$registration = Lakeview::liveEvents()->createRegistration($event->id, 'Ada', 'Lovelace', 'ada@example.com');
echo $registration->joinUrl.PHP_EOL;

// After the event, each registration says who attended and for how long.
foreach (Lakeview::liveEvents()->registrations($event->id) as $person) {
    echo $person->email.' '.($person->attended ? 'yes' : 'no').' '.$person->minutesWatched.PHP_EOL;
}
```

`update()`, `reschedule()` and `cancel()` change a scheduled event. A `studio` event takes guest speakers backstage through `createGuestLink()`, and `revokeGuestLink()` turns the link off. The `WebhookEvent::LIVE_EVENT_*` and `WebhookEvent::REGISTRATION_CREATED` webhooks tell you when an event is scheduled, starts, ends, is cancelled or has its replay ready, and when someone signs up.

### Download an export

`library()` asks for an export of the whole library, waits for it and downloads every file into the folder. `video()` does the same for one video.

```php
$outcome = Lakeview::exports()->video($videoId, storage_path('app/lakeview-export'), tiers: ['renditions']);
echo count($outcome->downloadedKeys).' files'.PHP_EOL;
```

### Receive a webhook

Set `LAKEVIEW_SDK_WEBHOOK_SECRET` to the endpoint's signing secret and put the `lakeview.webhook` middleware on the route. It answers 403 unless the `Signature` header matches the raw body.

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Lakeview\Sdk\WebhookEvent;

Route::post('/webhooks/lakeview', function (Request $request) {
    if ($request->json('event') === WebhookEvent::PROCESSING_COMPLETED) {
        // The video is ready.
    }

    return response()->noContent();
})->middleware('lakeview.webhook');
```

Lakeview posts without a CSRF token, so leave the path out of CSRF checks in `bootstrap/app.php`, or Laravel answers 419. A delivery can arrive twice: ignore an event you have already handled.

### Everything else

Every part of the API has an entry point on the facade, such as `folders()`, `screenings()`, `stats()` and `team()`. The [PHP SDK guide](https://withlakeview.com/docs/guides/php-sdk) lists them all.

## Good to know

### Retries

A request is tried up to 3 times when the API says the error can be retried, or when no answer arrives. Every write carries one idempotency key across its tries, so a retry never applies a change twice. Only the last failure is thrown; with no answer at all, that is Saloon's `FatalRequestException`.

When a retry can come from a new call, such as a queued job that runs twice, give `liveStreams()->reserve()` or `screenings()->create()` your own key in `idempotencyKey`.

### Trace ids

Every API request carries an `X-Trace-Id` header. A failed call has the id in `$exception->traceId` and at the end of its message: quote it when you write to support. To follow a call through your own logs, put your own id in Laravel's Context as `trace_id`. It must be a ULID: Lakeview would replace anything else with an id of its own, so for such a value the SDK sends a fresh ULID and leaves your Context alone.

```php
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

Context::add('trace_id', (string) Str::ulid());
```

### Optional and null fields

An answer is a read-only object with camelCase properties, such as `$video->createdAt`. A property is `null` only where the API can send no value. In a request, a key you leave out stays as it is, and `null` clears a field that can be cleared.

```php
Lakeview::screenings()->update($screeningId, ['title' => 'Launch day', 'label' => null]);
```

### Client options

| Config key | Env var | Purpose |
|---|---|---|
| `base_url` | `LAKEVIEW_SDK_BASE_URL` | The API address, version included. Defaults to `https://withlakeview.com/api/v1`. |
| `token` | `LAKEVIEW_SDK_TOKEN` | Your API token. Without it the API answers 401. |
| `webhook.secret` | `LAKEVIEW_SDK_WEBHOOK_SECRET` | The signing secret the `lakeview.webhook` middleware checks. A list `['new', 'old']` accepts both while you rotate. |

`php artisan vendor:publish --tag=lakeview-sdk-config` copies the file to `config/lakeview-sdk.php`. An API call allows 8 seconds for an answer.

### Testing your app

Fake Lakeview's answers with `Saloon::fake()` from `saloonphp/laravel-plugin`, which your app requires as a dev dependency. `Lakeview` and the resource classes are not `final`, so a test can also mock them.

## Documentation

- PHP SDK guide: [withlakeview.com/docs/guides/php-sdk](https://withlakeview.com/docs/guides/php-sdk)
- API reference: [withlakeview.com/docs/api](https://withlakeview.com/docs/api)
- A [Laravel Boost](https://laravel.com/docs/boost) skill that describes the whole SDK ships in `resources/boost/skills/lakeview-sdk/SKILL.md`.

## Versioning and support

Releases follow [Semantic Versioning](https://semver.org) and are listed in [CHANGELOG.md](CHANGELOG.md). While the version is 0.x, a breaking change raises the minor version, so `^0.15` takes fixes and features without breaking changes. Report a bug in [GitHub issues](https://github.com/withlakeview/lakeview-php-sdk/issues); for your account, write to support@withlakeview.com.

## Development

```sh
composer install
composer q         # lint, static analysis and tests; needs ripgrep
```

`composer q` is everything a change has to pass, and it needs nothing but this repository.

## Licence

MIT. See [LICENSE](LICENSE).
