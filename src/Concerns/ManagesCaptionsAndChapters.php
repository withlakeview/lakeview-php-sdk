<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Concerns;

use Lakeview\Sdk\Data\CaptionTranslationData;
use Lakeview\Sdk\Data\ChaptersData;
use Lakeview\Sdk\Data\CostEnvelopeData;
use Lakeview\Sdk\Data\VideoData;
use Lakeview\Sdk\Exceptions\LakeviewRequestException;
use Lakeview\Sdk\Exceptions\MissingFieldException;
use Lakeview\Sdk\Requests\Videos\PreviewCaptionTranslationRequest;
use Lakeview\Sdk\Requests\Videos\PreviewRetranscribeVideoRequest;
use Lakeview\Sdk\Requests\Videos\PreviewTranscribeVideoAnywayRequest;
use Lakeview\Sdk\Requests\Videos\ReplaceVideoChaptersRequest;
use Lakeview\Sdk\Requests\Videos\RequestCaptionTranslationRequest;
use Lakeview\Sdk\Requests\Videos\RetranscribeVideoRequest;
use Lakeview\Sdk\Resources\VideosResource;

/**
 * The chapter, transcription and caption translation methods of {@see VideosResource}, kept here so that file
 * stays readable.
 *
 * @internal
 */
trait ManagesCaptionsAndChapters
{
    use SendsTypedRequests;

    /**
     * Translates the captions of the primary audio track, or of `$audioTrackId` when given.
     * A language that already has a caption comes back `skipped`; pass `$retranslate` to
     * translate it again. A caption a human edited comes back `requires_confirmation`;
     * pass `$force` as well to overwrite it.
     *
     * @param  list<string>  $targetLanguages  BCP-47 language tags, e.g. `['fr', 'pt-BR']`.
     * @return list<CaptionTranslationData>
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function requestCaptionTranslations(
        string $videoId,
        array $targetLanguages,
        ?string $audioTrackId = null,
        bool $retranslate = false,
        bool $force = false,
    ): array {
        return $this->sendFor(new RequestCaptionTranslationRequest($videoId, self::captionTranslationPayload($targetLanguages, $audioTrackId, $retranslate, $force)));
    }

    /**
     * What `requestCaptionTranslations()` would cost with the same arguments, without
     * starting anything. `verdict` says whether the translations may start.
     *
     * @param  list<string>  $targetLanguages  BCP-47 language tags, e.g. `['fr', 'pt-BR']`.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function previewRequestCaptionTranslations(
        string $videoId,
        array $targetLanguages,
        ?string $audioTrackId = null,
        bool $retranslate = false,
        bool $force = false,
    ): CostEnvelopeData {
        return $this->sendFor(new PreviewCaptionTranslationRequest($videoId, self::captionTranslationPayload($targetLanguages, $audioTrackId, $retranslate, $force)));
    }

    /**
     * Stores `$chapters` as the Video's whole chapter list, in place of the ones it has.
     * Send every chapter in time order: the first starts at 0, and each one ends where the
     * next starts. A later processing run never replaces chapters saved here. An empty list
     * removes the chapters; the Video then has none saved, so a later run may add generated
     * ones. The Video must have finished processing.
     *
     * @param  list<array{start: int|float, title: string, description?: ?string}>  $chapters  `start` is in seconds.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function replaceChapters(string $videoId, array $chapters): ChaptersData
    {
        return $this->sendFor(new ReplaceVideoChaptersRequest($videoId, ['chapters' => $chapters]));
    }

    /**
     * What `transcribeAnyway()` would cost, without starting anything. `verdict` says
     * whether the run may start.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function previewTranscribeAnyway(string $videoId): CostEnvelopeData
    {
        return $this->sendFor(new PreviewTranscribeVideoAnywayRequest($videoId));
    }

    /**
     * Runs transcription again on the primary audio track. The new transcript replaces the
     * old one, even one a person corrected, and the captions made from it are made again.
     * Translations made from the old transcript are kept, marked as made from a replaced
     * transcript, until they are translated again; uploaded captions stay. The run is only
     * queued when this returns, and it records transcription cost. The server refuses with
     * a 422 while the Video is processing or a transcription is still running, and answers
     * 503 `provider_budget_exhausted` with a retry delay while Lakeview's own spending limit
     * with the transcription provider is reached.
     *
     * Pass `$language`, a tag such as `sq`, when the first run heard the wrong language; leave
     * it null to let the provider detect the language again. The server refuses a tag the
     * provider does not take with a 422.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function retranscribe(string $videoId, ?string $language = null): VideoData
    {
        return $this->sendFor(new RetranscribeVideoRequest($videoId, $language === null ? [] : ['language' => $language]));
    }

    /**
     * What `retranscribe()` would cost, without starting anything. `verdict` says
     * whether the run may start.
     *
     * @throws LakeviewRequestException When the server returns a 4xx or 5xx response.
     * @throws MissingFieldException When the response leaves out a field the API always sends. The request may have succeeded on the server.
     */
    public function previewRetranscribe(string $videoId, ?string $language = null): CostEnvelopeData
    {
        return $this->sendFor(new PreviewRetranscribeVideoRequest($videoId, $language === null ? [] : ['language' => $language]));
    }

    /**
     * The request and its dry run send the same body.
     *
     * @param  list<string>  $targetLanguages
     * @return array{target_languages: list<string>, audio_track_id: ?string, retranslate: bool, force: bool}
     */
    private static function captionTranslationPayload(array $targetLanguages, ?string $audioTrackId, bool $retranslate, bool $force): array
    {
        return [
            'target_languages' => $targetLanguages,
            'audio_track_id' => $audioTrackId,
            'retranslate' => $retranslate,
            'force' => $force,
        ];
    }
}
