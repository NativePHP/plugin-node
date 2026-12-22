<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use NativePHP\Node\Archive;
use NativePHP\Node\Exceptions\NodeDownloadException;
use NativePHP\Node\Exceptions\UnsupportedNodeVersionException;
use NativePHP\Node\NodeRuntime;
use NativePHP\Node\Releases;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->source = temporaryFolder();
    $this->folder = temporaryFolder().'/arm64';

    $this->path = nodeArchive($this->source, 'node-v26.15.0-darwin-arm64');
    $this->app->instance(Releases::class, releasesWith($this->path));

    $this->runtime = app(NodeRuntime::class);
    $this->archive = $this->runtime->release()->archive('macos', 'arm64');

    // The names of every file in the folder, hidden ones as well, so
    // a test sees what a download, or a failed one, leaves there.
    $this->files = fn () => collect(File::allFiles($this->folder, true))->map->getRelativePathname()->sort()->values()->all();

    Http::preventStrayRequests();
});

it('downloads the archive, checks it and keeps node alone, with a record of its release', function () {
    Http::fake(['nodejs.org/*' => Http::response(file_get_contents($this->path))]);

    expect($this->runtime->has($this->archive, $this->folder))->toBeFalse();

    $this->runtime->download($this->archive, $this->folder);

    expect($this->runtime->has($this->archive, $this->folder))->toBeTrue()
        ->and(($this->files)())->toBe(['.lock', 'node', 'release.txt'])
        ->and(File::get($this->folder.'/node'))->toContain('echo "node')
        ->and(fileperms($this->folder.'/node') & 0777)->toBe(0755)
        ->and(File::get($this->folder.'/release.txt'))->toBe('node-v26.15.0-darwin-arm64');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://nodejs.org/dist/v26.15.0/node-v26.15.0-darwin-arm64.tar.gz');
});

it('does not take a program for the pinned release without its record', function (?string $record) {
    File::ensureDirectoryExists($this->folder);
    File::put($this->folder.'/node', 'a program');

    if ($record !== null) {
        File::put($this->folder.'/release.txt', $record);
    }

    expect($this->runtime->has($this->archive, $this->folder))->toBeFalse();
})->with([
    'no record' => [null],
    'a record cut short' => ['node-v26.1'],
    'another release' => ['node-v26.14.0-darwin-arm64'],
    'another platform' => ['node-v26.15.0-linux-arm64'],
]);

it('does not take a record without its program for the pinned release', function () {
    File::ensureDirectoryExists($this->folder);
    File::put($this->folder.'/release.txt', 'node-v26.15.0-darwin-arm64');

    expect($this->runtime->has($this->archive, $this->folder))->toBeFalse();
});

it('starts over after a run that was cut short', function () {
    File::ensureDirectoryExists($this->folder.'/.download/node-v26.15.0-darwin-arm64/bin');
    File::put($this->folder.'/.download/node-v26.15.0-darwin-arm64.tar.gz', 'cut short');
    File::put($this->folder.'/.download/node-v26.15.0-darwin-arm64/bin/node', 'cut short');
    Http::fake(['nodejs.org/*' => Http::response(file_get_contents($this->path))]);

    $this->runtime->download($this->archive, $this->folder);

    expect(($this->files)())->toBe(['.lock', 'node', 'release.txt'])
        ->and(File::get($this->folder.'/node'))->toContain('echo "node');
});

it('waits for another run, leaves its work alone and downloads nothing when that run placed the program', function () {
    Http::fake();
    File::ensureDirectoryExists($this->folder.'/.download');

    $other = new Process([PHP_BINARY, '-r', <<<'PHP'
        chdir($argv[1]);
        $lock = fopen('.lock', 'c');
        flock($lock, LOCK_EX);
        file_put_contents('.download/node', 'from the other run');
        echo 'locked';
        usleep(300_000);
        rename('.download/node', 'node');
        file_put_contents('release.txt', 'node-v26.15.0-darwin-arm64');
        PHP, $this->folder]);
    $other->start();
    $other->waitUntil(fn (string $type, string $output) => str_contains($output, 'locked'));

    $this->runtime->download($this->archive, $this->folder);

    expect($other->wait())->toBe(0)
        ->and(File::get($this->folder.'/node'))->toBe('from the other run')
        ->and(($this->files)())->toBe(['.lock', 'node', 'release.txt']);

    Http::assertNothingSent();
});

