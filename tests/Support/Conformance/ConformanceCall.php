<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Tests\Support\Conformance;

use Closure;
use FilesystemIterator;
use Lakeview\Sdk\Data\AddedLiveEventRegistrationData;
use Lakeview\Sdk\Data\LiveStreamData;
use Lakeview\Sdk\Lakeview;
use Lakeview\Sdk\LakeviewException;
use Lakeview\Sdk\Upload\UploadProgress;
use Lakeview\Sdk\Upload\UploadResult;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Runs the `call` of one case against this SDK, and puts what came of it in the
 * language-neutral shape the case's `expect` is written in.
 */
final class ConformanceCall
{
    /** @var list<array<string, int>> */
    private array $progress = [];

    private readonly string $sandbox;

    /**
     * @param  array<string, mixed>  $case
     * @param  Closure  $storageHandler  Answers the file parts.
     */
    public function __construct(private readonly array $case, private readonly Closure $storageHandler)
    {
        $this->sandbox = sys_get_temp_dir().'/lkv-conformance-'.bin2hex(random_bytes(6));

        mkdir($this->sandbox.'/in', recursive: true);

        foreach ($case['files'] ?? [] as $name => $content) {
            file_put_contents($this->sandbox.'/in/'.$name, $content);
        }
    }

    /**
     * @return array{result?: mixed, error?: array<string, mixed>, progress: list<array<string, int>>}
     */
    public function run(): array
    {
        try {
            $outcome = ['result' => $this->send(new Lakeview('https://api.example.test/api/v1', 'test-token', $this->storageHandler))];
        } catch (LakeviewException $thrown) {
            $outcome = ['error' => $this->errorFrom($thrown)];
        }

        return [...$outcome, 'progress' => $this->progress];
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

    /** @return array{id: string, join_url: ?string} */
    private function idAndJoinUrl(AddedLiveEventRegistrationData $registration): array
    {
        return ['id' => $registration->id, 'join_url' => $registration->joinUrl];
    }

    /** @return array{id: string, preparation: ?array<string, mixed>} */
    private function idAndPreparation(LiveStreamData $stream): array
    {
        return ['id' => $stream->id, 'preparation' => $stream->preparation];
    }

    /** @return array{complete: bool, session_id: string, video_id: ?string} */
    private function upload(UploadResult $result): array
    {
        return ['complete' => $result->video instanceof \Lakeview\Sdk\Data\VideoData, 'session_id' => $result->session->id, 'video_id' => $result->video?->id];
    }

    /** @return array<string, mixed> */
    private function errorFrom(LakeviewException $thrown): array
    {
        return [
            'kind' => $thrown->kind,
            'code' => $thrown->errorCode,
            'status' => $thrown->status,
            'category' => $thrown->category,
            'title' => $thrown->title,
            'detail' => $thrown->detail,
            'remediation' => $thrown->remediation,
            'retryable' => $thrown->retryable,
            'retry_after_seconds' => $thrown->retryAfterSeconds,
            'docs_url' => $thrown->docsUrl,
            'field' => $thrown->field,
        ];
    }

    private function send(Lakeview $lakeview): mixed
    {
        $call = $this->case['call'];
        $args = $call['args'];

        return match ($call['resource'].'.'.$call['method']) {
            'videos.get' => ['id' => $lakeview->videos()->get($args['video_id'])->id],
            'videos.delete' => $lakeview->videos()->delete($args['video_id'], $args['idempotency_key'] ?? null),
            'videos.renditions' => $this->ids($lakeview->videos()->renditions($args['video_id'])),
            'videos.list' => $this->ids($lakeview->videos()->list(tags: $args['tags'] ?? [], include: $args['include'] ?? [])),
            'stats.dailyRows' => $this->ids($lakeview->stats()->dailyRows()),
            'audioTracks.upload' => ['id' => $lakeview->multipartUpload()->audioTrack($args['video_id'], $this->sandbox.'/in/'.$args['file'], $args['duration_seconds'])->id],
            'liveEvents.list' => $this->ids($lakeview->liveEvents()->list()),
            'liveEvents.createRegistration' => $this->idAndJoinUrl($lakeview->liveEvents()->createRegistration(
                $args['live_event_id'],
                array_diff_key($args, ['live_event_id' => true]),
            )),
            'liveStreams.prepare' => $this->idAndPreparation($lakeview->liveStreams()->prepare($args['live_stream_id'])),
            'uploads.start' => $this->upload($lakeview->multipartUpload()->start(
                $this->sandbox.'/in/'.$args['file'],
                $this->onProgress(),
                $args['source_metadata'] ?? [],
                $args['folder_id'] ?? null,
                $args['content_type'] ?? null,
            )),
            'uploads.resume' => $this->upload($lakeview->multipartUpload()->resume(
                $args['upload_session_id'],
                $this->sandbox.'/in/'.$args['file'],
                $this->onProgress(),
            )),
            default => throw new LogicException("The conformance runner has no call for {$call['resource']}.{$call['method']}."),
        };
    }

    /** Records every progress event, and asks to pause at event number `pause_after`. */
    private function onProgress(): Closure
    {
        $pauseAfter = $this->case['call']['args']['pause_after'] ?? null;

        return function (UploadProgress $progress) use ($pauseAfter): bool {
            $this->progress[] = [
                'bytes_uploaded' => $progress->bytesUploaded,
                'total_bytes' => $progress->totalBytes,
                'parts_completed' => $progress->partsCompleted,
                'total_parts' => $progress->totalParts,
            ];

            return count($this->progress) !== $pauseAfter;
        };
    }
}
