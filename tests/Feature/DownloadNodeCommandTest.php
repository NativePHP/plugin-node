<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use NativePHP\Node\NodeRuntime;
use NativePHP\Node\Releases;

beforeEach(function () {
    $this->source = temporaryFolder();
    $this->name = PHP_OS_FAMILY === 'Darwin' ? 'darwin' : 'linux';
    $this->archive = nodeArchive($this->source, "node-v26.15.0-{$this->name}-arm64");
    $this->app->instance(Releases::class, releasesWith($this->archive));

    $this->folder = base_path('nativephp/plugins/nativephp/plugin-node/arm64');
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(base_path('nativephp')));

    Http::preventStrayRequests();
    Http::fake(['nodejs.org/*' => fn () => Http::response(file_get_contents($this->archive))]);
});

it('downloads Node to the path the app lists in its bundle', function () {
    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Downloading Node 26.15.0 for')
        ->expectsOutputToContain('Node 26.15.0 is ready in nativephp/plugins/nativephp/plugin-node/arm64/node.')
        ->assertExitCode(0);

    expect(is_executable($this->folder.'/node'))->toBeTrue();
});

it('downloads nothing when the program of the pinned release is there', function () {
    $this->artisan('node:download', ['--arch' => 'arm64'])->assertExitCode(0);

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node 26.15.0 is already in nativephp/plugins/nativephp/plugin-node/arm64/node.')
        ->assertExitCode(0);

    Http::assertSentCount(1);
});

it('replaces the program when the plugin pins a newer release', function () {
    $this->artisan('node:download', ['--arch' => 'arm64'])->assertExitCode(0);

    $this->archive = nodeArchive($this->source, "node-v26.16.0-{$this->name}-arm64");
    $this->app->instance(Releases::class, releasesWith($this->archive));

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node 26.16.0 is ready in')
        ->assertExitCode(0);

    expect(File::get($this->folder.'/node'))->toContain('node-v26.16.0');
});

it('replaces the program when the app chooses another line', function () {
    $this->artisan('node:download', ['--arch' => 'arm64'])->assertExitCode(0);

    $this->archive = nodeArchive($this->source, "node-v24.24.0-{$this->name}-arm64");
    $this->app->instance(Releases::class, releasesWith($this->archive));
    config(['native.node.version' => 24]);

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node 24.24.0 is ready in')
        ->assertExitCode(0);

    expect(File::get($this->folder.'/node'))->toContain('node-v24.24.0');
});

it('refuses an architecture Node is not built for', function () {
    $this->artisan('node:download', ['--arch' => 'ppc'])
        ->expectsOutputToContain('The architecture must be "arm64" or "x64", got "ppc".')
        ->assertExitCode(1);
});

it('says so when the release has no archive for the architecture', function () {
    $this->artisan('node:download', ['--arch' => 'x64'])
        ->expectsOutputToContain('Node 26.15.0 has no download for')
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('names the lines it carries when the app chooses another', function () {
    config(['native.node.version' => 20]);

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node 20 is not available in nativephp/plugin-node')
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('warns about a line Node no longer supports, and downloads it all the same', function () {
    $this->app->instance(Releases::class, releasesWith($this->archive, end: '2026-01-01'));

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node 26 is no longer supported by Node since 2026-01-01.')
        ->expectsOutputToContain('Node 26.15.0 is ready in')
        ->assertExitCode(0);
});

it('fails and keeps the program that is there when the download does not match its checksum', function () {
    $this->artisan('node:download', ['--arch' => 'arm64'])->assertExitCode(0);

    $newer = nodeArchive($this->source, "node-v26.16.0-{$this->name}-arm64");
    $this->app->instance(Releases::class, releasesWith($newer));

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('does not match its checksum')
        ->assertExitCode(1);

    expect(File::get($this->folder.'/node'))->toContain('node-v26.15.0')
        ->and(File::get($this->folder.'/release.txt'))->toBe("node-v26.15.0-{$this->name}-arm64");
});

it('fails with an error when tar runs past its time limit, and cleans up', function () {
    $tools = temporaryFolder();
    File::put($tools.'/tar', "#!/bin/sh\nexec sleep 30\n");
    File::chmod($tools.'/tar', 0755);

    $this->app->instance(NodeRuntime::class, new class(app(Releases::class)) extends NodeRuntime
    {
        protected float $unpackTimeout = 0.2;
    });

    $path = getenv('PATH');
    putenv("PATH={$tools}:{$path}");

    try {
        $this->artisan('node:download', ['--arch' => 'arm64'])
            ->expectsOutputToContain("node-v26.15.0-{$this->name}-arm64.tar.gz: tar did not finish within 0.2 seconds.")
            ->assertExitCode(1);
    } finally {
        putenv("PATH={$path}");
    }

    expect($this->folder.'/.download')->not->toBeDirectory()
        ->and($this->folder.'/node')->not->toBeFile();
});

it('fails with an error when the folder cannot be written to, and keeps the program that is there', function () {
    File::ensureDirectoryExists($this->folder);
    File::put($this->folder.'/node', 'older');
    File::chmod($this->folder, 0555);

    try {
        $this->artisan('node:download', ['--arch' => 'arm64'])
            ->expectsOutputToContain('Node could not be put in nativephp/plugins/nativephp/plugin-node/arm64: ')
            ->assertExitCode(1);
    } finally {
        File::chmod($this->folder, 0755);
    }

    expect(File::get($this->folder.'/node'))->toBe('older');

    Http::assertNothingSent();
});

it('fails with an error when the program cannot be put in place, and cleans up', function () {
    File::ensureDirectoryExists($this->folder.'/node');

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node could not be put in nativephp/plugins/nativephp/plugin-node/arm64: ')
        ->assertExitCode(1);

    expect($this->folder.'/.download')->not->toBeDirectory()
        ->and($this->folder.'/release.txt')->not->toBeFile();
});
