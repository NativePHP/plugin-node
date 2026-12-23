<?php

namespace NativePHP\Node;

use Illuminate\Support\Facades\Log;
use NativePHP\Node\Exceptions\NodeNotBundledException;
use SuperNative\Desktop\Bundled\Bundled;
use SuperNative\Desktop\Bundled\Exceptions\FileNotBundledException;
use SuperNative\Desktop\ChildProcess\ChildProcess;
use SuperNative\Desktop\ChildProcess\Events\StartupError;
use SuperNative\Desktop\Testing\ChildProcessFake;

/**
 * What ChildProcess::node() does, which the plugin adds as a macro.
 */
final class NodeProcess
{
    /**
     * Start a script with the node program a build bundled, in the app's
     * root as php() starts its own. The fake records a call under the
     * name node, with no need for a lookup of the bundled program.
     *
     * @param  string|array<int, string>  $cmd
     * @param  array<string, string|null>|null  $env
     * @param  string|array<int, string>|null  $middleware
     */
    public static function start(
        ChildProcess $process,
        string|array $cmd,
        string $alias,
        ?array $env,
        bool $persistent,
        ?bool $handlesOwnShutdown,
        string|array|null $middleware,
    ): ChildProcess {
        $cmd = self::arguments($cmd);

        Script::ensureCommand($cmd, $alias);

        if ($process instanceof ChildProcessFake) {
            return $process->start(['node', ...$cmd], $alias, base_path(), $env, $persistent, $handlesOwnShutdown, $middleware);
        }

        [$script, $reason] = Script::resolve($cmd[0], base_path());

        if ($script === null) {
            Log::warning("ChildProcess::node() could not start {$alias}: {$reason}");

            event(new StartupError($alias, (string) $reason));

            return app()->make(ChildProcess::class, ['process' => [
                'alias' => $alias,
                'cmd' => $cmd,
                'cwd' => base_path(),
                'env' => $env,
                'persistent' => $persistent,
            ]]);
        }

        try {
            $node = Bundled::bin('node');
        } catch (FileNotBundledException $e) {
            throw new NodeNotBundledException($e);
        }

        return $process->start(
            [$node, $script, ...array_slice($cmd, 1)],
            $alias,
            base_path(),
            $env,
            $persistent,
            $handlesOwnShutdown ?? false,
            $middleware ?? [],
        );
    }

    /**
     * The command as a list, a string split on the spaces outside quotes.
     *
     * @param  string|array<int, string>  $cmd
     * @return list<string>
     */
    private static function arguments(string|array $cmd): array
    {
        if (is_array($cmd)) {
            return array_values(array_map(strval(...), $cmd));
        }

        return preg_match_all('/"[^"]*"|\'[^\']*\'|[^\s]+/', $cmd, $matches) ? $matches[0] : [];
    }
}
