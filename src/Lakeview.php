<?php

declare(strict_types=1);

namespace Lakeview\Sdk;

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
use SensitiveParameter;

class Lakeview
{
    public function __construct(
        protected string $baseUrl,
        #[SensitiveParameter] protected ?string $token = null,
    ) {}

    public function connector(): LakeviewConnector
    {
        return new LakeviewConnector(
            baseUrl: $this->baseUrl,
            token: $this->token,
        );
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function videos(): VideosResource
    {
        return new VideosResource($this->connector());
    }

    public function uploads(): UploadsResource
    {
        return new UploadsResource($this->connector());
    }

    public function operations(): OperationsResource
    {
        return new OperationsResource($this->connector());
    }

    public function exports(): ExportsResource
    {
        return new ExportsResource($this->connector());
    }

    public function liveStreams(): LiveStreamsResource
    {
        return new LiveStreamsResource($this->connector());
    }

    public function liveEvents(): LiveEventsResource
    {
        return new LiveEventsResource($this->connector());
    }

    public function screenings(): ScreeningsResource
    {
        return new ScreeningsResource($this->connector());
    }

    public function webhookEndpoints(): WebhookEndpointsResource
    {
        return new WebhookEndpointsResource($this->connector());
    }

    public function team(): TeamResource
    {
        return new TeamResource($this->connector());
    }

    public function apiTokens(): ApiTokensResource
    {
        return new ApiTokensResource($this->connector());
    }

    public function assets(): AssetsResource
    {
        return new AssetsResource($this->connector());
    }

    public function audioTracks(): AudioTracksResource
    {
        return new AudioTracksResource($this->connector());
    }

    public function renditions(): RenditionsResource
    {
        return new RenditionsResource($this->connector());
    }

    public function imports(): ImportsResource
    {
        return new ImportsResource($this->connector());
    }

    public function folders(): FoldersResource
    {
        return new FoldersResource($this->connector());
    }

    public function search(): SearchResource
    {
        return new SearchResource($this->connector());
    }

    public function stats(): StatsResource
    {
        return new StatsResource($this->connector());
    }

    public function fieldSchemas(): FieldSchemasResource
    {
        return new FieldSchemasResource($this->connector());
    }

    public function capabilities(): CapabilitiesResource
    {
        return new CapabilitiesResource($this->connector());
    }

    public function testAccounts(): TestAccountsResource
    {
        return new TestAccountsResource($this->connector());
    }
}
