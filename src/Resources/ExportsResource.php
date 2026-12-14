<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Resources;

use Closure;
use InvalidArgumentException;
use Lakeview\Sdk\Concerns\PacesOperationPolls;
use Lakeview\Sdk\Concerns\SendsTypedRequests;
use Lakeview\Sdk\Data\ExportManifestData;
use Lakeview\Sdk\Data\OperationData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Exceptions\MissingWireFieldException;
use Lakeview\Sdk\Exceptions\OperationFailedException;
use Lakeview\Sdk\Exceptions\OperationTimedOutException;
use Lakeview\Sdk\Export\ExportDownloader;
use Lakeview\Sdk\Export\ExportDownloadOutcome;
use Lakeview\Sdk\Export\ExportDownloadProgress;
use Lakeview\Sdk\Export\ExportManifestMissingException;
use Lakeview\Sdk\Requests\Exports\CreateExportRequest;
use Lakeview\Sdk\Requests\Exports\ExportVideoRequest;
use Lakeview\Sdk\Requests\Exports\GetExportRequest;
use Saloon\Http\BaseResource;
use Saloon\Http\Connector;

/**
 * Presigned download URLs expire. When one expires mid-download (a 403), the
 * downloader calls `$refetch` for freshly signed URLs: `video()` fetches the
 * manifest again, and `library()` polls `/exports/{id}` again.
 *
 * `library()` polls `/exports/{id}`: an Export is not an Operation, and `/operations/{id}`
 * doesn't serve it. The Export's statuses have the same names as an Operation's, so both
 * use the same poll loop, in {@see PacesOperationPolls}.
 */
class ExportsResource extends BaseResource
{
    use PacesOperationPolls;
    use SendsTypedRequests;

    private readonly ExportDownloader $downloader;

    public function __construct(Connector $connector)
    {
        parent::__construct($connector);

        $this->downloader = new ExportDownloader;
    }

    /**
     * @param  list<string>  $tiers  Adds `renditions` or `assets` to the Source and uploaded Assets; empty adds neither.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function manifestForVideo(string $videoId, array $tiers = []): ExportManifestData
    {
        return $this->sendFor(new ExportVideoRequest($videoId, $tiers));
    }

    /**
     * Each object lands at `$destinationDir/$object->key`.
     *
     * @param  list<string>  $tiers  Adds `renditions` or `assets` to the Source and uploaded Assets; empty adds neither.
     * @param  (Closure(ExportDownloadProgress): mixed)|null  $onProgress  Called after each object; return false to pause.
     *
     * @throws LakeviewRequestException When any `/api/v1` call returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function video(
        string $videoId,
        string $destinationDir,
        array $tiers = [],
        ?Closure $onProgress = null,
    ): ExportDownloadOutcome {
        $manifest = $this->manifestForVideo($videoId, $tiers);

        $refetch = (fn (): ExportManifestData => $this->manifestForVideo($videoId, $tiers));

        return $this->downloader->download($manifest, $destinationDir, $refetch, $onProgress);
    }

    /**
     * Blocks until the Export succeeds. Each object lands at `$destinationDir/$object->key`.
     *
     * @param  list<string>  $tiers  Adds `renditions` or `assets` to the Source and uploaded Assets; empty adds neither.
     * @param  (Closure(ExportDownloadProgress): mixed)|null  $onProgress  Called after each object; return false to pause.
     * @param  positive-int  $maxPolls  How many polls to make before giving up on a server that never finishes.
     *
     * @throws LakeviewRequestException When any `/api/v1` call returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     * @throws OperationFailedException When the Export ends `failed` or `cancelled`.
     * @throws OperationTimedOutException When the Export does not resolve within `$maxPolls`.
     * @throws ExportManifestMissingException When the Export succeeds without a manifest.
     * @throws InvalidArgumentException When `$maxPolls` is below 1. No Export is created.
     */
    public function library(
        string $destinationDir,
        array $tiers = [],
        ?Closure $onProgress = null,
        int $maxPolls = self::DEFAULT_MAX_POLLS,
    ): ExportDownloadOutcome {
        $this->requireAPoll($maxPolls);

        $exportId = $this->sendFor(new CreateExportRequest($tiers === [] ? [] : ['tiers' => $tiers]))->id;

        $manifest = $this->waitForExport($exportId, $maxPolls);

        $refetch = (fn (): ExportManifestData => $this->waitForExport($exportId, $maxPolls));

        return $this->downloader->download($manifest, $destinationDir, $refetch, $onProgress);
    }

    /**
     * @param  positive-int  $maxPolls
     *
     * @throws OperationFailedException When the Export ends `failed` or `cancelled`.
     * @throws OperationTimedOutException When the Export does not succeed within `$maxPolls`.
     * @throws ExportManifestMissingException When the Export succeeds without a manifest.
     */
    private function waitForExport(string $exportId, int $maxPolls): ExportManifestData
    {
        $latest = null;

        // Only `/exports/{id}` returns the manifest, so each poll keeps the answer it saw.
        $this->pollUntilSucceeded($exportId, $maxPolls, function () use ($exportId, &$latest): OperationData {
            return $latest = $this->sendFor(new GetExportRequest($exportId));
        });
        $manifest = $latest?->meta['manifest'] ?? null;

        if (! is_array($manifest)) {
            throw new ExportManifestMissingException($exportId);
        }

        // A manifest that leaves out a field cannot be downloaded from, so it counts as missing.
        try {
            return ExportManifestData::fromArray($manifest);
        } catch (MissingWireFieldException) {
            throw new ExportManifestMissingException($exportId);
        }
    }
}
