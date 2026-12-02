<?php

namespace EduFlexit\ContentConnector;

use EduFlexit\ContentConnector\Contracts\ContentSource;
use EduFlexit\ContentConnector\Contracts\StatementStore;
use EduFlexit\ContentConnector\Sources\HttpContentSource;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

final class ContentConnectorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/content-connector.php', 'content-connector');

        $this->app->singleton(ContentSearch::class, function (Application $app): ContentSearch {
            $sources = [];

            foreach ($app['config']->get('content-connector.sources', []) as $name => $config) {
                $source = $this->makeSource($app, (string) $name, (array) $config);

                if ($source !== null) {
                    $sources[] = $source;
                }
            }

            return new ContentSearch($sources, $app->make(LoggerInterface::class));
        });

        $store = $this->app['config']->get('content-connector.statement_store');

        if (is_string($store) && $store !== '') {
            $this->app->bind(StatementStore::class, $store);
        }
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/content-connector.php' => $this->app->configPath('content-connector.php'),
        ], 'content-connector-config');

        $this->publishes([
            __DIR__.'/../resources/js' => $this->app->publicPath('vendor/content-connector'),
        ], 'content-connector-assets');

        if ($this->app['config']->get('content-connector.routes.enabled')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/content-connector.php');
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function makeSource(Application $app, string $name, array $config): ?ContentSource
    {
        if (! empty($config['class'])) {
            $source = $app->make($config['class']);

            if (! $source instanceof ContentSource) {
                throw new InvalidArgumentException("Content source [{$name}] must implement ".ContentSource::class.'.');
            }

            return $source;
        }

        // A source without a URL is switched off, so it can stay in the config with its env value unset.
        if (empty($config['url'])) {
            return null;
        }

        return new HttpContentSource(
            $app->make(Factory::class),
            $name,
            (string) $config['url'],
            isset($config['username']) ? (string) $config['username'] : null,
            isset($config['password']) ? (string) $config['password'] : null,
            (int) ($config['timeout'] ?? 10),
        );
    }
}
