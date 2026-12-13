<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Tests\Support\Conformance;

use Closure;
use FilesystemIterator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Lakeview\Sdk\Data\LiveEventRegistrationData;
use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Data\UploadProgress;
use Lakeview\Sdk\Data\UploadResult;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Exceptions\OperationFailedException;
use Lakeview\Sdk\Exceptions\OperationTimedOutException;
use Lakeview\Sdk\Exceptions\UnexpectedOperationStatusException;
use Lakeview\Sdk\Export\ExportDownloadOutcome;
use Lakeview\Sdk\Export\ExportDownloadProgress;
use Lakeview\Sdk\Http\StorageGetException;
use Lakeview\Sdk\Http\StoragePutException;
use Lakeview\Sdk\Lakeview;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Saloon\Exceptions\Request\FatalRequestException;
use SplFileInfo;
use Throwable;

/**
 * Runs the `call` of one case against this SDK, and puts what came of it in the
 * language-neutral shape the case's `expect` is written in.
 */
final class ConformanceCall
{
    /** Error kinds whose name is not the snake_case of the exception class. */
    private const array KINDS = [
        'unknown_api' => 'unknown',
        'storage_put' => 'storage',
        'storage_get' => 'storage',
        'fatal_request' => 'transport',
    ];

    /** @var list<array<string, int>> */
    private array $progress = [];

    private readonly string $sandbox;

    /** @param  array<string, mixed>  $case */
    public function __construct(private readonly array $case)
    {
        $this->sandbox = sys_get_temp_dir().'/lkv-conformance-'.bin2hex(random_bytes(6));

        mkdir($this->sandbox.'/in', recursive: true);
        mkdir($this->sandbox.'/out');

        foreach ($case['files'] ?? [] as $name => $content) {
            file_put_contents($this->sandbox.'/in/'.$name, $content);
        }
    }

    /**
     * @return array{result?: mixed, error?: array<string, mixed>, progress: list<array<string, int>>, files: array<string, string>, strays: list<string>}
     */
    public function run(): array
    {
        try {
            $outcome = ['result' => $this->send(new Lakeview('https://api.example.test/api/v1', 'test-token'))];
        } catch (Throwable $thrown) {
            $outcome = ['error' => $this->errorFrom($thrown)];
        }

        return [
            ...$outcome,
            'progress' => $this->progress,
            'files' => $this->filesUnder($this->sandbox.'/out'),
            'strays' => array_values(array_diff(scandir($this->sandbox) ?: [], ['.', '..', 'in', 'out'])),
        ];
    }

    public function cleanUp(): void
    {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->sandbox, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        /** @var SplFileInfo $entry */
        foreach ($entries as $entry) {
            $entry->isDir() && ! $entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->sandbox);
    }

    /**
     * @param  list<object{id: string}>  $items
     * @return array{ids: list<string>}
     */
    private function ids(array $items): array
    {
        return ['ids' => array_map(static fn (object $item): string => $item->id, $items)];
    }

    /** @return array{id: string, status: string} */
    private function operation(OperationData $operation): array
    {
        return ['id' => $operation->id, 'status' => $operation->status->value];
    }

    /** @return array{id: string, join_url: ?string} */
    private function registration(LiveEventRegistrationData $registration): array
    {
        return ['id' => $registration->id, 'join_url' => $registration->joinUrl];
    }

    /** @return array{complete: bool, session_id: string, video_id: ?string} */
    private function upload(UploadResult $result): array
    {
        return ['complete' => $result->isComplete(), 'session_id' => $result->session->id, 'video_id' => $result->video?->id];
    }

    /** @return array{downloaded_keys: list<string>, paused: bool} */
    private function export(ExportDownloadOutcome $outcome): array
    {
        return ['downloaded_keys' => $outcome->downloadedKeys, 'paused' => $outcome->paused];
    }

