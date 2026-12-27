# Lakeview PHP SDK

The Laravel client for the [Lakeview](https://withlakeview.com) video API. Upload videos, manage your library, run live streams and receive webhooks, with every call and answer typed.

## Install

```sh
composer require lakeview/laravel-sdk
```

It needs PHP 8.3 or newer and Laravel 12 or 13. Laravel finds the service provider by itself.

## Quick start

Put an API token from the Lakeview dashboard in `.env`, and a video at `storage/app/intro.mp4`:

```env
LAKEVIEW_SDK_TOKEN=<your token>
```

Add this to `routes/console.php`. Laravel hands the command the client, a `Lakeview\Sdk\Lakeview`:

```php
use Illuminate\Support\Facades\Artisan;
use Lakeview\Sdk\Lakeview;

Artisan::command('lakeview:quick-start', function (Lakeview $lakeview): void {
    // Upload the file. The SDK splits it into parts and finishes the upload.
    $upload = $lakeview->multipartUpload()->start(storage_path('app/intro.mp4'));

    // Lakeview now processes the video. Ask every two seconds until it is done.
    $video = $lakeview->videos()->get($upload->video->id);
    while (in_array($video->status, ['pending', 'processing'], true)) {
        sleep(2);
        $video = $lakeview->videos()->get($video->id);
    }

    $this->info("{$video->id} {$video->title} {$video->status}");
});
```

Run it. It prints the video's id, its title and `ready`.

```sh
php artisan lakeview:quick-start
```

Outside Laravel's container, build the client yourself: `new Lakeview('https://withlakeview.com/api/v1', $token)`.

## Common tasks

Each snippet uses `$lakeview`, the injected `Lakeview\Sdk\Lakeview`.

### List videos

`list()` reads every page and returns them as one array.

```php
foreach ($lakeview->videos()->list() as $video) {
    echo $video->id.' '.$video->title.PHP_EOL;
}
```

A filter that takes several words is a list, and so is `include`, which asks for related resources in the same answer:

```php
$videos = $lakeview->videos()->list(tags: ['onboarding', 'product-demo'], include: ['folder']);
```

### Show upload progress

The closure is called after each part. Return `false` from it to pause: `$upload->video` is then null, and `resume()` continues later.

```php
use Lakeview\Sdk\Upload\UploadProgress;

$upload = $lakeview->multipartUpload()->start(storage_path('app/intro.mp4'), function (UploadProgress $progress): bool {
    echo $progress->bytesUploaded.' of '.$progress->totalBytes.PHP_EOL;

    return true;
});

// After a pause:
$upload = $lakeview->multipartUpload()->resume($upload->session->id, storage_path('app/intro.mp4'));
```

### Handle an error

The SDK throws one error, `LakeviewException`. Its `kind` says what went wrong: the API's error code, or `transport`, `missing_field`, `list_paging`, `storage` or `invalid_argument` for the SDK's own.

```php
use Lakeview\Sdk\LakeviewException;

try {
    $video = $lakeview->videos()->get($videoId);
} catch (LakeviewException $exception) {
    if ($exception->kind === 'resource_not_found') {
        abort(404);
    }

    report($exception); // kind, status, detail, remediation, retryable, retryAfterSeconds
}
```

When finalizing an upload or replacing a Video's Source ends with a retryable error, Lakeview may still do it. Read the Upload Session before you upload the file again. The error's message says what each status means, and names the Upload Session after a finalize.

### Ask what a call would cost

A call that can cost something has a dry run beside it. It starts nothing and returns the cost estimate.

```php
$cost = $lakeview->videos()->reprocessDryRun($videoId);
```

### Go live

Only the answer to `reserve()` carries the address and key for your encoder, so store them.

```php
$stream = $lakeview->liveStreams()->reserve(['title' => 'Town hall']);
echo $stream->ingest->serverUrl.' '.$stream->ingest->streamKey.PHP_EOL;

// A scheduled stream is prepared for its encoder 30 minutes before its start.
// To connect earlier, prepare it now and wait for 'ready':
$lakeview->liveStreams()->prepare($stream->id);
echo $lakeview->liveStreams()->get($stream->id)->preparation['state'] ?? 'needs no preparing';

// Once the encoder is sending:
$lakeview->liveStreams()->goLive($stream->id);
echo $lakeview->liveStreams()->playback($stream->id)->masterUrl.PHP_EOL;

$lakeview->liveStreams()->end($stream->id);
```

### Run a webinar

A Live Event is a webinar with its own page, where people sign up with a form. Create it, add people yourself if they signed up elsewhere, and see afterwards who watched.

```php
$event = $lakeview->liveEvents()->create([
    'source' => 'encoder',
    'title' => 'Product launch',
    'scheduled_start_at' => '2027-01-20T15:00:00Z',
]);
echo $event->pageUrl.PHP_EOL;
// An encoder event comes with its server address and stream key, in this answer only.
echo $event->ingest?->serverUrl.' '.$event->ingest?->streamKey.PHP_EOL;

// Each person gets their own join link, shown only in the answer that adds them.
$registration = $lakeview->liveEvents()->createRegistration($event->id, [
    'first_name' => 'Ada',
    'last_name' => 'Lovelace',
    'email' => 'ada@example.com',
]);
echo $registration->joinUrl.PHP_EOL;

// After the event, each registration says who attended and for how long.
foreach ($lakeview->liveEvents()->registrations($event->id) as $person) {
    echo $person->email.' '.($person->attended ? 'yes' : 'no').' '.$person->minutesWatched.PHP_EOL;
}
```

Share PDFs with the viewers of an event. A file added before the event is seen by your Team only, until you share it once the event is live. A file added while the event is live, or after it, is shared straight away.

```php
$slides = $lakeview->liveEvents()->addFile($event->id, ['file' => storage_path('app/slides.pdf')]);

// Once the event is live:
$lakeview->liveEvents()->shareFile($event->id, $slides->id);

foreach ($lakeview->liveEvents()->files($event->id) as $file) {
    echo $file->name.' '.($file->isShared ? 'shared' : 'prepared').' '.$file->opensCount.PHP_EOL;
}
```

`replaceFile()` puts a new version in the place of a file, and `deleteFile()` removes it. Lakeview checks each file for viruses before it saves it.

### Receive a webhook

Set `LAKEVIEW_SDK_WEBHOOK_SECRET` to the endpoint's signing secret and put the `lakeview.webhook` middleware on the route. It answers 403 unless the delivery is signed with that secret.

```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/lakeview', function (Request $request) {
    if ($request->json('event') === 'video.updated' && $request->json('data.attributes.status') === 'ready') {
        $videoId = $request->json('data.id');
        // The video is ready. Later changes to it arrive here too, so handle repeats.
    }

    return response()->noContent();
})->middleware('lakeview.webhook');
```

Lakeview posts without a CSRF token, so leave the path out of CSRF checks in `bootstrap/app.php`, or Laravel answers 419.

Lakeview signs each delivery twice, with the same secret:

- `Lakeview-Signature` carries the time of sending and a signature over that time and the body. The middleware refuses it when the time is more than 5 minutes from your server's clock, earlier or later. So a delivery that someone captured stops passing 5 minutes after Lakeview sent it. Keep your server's clock right.
- `Signature` is a signature over the body alone. It carries no time, so it passes for ever.

A delivery that has `Lakeview-Signature` is judged by it alone. A delivery without it still passes on `Signature`, and that gives no protection against a replay: someone who captured a delivery can send it again with the new header left out. Set `LAKEVIEW_SDK_WEBHOOK_REQUIRE_TIMESTAMP=true` to refuse such a delivery. Lakeview plans to stop sending the body-only `Signature` header. It will give notice first; no date is set.

Inside the 5 minutes a captured delivery still passes, and Lakeview itself can deliver an event twice. So keep the `meta.event_id` of each event you handle, and ignore one you have seen.

### Everything else

Every operation of the API is one method, under the resource and name the API reference gives it: `$lakeview->folders()`, `screenings()`, `stats()`, `team()` and so on. A method takes the ids of its path, then the request body as an array with the API's own keys, then its filters. The [PHP SDK guide](https://withlakeview.com/docs/guides/php-sdk) lists them all.

## Good to know

### Retries

A request is tried up to 3 times when the API says the error can be retried, or when no answer arrives. Every write carries one idempotency key across its tries, so a retry never applies a change twice. Only the last failure is thrown; with no answer at all, that is a `LakeviewException` of kind `transport`.

When a retry can come from a new call, such as a queued job that runs twice, give the write your own key in `idempotencyKey`, its last argument. A write the API does not read the key on, such as making a test account, has no such argument.

### Credentials in dumps and stack traces

Some fields hold a credential: a stream key, a webhook signing secret, a join link, a signed address such as a playback or thumbnail URL. `var_dump()` and `print_r()` print `[secret]` in their place, and they are left out of the arguments an error reporter reads from a stack trace. That is all the SDK hides: `dd()`, `dump()`, `json_encode()` and a log context read the property itself, so keep such an object out of them.

### Optional and null fields

An answer is a read-only object with camelCase properties, such as `$video->createdAt`. A property is `null` only where the API can send no value. In a request, a key you leave out stays as it is, and `null` clears a field that can be cleared.

```php
$lakeview->screenings()->update($screeningId, ['title' => 'Launch day', 'label' => null]);
```

### Client options

| Config key | Env var | Purpose |
|---|---|---|
| `base_url` | `LAKEVIEW_SDK_BASE_URL` | The API address, version included. Defaults to `https://withlakeview.com/api/v1`. |
| `token` | `LAKEVIEW_SDK_TOKEN` | Your API token. Without it the API answers 401. |
| `webhook.secret` | `LAKEVIEW_SDK_WEBHOOK_SECRET` | The signing secret the `lakeview.webhook` middleware checks. A list `['new', 'old']` accepts both while you rotate. |
| `webhook.tolerance` | `LAKEVIEW_SDK_WEBHOOK_TOLERANCE` | How many seconds the time in `Lakeview-Signature` may differ from your server's clock. Defaults to 300. |
| `webhook.require_timestamp` | `LAKEVIEW_SDK_WEBHOOK_REQUIRE_TIMESTAMP` | `true` refuses a delivery without `Lakeview-Signature`. Defaults to `false`. |

`php artisan vendor:publish --tag=lakeview-sdk-config` copies the file to `config/lakeview-sdk.php`. An API call allows 8 seconds for an answer, and 300 seconds when it carries a file. A call that finalizes an upload or replaces a Video's Source has 29 seconds in all, tries included.

### Testing your app

Fake Lakeview's answers with `Saloon::fake()` from `saloonphp/laravel-plugin`, which your app requires as a dev dependency.

## Documentation

- PHP SDK guide: [withlakeview.com/docs/guides/php-sdk](https://withlakeview.com/docs/guides/php-sdk)
- API reference: [withlakeview.com/docs/api](https://withlakeview.com/docs/api)
- A [Laravel Boost](https://laravel.com/docs/boost) skill that lists every method ships in `resources/boost/skills/lakeview-sdk/SKILL.md`.

## Versioning and support

Releases follow [Semantic Versioning](https://semver.org) and are listed in [CHANGELOG.md](CHANGELOG.md). While the version is 0.x, a breaking change raises the minor version, so a `^` constraint takes fixes and features without breaking changes. Report a bug in [GitHub issues](https://github.com/withlakeview/lakeview-php-sdk/issues); for your account, write to support@withlakeview.com.

## Development

```sh
composer install
composer q         # lint, static analysis and tests; needs ripgrep
```

`composer q` is everything a change has to pass, and it needs nothing but this repository.

## Licence

MIT. See [LICENSE](LICENSE).
