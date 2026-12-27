# A plain PHP package, and a Laravel package on top

`lakeview/php-sdk` holds the client and needs no framework. `lakeview/laravel-sdk`, in a repository of its own, requires it and adds what only a Laravel app uses: the service provider, the config file, the `lakeview.webhook` middleware and the files for Laravel Boost.

One package could not serve both. WordPress plugins, Symfony apps and scripts would have to install Laravel's components, whose versions then clash with their own. Two packages from one repository need a tool that copies one folder to a second repository at each release, because Packagist reads one package from one repository. Two repositories need no such tool. The cost is a second release after a breaking change. A new API call needs a release of this package only, because the Laravel package accepts it.

## File parts do not go through Saloon

A file part is sent to a presigned storage address, and whoever holds that address can overwrite the object. Tools that record requests, such as Telescope, listen to Saloon and to Laravel's Http client, and would store the address. So `PresignedStorage` has a Guzzle client of its own that nothing listens to. The client's `storageHandler` argument replaces the transfer in a test, and the Laravel package uses it so that `Http::fake()` still catches file parts.
