<?php

namespace NativePHP\Node;

use Illuminate\Support\ServiceProvider;
use NativePHP\Node\Commands\DownloadNodeCommand;
use SuperNative\Desktop\ChildProcess\ChildProcess;

class NodeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/node.php', 'native.node');

        $this->app->singleton(Releases::class, fn () => Releases::fromFile(__DIR__.'/../resources/releases.json'));
    }

    public function boot(): void
    {
        ChildProcess::macro('node', function (
            string|array $cmd,
            string $alias,
            ?array $env = null,
            ?bool $persistent = false,
            ?bool $handlesOwnShutdown = null,
            string|array|null $middleware = null,
        ): ChildProcess {
            /** @var ChildProcess $process */
            $process = $this;

            return NodeProcess::start($process, $cmd, $alias, $env, (bool) $persistent, $handlesOwnShutdown, $middleware);
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/node.php' => config_path('native/node.php'),
            ], 'native-node-config');

            $this->commands([DownloadNodeCommand::class]);
        }
    }
}
