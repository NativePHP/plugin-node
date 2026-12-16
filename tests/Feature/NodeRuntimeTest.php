<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use NativePHP\Node\Exceptions\NodeDownloadException;
use NativePHP\Node\Exceptions\UnsupportedNodeVersionException;
use NativePHP\Node\NodeRuntime;
use NativePHP\Node\Releases;
use SuperNative\Desktop\Bundled\Contracts\BundlesFiles;

beforeEach(function () {
    $this->source = temporaryFolder();
    $this->folder = temporaryFolder();

    $this->archive = nodeArchive($this->source, 'node-v26.15.0-darwin-arm64');
    $this->app->instance(Releases::class, releasesWith($this->archive));

    Http::preventStrayRequests();
});

it('is the class of the plugin\'s assets_class', function () {
    $manifest = json_decode(file_get_contents(__DIR__.'/../../nativephp.json'), true);

    expect($manifest['assets_class'])->toBe(NodeRuntime::class)
        ->and(app(NodeRuntime::class))->toBeInstanceOf(BundlesFiles::class);
});

it('downloads the archive, checks it and unpacks node alone, for bin/node', function () {
    Http::fake(['nodejs.org/*' => Http::response(file_get_contents($this->archive))]);

    $files = app(NodeRuntime::class)->files('macos', 'arm64', $this->folder);

    expect($files)->toBe(['node-v26.15.0-darwin-arm64/node' => 'bin/node'])
        ->and(File::allFiles($this->folder))->toHaveCount(2)
        ->and(is_file($this->folder.'/node-v26.15.0-darwin-arm64.tar.gz'))->toBeTrue()
        ->and(File::get($this->folder.'/node-v26.15.0-darwin-arm64/node'))->toContain('echo "node')
        ->and(fileperms($this->folder.'/node-v26.15.0-darwin-arm64/node') & 0777)->toBe(0755);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://nodejs.org/dist/v26.15.0/node-v26.15.0-darwin-arm64.tar.gz');
});

it('downloads nothing when the folder has the archive, and unpacks it', function () {
    File::copy($this->archive, $this->folder.'/node-v26.15.0-darwin-arm64.tar.gz');

    expect(app(NodeRuntime::class)->files('macos', 'arm64', $this->folder))->toBe(['node-v26.15.0-darwin-arm64/node' => 'bin/node'])
        ->and(is_file($this->folder.'/node-v26.15.0-darwin-arm64/node'))->toBeTrue();

    Http::assertNothingSent();
});

it('downloads and unpacks nothing when node is unpacked already', function () {
    File::ensureDirectoryExists($this->folder.'/node-v26.15.0-darwin-arm64');
    File::put($this->folder.'/node-v26.15.0-darwin-arm64/node', 'unpacked');

    expect(app(NodeRuntime::class)->files('macos', 'arm64', $this->folder))->toBe(['node-v26.15.0-darwin-arm64/node' => 'bin/node'])
        ->and(File::get($this->folder.'/node-v26.15.0-darwin-arm64/node'))->toBe('unpacked');

    Http::assertNothingSent();
});

it('downloads again over an archive in the folder that does not match its checksum', function () {
    File::put($this->folder.'/node-v26.15.0-darwin-arm64.tar.gz', 'cut short');
    Http::fake(['nodejs.org/*' => Http::response(file_get_contents($this->archive))]);

    app(NodeRuntime::class)->files('macos', 'arm64', $this->folder);

    expect(hash_file('sha256', $this->folder.'/node-v26.15.0-darwin-arm64.tar.gz'))->toBe(hash_file('sha256', $this->archive));

    Http::assertSentCount(1);
});

it('deletes a download that does not match its checksum and unpacks nothing from it', function () {
    Http::fake(['nodejs.org/*' => Http::response('not the archive')]);

    expect(fn () => app(NodeRuntime::class)->files('macos', 'arm64', $this->folder))
        ->toThrow(NodeDownloadException::class, 'The download of node-v26.15.0-darwin-arm64.tar.gz does not match its checksum, so it was deleted.');

    expect(File::allFiles($this->folder, true))->toBe([]);
});

it('stops the build when nodejs.org does not answer with the archive', function () {
    Http::fake(['nodejs.org/*' => Http::response('', 404)]);

    expect(fn () => app(NodeRuntime::class)->files('macos', 'arm64', $this->folder))
        ->toThrow(NodeDownloadException::class, 'Node could not be downloaded from https://nodejs.org/dist/v26.15.0/node-v26.15.0-darwin-arm64.tar.gz: HTTP 404.');

    expect(File::allFiles($this->folder, true))->toBe([]);
});

it('stops the build for a platform or an architecture that Node has no archive for', function () {
    expect(fn () => app(NodeRuntime::class)->files('macos', 'x64', $this->folder))
        ->toThrow(NodeDownloadException::class, 'Node 26.15.0 has no download for macos on x64.');
});

it('throws for a line the plugin does not carry, naming the line, the plugin\'s version and the lines it has', function (mixed $chosen, string $named) {
    config(['native.node.version' => $chosen]);

    expect(fn () => app(NodeRuntime::class)->files('macos', 'arm64', $this->folder))
        ->toThrow(UnsupportedNodeVersionException::class, "Node {$named} is not available in nativephp/plugin-node ");

    try {
        app(NodeRuntime::class)->files('macos', 'arm64', $this->folder);
    } catch (UnsupportedNodeVersionException $e) {
        expect($e->getMessage())->toEndWith(", which carries Node 26. Set 'version' in config/native/node.php to one of those lines.");
    }

    Http::assertNothingSent();
})->with([
    'an older line' => [22, '22'],
    'a version' => ['26.15.0', '26.15.0'],
    'a name' => ['lts', 'lts'],
]);

it('takes the line as a string of digits too', function () {
    config(['native.node.version' => '26']);
    File::copy($this->archive, $this->folder.'/node-v26.15.0-darwin-arm64.tar.gz');

    expect(app(NodeRuntime::class)->files('macos', 'arm64', $this->folder))->toBe(['node-v26.15.0-darwin-arm64/node' => 'bin/node']);
});

it('warns once about a line Node no longer supports, and bundles it all the same', function () {
    $this->app->instance(Releases::class, releasesWith($this->archive, end: '2026-01-01'));
    File::copy($this->archive, $this->folder.'/node-v26.15.0-darwin-arm64.tar.gz');

    $runtime = new class(app(Releases::class)) extends NodeRuntime
    {
        public array $warnings = [];

        protected function warn(string $message): void
        {
            $this->warnings[] = $message;
        }
    };

    expect($runtime->files('macos', 'arm64', $this->folder))->toBe(['node-v26.15.0-darwin-arm64/node' => 'bin/node']);

    $runtime->release();

    expect($runtime->warnings)->toBe(['Node 26 is no longer supported by Node since 2026-01-01. Choose a newer line in config/native/node.php.']);
});

it('unpacks node.exe from a Windows archive, for bin/node.exe', function () {
    $archive = nodeArchive($this->source, 'node-v26.15.0-win-x64');
    $this->app->instance(Releases::class, releasesWith($archive));
    File::copy($archive, $this->folder.'/node-v26.15.0-win-x64.zip');

    expect(app(NodeRuntime::class)->files('windows', 'x64', $this->folder))->toBe(['node-v26.15.0-win-x64/node.exe' => 'bin/node.exe'])
        ->and(is_file($this->folder.'/node-v26.15.0-win-x64/node.exe'))->toBeTrue();
})->skip(PHP_OS_FAMILY !== 'Darwin', 'Only the bsdtar of macOS and Windows unpacks a zip.');
