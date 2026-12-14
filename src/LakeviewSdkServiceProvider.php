<?php

declare(strict_types=1);

namespace Lakeview\Sdk;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Lakeview\Sdk\Http\Middleware\VerifyWebhookSignature;

final class LakeviewSdkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/lakeview-sdk.php', 'lakeview-sdk');

        $this->app->singleton(Lakeview::class, function (Application $app): Lakeview {
            /** @var array{base_url: string, token: ?string} $config */
            $config = $app->make('config')->get('lakeview-sdk');

            return new Lakeview(
                baseUrl: $config['base_url'],
                token: $config['token'] ?? null,
            );
        });

        $this->app->alias(Lakeview::class, 'lakeview-sdk');
    }

    public function boot(): void
    {
        /** @var Router $router */
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('lakeview.webhook', VerifyWebhookSignature::class);

        if ($this->app->runningInConsole()) {

            $this->publishes([
                __DIR__.'/../config/lakeview-sdk.php' => $this->app->configPath('lakeview-sdk.php'),
            ], 'lakeview-sdk-config');
        }
    }
}
