# Lakeview PHP SDK

The PHP client for the [Lakeview](https://withlakeview.com) video API. Upload videos, manage your library, run live streams and receive webhooks, with every call and answer typed.

## Install

```sh
composer require lakeview/php-sdk
```

It needs PHP 8.3 or newer, and no framework. For a Laravel app, install [`lakeview/laravel-sdk`](https://packagist.org/packages/lakeview/laravel-sdk) instead: it brings this package, and adds a config file, the client from the container and a webhook middleware.

## Quick start

Get an API token from the Lakeview dashboard, and put a video named `intro.mp4` beside this script, `quick-start.php`:

```php
<?php

use Lakeview\Sdk\Lakeview;

require __DIR__.'/vendor/autoload.php';

$lakeview = new Lakeview('https://withlakeview.com/api/v1', getenv('LAKEVIEW_TOKEN'));

// Upload the file. The SDK splits it into parts and finishes the upload.
$upload = $lakeview->multipartUpload()->start(__DIR__.'/intro.mp4', 'video/mp4');

// Lakeview now processes the video. Ask every two seconds until it is done.
$video = $lakeview->videos()->get($upload->video->id);
while (in_array($video->status, ['pending', 'processing'], true)) {
    sleep(2);
    $video = $lakeview->videos()->get($video->id);
}

echo "{$video->id} {$video->title} {$video->status}".PHP_EOL;
```

Run it. It prints the video's id, its title and `ready`.

```sh
LAKEVIEW_TOKEN=<your token> php quick-start.php
```

## Common tasks

Each snippet uses `$lakeview`, the client from the quick start.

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

The closure is called after each part.

```php
use Lakeview\Sdk\Upload\UploadProgress;

$upload = $lakeview->multipartUpload()->start('/path/to/intro.mp4', 'video/mp4', function (UploadProgress $progress): void {
    echo $progress->bytesUploaded.' of '.$progress->totalBytes.PHP_EOL;
});
```

### Continue an upload that failed

If `multipartUpload()->start()` or `multipartUpload()->audioTrack()` fails while sending a part or finalizing the upload, `$exception->uploadSessionId` gives you the Upload Session id. Otherwise it is `null`. Check the session with `uploads()->get($id)` before retrying.

For a Video upload, pass the id and the same file to `multipartUpload()->resume()` only if the status is `uploading`. It sends only the missing parts. If the finalize answer was lost, the Video may already exist. For a `completed` session, `resume()` throws `LakeviewException` with HTTP status 409. It does not return the Video.

You can also create the Upload Session yourself and keep its id. To replace a Video's Source, add `'replace_video_id' => $videoId` to the array below. The session's `purpose` will be `replace_source`. Only the change in file size counts against your storage Quota.

```php
$session = $lakeview->uploads()->createSession([
    'file_name' => 'intro.mp4',
    'file_size' => filesize('/path/to/intro.mp4'),
    'content_type' => 'video/mp4',
]);

$upload = $lakeview->multipartUpload()->resume($session->id, '/path/to/intro.mp4');
```

### Handle an error

The SDK throws one error, `LakeviewException`. Its `kind` says what went wrong: the API's error code, or `transport`, `missing_field`, `list_paging`, `storage` or `invalid_argument` for the SDK's own.

If an older Lakeview leaves out a field the API always sends or sends it as `null`, the call succeeds. The field reads as `false`, `0`, `''` or `[]`, according to its type. The same rule applies inside a nested object and to a resource's own `meta`.

Only a 2xx answer without required `data`, a resource without `id` or a list page without its paging fields gives `missing_field`. The SDK does not retry it. Check the resource before repeating a write, as the server may have done the work.

```php
use Lakeview\Sdk\LakeviewException;

try {
    $video = $lakeview->videos()->get($videoId);
} catch (LakeviewException $exception) {
    if ($exception->kind === 'resource_not_found') {
        exit('There is no such video.');
    }

    error_log($exception->getMessage()); // also: status, detail, remediation, retryable, retryAfterSeconds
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
$slides = $lakeview->liveEvents()->addFile($event->id, ['file' => '/path/to/slides.pdf']);

// Once the event is live:
$lakeview->liveEvents()->shareFile($event->id, $slides->id);

foreach ($lakeview->liveEvents()->files($event->id) as $file) {
    echo $file->name.' '.($file->isShared ? 'shared' : 'prepared').' '.$file->opensCount.PHP_EOL;
}
```

`replaceFile()` puts a new version in the place of a file, and `deleteFile()` removes it. Lakeview checks each file for viruses before it saves it.

### Receive a webhook

`Webhook::verify()` takes the endpoint's signing secret, the body exactly as it arrived and the request headers. It returns false unless the delivery is signed with that secret.

```php
use Lakeview\Sdk\Webhook;

$body = file_get_contents('php://input');

if (! Webhook::verify(getenv('LAKEVIEW_WEBHOOK_SECRET'), $body, getallheaders())) {
    http_response_code(403);
    exit;
}

$delivery = json_decode($body, true);
if ($delivery['event'] === 'video.updated' && $delivery['data']['attributes']['status'] === 'ready') {
    $videoId = $delivery['data']['id'];
    // The video is ready. Later changes to it arrive here too, so handle repeats.
}

http_response_code(204);
```

A header value can be a string or a list of strings, so the headers of a PSR-7 or a Symfony request work too. While you rotate a secret, give the list `['new', 'old']`.

Lakeview signs each delivery twice, with the same secret:

- `Lakeview-Signature` carries the time of sending and a signature over that time and the body. `verify()` refuses it when the time is more than 5 minutes (`tolerance: 300`) from your server's clock, earlier or later. So a delivery that someone captured stops passing 5 minutes after Lakeview sent it. Keep your server's clock right.
- `Signature` is a signature over the body alone. It carries no time.

When `Lakeview-Signature` is present, only that header decides whether the delivery passes. By default, a delivery without it is refused.

For this release, pass `requireTimestamp: false` to accept a delivery on `Signature` alone. Anyone who captures the delivery can then send it again at any time. A later breaking release will remove the argument.

Lakeview plans to stop sending the body-only `Signature` header. It will give notice first. No date is set.

Inside the 5 minutes a captured delivery still passes, and Lakeview itself can deliver an event twice. So keep the `meta.event_id` of each event you handle, and ignore one you have seen.

### Everything else

Every operation of the API is one method, under the resource and name the API reference gives it: `$lakeview->folders()`, `screenings()`, `stats()`, `team()` and so on. A method takes the ids of its path, then the request body as an array with the API's own keys, then its filters. [docs/methods.md](docs/methods.md) lists them all.

## Good to know

### Retries

A request is tried up to 3 times when the API says the error can be retried, or when no answer arrives. Every write carries one idempotency key across its tries, so a retry never applies a change twice. Only the last failure is thrown; with no answer at all, that is a `LakeviewException` of kind `transport`.

The SDK adds server waits of up to 5 seconds to its usual delays of 250 and 500 milliseconds. For a longer wait it throws `LakeviewException` immediately, and a queued job should wait `$exception->retryAfterSeconds` seconds before trying again.

When a retry can come from a new call, such as a queued job that runs twice, give the write your own key in `idempotencyKey`, its last argument: 1 to 255 printable ASCII characters. Lakeview reads no key on `testAccounts()->create()`, `liveStreams()->hostPreviewGrant()` and `uploads()->resumeSession()`: the key is sent, and a repeat of one of these is done again. `multipartUpload()` is several writes, so it takes no key.

### Credentials in dumps and stack traces

Some fields hold a credential: a stream key, a webhook signing secret, a join link, a signed address such as a playback or thumbnail URL. `var_dump()` and `print_r()` print `[secret]` in their place, and they are left out of the arguments an error reporter reads from a stack trace. That is all the SDK hides: `dump()`, `json_encode()` and a log context read the property itself, so keep such an object out of them.

### Optional and null fields

An answer is a read-only object with camelCase properties, such as `$video->createdAt`. A property is `null` only where the API can send no value. In a request, a key you leave out stays as it is, and `null` clears a field that can be cleared.

```php
$lakeview->screenings()->update($screeningId, ['title' => 'Launch day', 'label' => null]);
```

### Timeouts

A GET has up to three tries of 8 seconds each. Writes and the two export calls (`exports()->manifestForVideo()` and `exports()->get()`) have 26 seconds per try and 29 seconds in all, including waits. If an export gets no answer, the SDK retries only if at least 8 seconds remain. A request carrying a file or an upload part has 300 seconds per try.

### Testing your code

[Saloon](https://docs.saloon.dev) sends the API calls, so its `MockClient` answers them in a test. The parts of a file go straight to storage, not through Saloon: give the client a Guzzle handler for them.

```php
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\Requests\Videos\DeleteRequest;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

$mock = MockClient::global([DeleteRequest::class => MockResponse::make('', 204)]);
$storage = new MockHandler([new Response(200, ['ETag' => '"part-1"'])]);
$lakeview = new Lakeview('https://withlakeview.com/api/v1', 'test-token', storageHandler: $storage);

$lakeview->videos()->delete('video-1');
$mock->assertSent(DeleteRequest::class);

MockClient::destroyGlobal(); // after each test
```

## Documentation

- PHP SDK guide: [withlakeview.com/docs/guides/php-sdk](https://withlakeview.com/docs/guides/php-sdk)
- API reference: [withlakeview.com/docs/api](https://withlakeview.com/docs/api)
- Every method, with the rules they share: [docs/methods.md](docs/methods.md)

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