it('leaves nothing behind when a download fails', function (Closure $answer, string $message) {
    Http::fake(['nodejs.org/*' => $answer]);

    expect(fn () => $this->runtime->download($this->archive, $this->folder))
        ->toThrow(NodeDownloadException::class, $message);

    expect(($this->files)())->toBe(['.lock']);
})->with([
    'another file' => [fn () => Http::response('not the archive'), 'The download of node-v26.15.0-darwin-arm64.tar.gz does not match its checksum, so it was deleted.'],
    'no such file' => [fn () => Http::response('', 404), 'Node could not be downloaded from https://nodejs.org/dist/v26.15.0/node-v26.15.0-darwin-arm64.tar.gz: HTTP 404.'],
    'no connection' => [fn () => throw new ConnectionException('Could not resolve host'), 'Node could not be downloaded from https://nodejs.org/dist/v26.15.0/node-v26.15.0-darwin-arm64.tar.gz: Could not resolve host'],
]);

it('keeps the program that is there when the new archive cannot be unpacked', function () {
    File::ensureDirectoryExists($this->folder);
    File::put($this->folder.'/node', 'older');
    File::put($this->folder.'/release.txt', 'node-v26.14.0-darwin-arm64');
    Http::fake(['nodejs.org/*' => Http::response('not an archive')]);

    $archive = new Archive('26.15.0', 'node-v26.15.0-darwin-arm64.tar.gz', hash('sha256', 'not an archive'));

    expect(fn () => $this->runtime->download($archive, $this->folder))
        ->toThrow(NodeDownloadException::class, 'node-v26.15.0-darwin-arm64/bin/node could not be unpacked from node-v26.15.0-darwin-arm64.tar.gz');

    expect(($this->files)())->toBe(['.lock', 'node', 'release.txt'])
        ->and(File::get($this->folder.'/node'))->toBe('older')
        ->and(File::get($this->folder.'/release.txt'))->toBe('node-v26.14.0-darwin-arm64');
});

it('throws for a line the plugin does not carry, naming the line, the plugin\'s version and the lines it has', function (mixed $chosen, string $named) {
    config(['native.node.version' => $chosen]);

    expect(fn () => $this->runtime->release())
        ->toThrow(fn (UnsupportedNodeVersionException $e) => expect($e->getMessage())
            ->toContain("Node {$named} is not available in nativephp/plugin-node ")
            ->toEndWith(", which carries Node 26. Set 'version' in config/native/node.php to one of those lines."));
})->with([
    'an older line' => [22, '22'],
    'a version' => ['26.15.0', '26.15.0'],
    'a name' => ['lts', 'lts'],
]);

it('takes the line as a string of digits too', function () {
    config(['native.node.version' => '26']);

    expect($this->runtime->release()->line)->toBe(26);
});

it('unpacks node.exe from a Windows archive', function () {
    $path = nodeArchive($this->source, 'node-v26.15.0-win-x64');
    $archive = releasesWith($path)->line(26)->archive('windows', 'x64');
    Http::fake(['nodejs.org/*' => Http::response(file_get_contents($path))]);

    $this->runtime->download($archive, $this->folder);

    expect($this->runtime->has($archive, $this->folder))->toBeTrue()
        ->and(($this->files)())->toBe(['.lock', 'node.exe', 'release.txt']);
})->skip(PHP_OS_FAMILY !== 'Darwin', 'Only the bsdtar of macOS and Windows unpacks a zip.');
