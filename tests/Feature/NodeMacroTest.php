<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use NativePHP\Node\Exceptions\NodeNotBundledException;
use NativePHP\Node\Tests\Support\KeepsLines;
use NativePHP\Node\Tests\Support\RecordingBridge;
use SuperNative\Desktop\ChildProcess\ChildProcess as ChildProcessService;
use SuperNative\Desktop\ChildProcess\Events\StartupError;
use SuperNative\Desktop\Facades\ChildProcess;
use SuperNative\Desktop\Internal\Bridge\BridgeClient;
use SuperNative\Desktop\Internal\Queue\Pass as JobPass;
use SuperNative\Desktop\Internal\Runtime\WorkerMode;

beforeEach(function () {
    $this->bridge = new RecordingBridge;
    $this->app->instance(BridgeClient::class, $this->bridge);
    $this->app->forgetInstance('native.desktop.child-process');
    ChildProcess::clearResolvedInstances();

    // The folder of the programs the build bundles, as the shell
    // passes it, which the app's PHP turns into the bin disk,
    // holding the node program that the plugin downloaded.
    $this->programs = temporaryFolder();
    File::put($this->programs.'/node', '#!/bin/sh');
    config(['filesystems.disks.bundled_bin' => ['driver' => 'local', 'root' => $this->programs]]);

    $this->script = base_path('resources/node/dist/import.js');
    File::ensureDirectoryExists(dirname($this->script));
    File::put($this->script, 'console.log("import")');
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(base_path('resources/node')));
});

it('starts the script with the bundled node, in the app\'s root', function () {
    ChildProcess::node([$this->script, '--since=yesterday'], 'import', ['IMPORT_FOLDER' => '/tmp/in'], true, true, [KeepsLines::class]);

    expect($this->bridge->posts)->toBe([[
        'child-process/start',
        [
            'alias' => 'import',
            'cmd' => [$this->programs.'/node', realpath($this->script), '--since=yesterday'],
            'cwd' => base_path(),
            'env' => ['IMPORT_FOLDER' => '/tmp/in'],
            'persistent' => true,
            'handlesOwnShutdown' => true,
            'middleware' => [KeepsLines::class],
        ],
    ]]);
});

it('takes the script by a path from the app\'s root, and a command as a string', function () {
    ChildProcess::node('resources/node/dist/import.js "two words"', 'import');

    expect($this->bridge->posts[0][1]['cmd'])->toBe([$this->programs.'/node', realpath($this->script), '"two words"'])
        ->and($this->bridge->posts[0][1])->toMatchArray(['env' => null, 'persistent' => false, 'handlesOwnShutdown' => false]);
});

it('refuses a script that is outside the app, missing or a folder, with a StartupError', function (Closure $script, string $reason) {
    Event::fake([StartupError::class]);
    Log::spy();

    $process = ChildProcess::node([$script->call($this)], 'import');

    expect($process)->toBeInstanceOf(ChildProcessService::class)
        ->and($process->pid)->toBeNull()
        ->and($process->alias)->toBe('import')
        ->and($this->bridge->posts)->toBe([]);

    Event::assertDispatched(StartupError::class, fn (StartupError $event) => $event->alias === 'import' && str_starts_with($event->error, $reason));
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_starts_with($message, "ChildProcess::node() could not start import: {$reason}"));
})->with([
    'outside the app' => [fn () => $this->programs.'/node', 'Script is outside the app: '],
    'a link out of the app' => [fn () => tap(base_path('resources/node/dist/link.js'), fn (string $link) => symlink($this->programs.'/node', $link)), 'Script is outside the app: '],
    'missing' => [fn () => base_path('resources/node/dist/missing.js'), 'Script not found: '],
    'a folder' => [fn () => base_path('resources/node/dist'), 'Script is not a file: '],
]);

it('says how to add Node when the app has none, whether it bundles other programs or not', function (Closure $config) {
    config(['filesystems.disks.bundled_bin' => $config()]);

    expect(fn () => ChildProcess::node([$this->script], 'import'))
        ->toThrow(fn (NodeNotBundledException $e) => expect($e->getMessage())
            ->toContain('Run "php artisan node:download"')
            ->toContain("'nativephp/plugins/nativephp/plugin-node/arm64/node' => 'bin/node'")
            ->toContain('config/native/desktop.php'));

    expect($this->bridge->posts)->toBe([]);
})->with([
    'other programs' => [fn () => ['driver' => 'local', 'root' => temporaryFolder()]],
    'no programs' => [fn () => null],
]);

it('throws for a call that has no script or no alias', function (array $cmd, string $alias, string $message) {
    expect(fn () => ChildProcess::node($cmd, $alias))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no command' => [[], 'import', 'ChildProcess::node() needs a script, got an empty command.'],
    'an option of Node first' => [['--eval', 'process.exit()'], 'import', "ChildProcess::node() needs a script as the first element, got '--eval'. Node options cannot be the command. Pass them in NODE_OPTIONS through env."],
    'no alias' => [['resources/node/dist/import.js'], '', 'ChildProcess::node() needs an alias, got an empty one.'],
]);

it('starts the bundled node from a PHP child, a task and a job', function (array $marks) {
    foreach ($marks as $mark => $value) {
        $_SERVER[$mark] = $value;
    }

    try {
        ChildProcess::node([$this->script], 'import');
    } finally {
        foreach (array_keys($marks) as $mark) {
            unset($_SERVER[$mark]);
        }
    }

    expect($this->bridge->posts[0][1]['cmd'])->toBe([$this->programs.'/node', realpath($this->script)]);
})->with([
    'a PHP child' => [[WorkerMode::SERVER_KEY => '1']],
    'a task' => [[WorkerMode::SERVER_KEY => '1', WorkerMode::LANE_KEY => 'task.php']],
    'a job' => [[WorkerMode::SERVER_KEY => '1', WorkerMode::LANE_KEY => 'queue.php', JobPass::SERVER_KEY => '1']],
]);

describe('the fake', function () {
    it('records a call under the name node, with no lookup of the bundled program', function () {
        config(['filesystems.disks.bundled_bin' => null]);

        ChildProcess::fake();

        ChildProcess::node(['resources/node/dist/import.js', '--since=yesterday'], 'import', ['IMPORT_FOLDER' => '/tmp/in']);

        ChildProcess::assertStarted(fn ($cmd, $alias, $cwd, $env, $persistent) => $cmd === ['node', 'resources/node/dist/import.js', '--since=yesterday']
            && $alias === 'import'
            && $cwd === base_path()
            && $env === ['IMPORT_FOLDER' => '/tmp/in']
            && $persistent === false);
    });

    it('records handlesOwnShutdown and middleware only when the call passes them', function () {
        $fake = ChildProcess::fake();

        ChildProcess::node(['import.js'], 'import');
        ChildProcess::node(['import.js'], 'tail', handlesOwnShutdown: true, middleware: KeepsLines::class);

        expect(array_keys($fake->starts[0]))->toBe(['cmd', 'alias', 'cwd', 'env', 'persistent'])
            ->and($fake->starts[1])->toMatchArray(['handlesOwnShutdown' => true, 'middleware' => KeepsLines::class]);
    });

    it('still throws for a call that has no script', function () {
        ChildProcess::fake();

        expect(fn () => ChildProcess::node(['-e', 'process.exit()'], 'import'))->toThrow(InvalidArgumentException::class);
    });
});
