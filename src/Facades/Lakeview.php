<?php

declare(strict_types=1);

namespace Lakeview\Sdk\Facades;

use Illuminate\Support\Facades\Facade;
use Lakeview\Sdk\LakeviewConnector;
use Lakeview\Sdk\Resources\ApiTokensResource;
use Lakeview\Sdk\Resources\AssetsResource;
use Lakeview\Sdk\Resources\AudioTracksResource;
use Lakeview\Sdk\Resources\CapabilitiesResource;
use Lakeview\Sdk\Resources\ExportsResource;
use Lakeview\Sdk\Resources\FieldSchemasResource;
use Lakeview\Sdk\Resources\FoldersResource;
use Lakeview\Sdk\Resources\ImportsResource;
use Lakeview\Sdk\Resources\LiveEventsResource;
use Lakeview\Sdk\Resources\LiveStreamsResource;
use Lakeview\Sdk\Resources\OperationsResource;
use Lakeview\Sdk\Resources\RenditionsResource;
use Lakeview\Sdk\Resources\ScreeningsResource;
use Lakeview\Sdk\Resources\SearchResource;
use Lakeview\Sdk\Resources\StatsResource;
use Lakeview\Sdk\Resources\TeamResource;
use Lakeview\Sdk\Resources\TestAccountsResource;
use Lakeview\Sdk\Resources\UploadsResource;
use Lakeview\Sdk\Resources\VideosResource;
use Lakeview\Sdk\Resources\WebhookEndpointsResource;

/**
 * @method static LakeviewConnector connector()
 * @method static string baseUrl()
 * @method static VideosResource videos()
 * @method static UploadsResource uploads()
 * @method static OperationsResource operations()
 * @method static ExportsResource exports()
 * @method static LiveStreamsResource liveStreams()
 * @method static LiveEventsResource liveEvents()
 * @method static ScreeningsResource screenings()
 * @method static WebhookEndpointsResource webhookEndpoints()
 * @method static TeamResource team()
 * @method static ApiTokensResource apiTokens()
 * @method static AssetsResource assets()
 * @method static AudioTracksResource audioTracks()
 * @method static RenditionsResource renditions()
 * @method static ImportsResource imports()
 * @method static FoldersResource folders()
 * @method static SearchResource search()
 * @method static StatsResource stats()
 * @method static FieldSchemasResource fieldSchemas()
 * @method static CapabilitiesResource capabilities()
 * @method static TestAccountsResource testAccounts()
 *
 * @see \Lakeview\Sdk\Lakeview
 */
final class Lakeview extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Lakeview\Sdk\Lakeview::class;
    }
}
