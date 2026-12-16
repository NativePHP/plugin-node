<?php

use NativePHP\Node\Archive;
use NativePHP\Node\Releases;

$releases = Releases::fromFile(__DIR__.'/../../resources/releases.json');

it('carries the default line, with the newest line first', function () use ($releases) {
    $lines = $releases->lines();

    expect($lines)->toContain((require __DIR__.'/../../config/node.php')['version'])
        ->and($lines)->toBe(collect($lines)->sortDesc()->values()->all());
});

it('pins an archive with a checksum for each platform and architecture of each line', function (int $line) use ($releases) {
    $release = $releases->line($line);

    expect($release->version)->toStartWith("{$line}.")
        ->and($release->end)->toMatch('/^\d{4}-\d{2}-\d{2}$/')
        ->and(array_keys($release->archives))->toEqualCanonicalizing(['macos-arm64', 'macos-x64', 'linux-arm64', 'linux-x64', 'windows-arm64', 'windows-x64']);

    foreach ($release->archives as $key => $archive) {
        [$platform, $architecture] = explode('-', $key);
        $node = ['macos' => 'darwin', 'linux' => 'linux', 'windows' => 'win'][$platform];

        expect($archive->sha256)->toMatch('/^[0-9a-f]{64}$/')
            ->and($archive->file)->toBe("node-v{$release->version}-{$node}-{$architecture}".($platform === 'windows' ? '.zip' : '.tar.gz'));
    }
})->with(fn () => Releases::fromFile(__DIR__.'/../../resources/releases.json')->lines());

it('knows where an archive is served and where node is inside it', function () {
    $unix = new Archive('26.15.0', 'node-v26.15.0-darwin-arm64.tar.gz', str_repeat('0', 64));
    $windows = new Archive('26.15.0', 'node-v26.15.0-win-x64.zip', str_repeat('0', 64));

    expect($unix->url())->toBe('https://nodejs.org/dist/v26.15.0/node-v26.15.0-darwin-arm64.tar.gz')
        ->and($unix->program())->toBe('node-v26.15.0-darwin-arm64/bin/node')
        ->and($unix->programName())->toBe('node')
        ->and($windows->program())->toBe('node-v26.15.0-win-x64/node.exe')
        ->and($windows->programName())->toBe('node.exe');
});

it('counts a line as retired the day after Node ends it', function () use ($releases) {
    $release = $releases->line(24);

    expect($release->retiredOn($release->end))->toBeFalse()
        ->and($release->retiredOn(date('Y-m-d', strtotime($release->end.' +1 day'))))->toBeTrue();
});
