<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use NativePHP\Node\Releases;

beforeEach(function () {
    $this->source = temporaryFolder();
    $this->archive = nodeArchive($this->source, 'node-v26.15.0-darwin-arm64');
    $this->app->instance(Releases::class, releasesWith($this->archive));

    $this->folder = base_path('nativephp/plugins/nativephp/plugin-node');
    $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(base_path('nativephp')));

    Http::preventStrayRequests();
});

it('downloads Node into the folder the build reads it from', function () {
    Http::fake(['nodejs.org/*' => Http::response(file_get_contents($this->archive))]);

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node 26.15.0 for macos on arm64 is ready in nativephp/plugins/nativephp/plugin-node.')
        ->assertExitCode(0);

    expect(is_file($this->folder.'/node-v26.15.0-darwin-arm64/node'))->toBeTrue();
})->skip(PHP_OS_FAMILY !== 'Darwin', 'The fixture is an archive for macOS.');

it('refuses an architecture Node is not built for', function () {
    $this->artisan('node:download', ['--arch' => 'ppc'])
        ->expectsOutputToContain('The architecture must be "arm64" or "x64", got "ppc".')
        ->assertExitCode(1);
});

it('names the lines it carries when the app chooses another', function () {
    config(['native.node.version' => 20]);

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('Node 20 is not available in nativephp/plugin-node')
        ->assertExitCode(1);

    Http::assertNothingSent();
});

it('says so when the download does not match its checksum', function () {
    Http::fake(['nodejs.org/*' => Http::response('not the archive')]);

    $this->artisan('node:download', ['--arch' => 'arm64'])
        ->expectsOutputToContain('does not match its checksum')
        ->assertExitCode(1);
})->skip(PHP_OS_FAMILY !== 'Darwin', 'The fixture is an archive for macOS.');