    /**
     * Drops the arguments a case leaves out, so the SDK's own default applies.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function given(array $arguments): array
    {
        return array_filter($arguments, static fn (mixed $value): bool => $value !== null);
    }

    /** @return array<string, mixed> */
    private function errorFrom(Throwable $thrown): array
    {
        // The runner's own "no such call" must fail the test, not pass as the error a case expects.
        if ($thrown instanceof LogicException && ! $thrown instanceof InvalidArgumentException) {
            throw $thrown;
        }

        // A library's exception with the same short name as one of the SDK's must not pass as the SDK's refusal.
        $fromSdk = str_starts_with($thrown::class, 'Lakeview\\Sdk\\');
        if (! $fromSdk && ! in_array($thrown::class, [InvalidArgumentException::class, FatalRequestException::class], true)) {
            throw $thrown;
        }

        $name = Str::snake(Str::beforeLast(class_basename($thrown), 'Exception'));
        $error = ['kind' => self::KINDS[$name] ?? $name];

        if ($thrown instanceof LakeviewRequestException) {
            return $error + [
                'code' => $thrown->errorCode,
                'status' => $thrown->getResponse()->status(),
                'category' => $thrown->category,
                'title' => $thrown->title,
                'detail' => $thrown->detail,
                'remediation' => $thrown->remediation,
                'retryable' => $thrown->retryable,
                'retry_after_seconds' => $thrown->retryAfterSeconds,
                'docs_url' => $thrown->docsUrl,
                'field' => $thrown instanceof MissingFieldException ? $thrown->field : null,
            ];
        }

        if ($thrown instanceof OperationFailedException) {
            return $error + [
                'operation_id' => $thrown->operationId,
                'operation_type' => $thrown->operationType,
                'status' => $thrown->status->value,
                'error_class' => $thrown->errorClass,
                'error_reason' => $thrown->errorReason,
            ];
        }

        if ($thrown instanceof OperationTimedOutException) {
            return $error + [
                'operation_id' => $thrown->operationId,
                'last_status' => $thrown->lastStatus->value,
                'max_polls' => $thrown->maxPolls,
            ];
        }

        if ($thrown instanceof UnexpectedOperationStatusException) {
            return $error + ['operation_id' => $thrown->operationId, 'status' => $thrown->status];
        }

        if ($thrown instanceof StoragePutException || $thrown instanceof StorageGetException) {
            return $error + ['status' => $thrown->status()];
        }

        return $error;
    }

    private function send(Lakeview $lakeview): mixed
    {
        $call = $this->case['call'];
        $args = $call['args'];
        $out = $this->sandbox.'/out';

        return match ($call['resource'].'.'.$call['method']) {
            'videos.get' => ['id' => $lakeview->videos()->get($args['video_id'])->id],
            'videos.delete' => $lakeview->videos()->delete($args['video_id']),
            'videos.renditions' => $this->ids($lakeview->videos()->renditions($args['video_id'])),
            'videos.list' => $this->ids($lakeview->videos()->list()),
            'stats.dailyRows' => $this->ids($lakeview->stats()->dailyRows()),
            'liveEvents.list' => $this->ids($lakeview->liveEvents()->list()),
            'liveEvents.createRegistration' => $this->registration($lakeview->liveEvents()->createRegistration(
                $args['live_event_id'],
                $args['first_name'],
                $args['last_name'],
                $args['email'],
                $args['notify'] ?? null,
            )),
            'operations.wait' => $this->operation($lakeview->operations()->track($args['operation_id'])->wait(...$this->given(['maxPolls' => $args['max_polls'] ?? null]))),
            // A missing file makes PHP warn before the SDK refuses it, and the suite fails on warnings.
            'uploads.start' => $this->upload(@$lakeview->uploads()->start(
                $this->sandbox.'/in/'.$args['file'],
                $this->onProgress($this->uploadProgress(...)),
                $args['source_metadata'] ?? [],
                $args['folder_id'] ?? null,
                $args['content_type'] ?? null,
            )),
            'uploads.resume' => $this->upload($lakeview->uploads()->resume(
                $args['upload_session_id'],
                $this->sandbox.'/in/'.$args['file'],
                $this->onProgress($this->uploadProgress(...)),
            )),
            'exports.video' => $this->export($lakeview->exports()->video(
                $args['video_id'],
                $out,
                $args['tiers'] ?? [],
                $this->onProgress($this->exportProgress(...)),
            )),
            'exports.library' => $this->export($lakeview->exports()->library(
                $out,
                $args['tiers'] ?? [],
                $this->onProgress($this->exportProgress(...)),
                ...$this->given(['maxPolls' => $args['max_polls'] ?? null]),
            )),
            default => throw new LogicException("The conformance runner has no call for {$call['resource']}.{$call['method']}."),
        };
    }

    /**
     * Records every progress event, and asks to pause at event number `pause_after`.
     *
     * @param  Closure(object): array<string, int>  $describe
     */
    private function onProgress(Closure $describe): Closure
    {
        $pauseAfter = $this->case['call']['args']['pause_after'] ?? null;

        return function (object $progress) use ($describe, $pauseAfter): bool {
            $this->progress[] = $describe($progress);

            return count($this->progress) !== $pauseAfter;
        };
    }

    /** @return array<string, int> */
    private function uploadProgress(UploadProgress $progress): array
    {
        return [
            'bytes_uploaded' => $progress->bytesUploaded,
            'total_bytes' => $progress->totalBytes,
            'parts_completed' => $progress->partsCompleted,
            'total_parts' => $progress->totalParts,
        ];
    }

    /** @return array<string, int> */
    private function exportProgress(ExportDownloadProgress $progress): array
    {
        return [
            'objects_completed' => $progress->objectsCompleted,
            'total_objects' => $progress->totalObjects,
            'bytes_downloaded' => $progress->bytesDownloaded,
        ];
    }

    /** @return array<string, string> Path under `$directory` => content. */
    private function filesUnder(string $directory): array
    {
        $files = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[substr($file->getPathname(), strlen($directory) + 1)] = (string) file_get_contents($file->getPathname());
        }

        ksort($files);

        return $files;
    }
}
