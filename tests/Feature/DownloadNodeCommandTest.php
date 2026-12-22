<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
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
    $this->app->instance(Releases::class, releasesWith($this->archive, version: '26.16.0'));

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node 26.16.0 is ready in')
        ->assertExitCode(0);

    expect(File::get($this->folder.'/node'))->toContain('node-v26.16.0');
});

it('replaces the program when the app chooses another line', function () {
    $this->artisan('node:download', ['--arch' => 'arm64'])->assertExitCode(0);

    $this->archive = nodeArchive($this->source, "node-v24.24.0-{$this->name}-arm64");
    $this->app->instance(Releases::class, releasesWith($this->archive, 24, '24.24.0'));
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
    $this->app->instance(Releases::class, releasesWith($newer, version: '26.16.0'));

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('does not match its checksum')
        ->assertExitCode(1);

    expect(File::get($this->folder.'/node'))->toContain('node-v26.15.0')
        ->and(File::get($this->folder.'/release.txt'))->toBe("node-v26.15.0-{$this->name}-arm64");
});
