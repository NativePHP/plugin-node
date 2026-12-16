<?php

use NativePHP\Node\Tools\ReleaseUpdater;

/**
 * Node's index, schedule and checksums as the updater fetches them,
 * with the releases given, the newest first, as Node lists them.
 *
 * @param  array<string, string|false>  $releases  version => LTS name, or false
 */
function nodeOrg(array $releases, array $ends = ['v24' => '2028-04-30', 'v26' => '2029-04-30', 'v28' => '2031-04-30']): Closure
{
    return function (string $url) use ($releases, $ends): string {
        if ($url === ReleaseUpdater::INDEX) {
            return json_encode(array_map(fn ($version, $lts) => ['version' => "v{$version}", 'lts' => $lts], array_keys($releases), $releases));
        }

        if ($url === ReleaseUpdater::SCHEDULE) {
            return json_encode(array_map(fn (string $end) => ['end' => $end], $ends));
        }

        preg_match('#/dist/v([^/]+)/SHASUMS256\.txt$#', $url, $match);

        return implode("\n", array_map(
            fn (string $suffix) => hash('sha256', "{$match[1]}-{$suffix}")."  node-v{$match[1]}-{$suffix}",
            [...array_values(ReleaseUpdater::ARCHIVES), 'darwin-arm64.tar.xz', 'headers.tar.gz'],
        ))."\n";
    };
}

$pinned = fn (string $version, string $end) => [
    'version' => $version,
    'end' => $end,
    'archives' => array_map(fn (string $suffix) => ['file' => "node-v{$version}-{$suffix}", 'sha256' => hash('sha256', "{$version}-{$suffix}")], ReleaseUpdater::ARCHIVES),
];

it('leaves the pins as they are when nothing is newer', function () use ($pinned) {
    $releases = ['26' => $pinned('26.15.0', '2029-04-30'), '24' => $pinned('24.24.0', '2028-04-30')];

    $result = (new ReleaseUpdater(nodeOrg(['27.0.0' => false, '26.15.0' => 'Lithium', '24.24.0' => 'Krypton', '22.24.0' => 'Jod']), '2026-12-16'))->update($releases);

    expect($result['bump'])->toBe('none')
        ->and($result['notes'])->toBe([])
        ->and($result['releases'])->toBe([26 => $pinned('26.15.0', '2029-04-30'), 24 => $pinned('24.24.0', '2028-04-30')]);
});

it('pins a newer release of a line with its checksums, for a patch release', function () use ($pinned) {
    $releases = ['26' => $pinned('26.15.0', '2029-04-30'), '24' => $pinned('24.24.0', '2028-04-30')];

    $result = (new ReleaseUpdater(nodeOrg(['26.16.0' => 'Lithium', '26.15.0' => 'Lithium', '24.24.0' => 'Krypton']), '2026-12-16'))->update($releases);

    expect($result['bump'])->toBe('patch')
        ->and($result['notes'])->toBe(['Node 26 moves from 26.15.0 to 26.16.0.'])
        ->and($result['releases'][26])->toBe($pinned('26.16.0', '2029-04-30'))
        ->and($result['releases'][24])->toBe($pinned('24.24.0', '2028-04-30'));
});

it('adds a new LTS line, and no line older than those it carries, for a minor release', function () use ($pinned) {
    $releases = ['26' => $pinned('26.15.0', '2029-04-30'), '24' => $pinned('24.24.0', '2028-04-30')];

    $result = (new ReleaseUpdater(nodeOrg(['29.0.0' => false, '28.11.0' => 'Neon', '26.15.0' => 'Lithium', '24.24.0' => 'Krypton', '22.24.0' => 'Jod']), '2028-11-01'))->update($releases);

    expect($result['bump'])->toBe('minor')
        ->and(array_keys($result['releases']))->toBe([28, 26, 24])
        ->and($result['releases'][28])->toBe($pinned('28.11.0', '2031-04-30'))
        ->and($result['notes'])->toBe(['Node 28 is a new LTS line, at 28.11.0.']);
});

it('names a line Node has retired, and keeps it until a major release', function () use ($pinned) {
    $releases = ['26' => $pinned('26.15.0', '2029-04-30'), '24' => $pinned('24.24.0', '2028-04-30')];

    $result = (new ReleaseUpdater(nodeOrg(['26.15.0' => 'Lithium', '24.24.0' => 'Krypton']), '2028-05-01'))->update($releases);

    expect($result['bump'])->toBe('none')
        ->and(array_keys($result['releases']))->toBe([26, 24])
        ->and($result['retired'])->toBe(['Node 24 reached its end on 2028-04-30. Remove it in the next major release.']);
});

it('takes a new end date from the schedule', function () use ($pinned) {
    $result = (new ReleaseUpdater(nodeOrg(['26.15.0' => 'Lithium'], ['v26' => '2029-06-30']), '2026-12-16'))->update(['26' => $pinned('26.15.0', '2029-04-30')]);

    expect($result['releases'][26]['end'])->toBe('2029-06-30');
});

it('stops when a release lists no checksum for an archive', function () use ($pinned) {
    $fetch = nodeOrg(['26.16.0' => 'Lithium']);
    $missing = fn (string $url) => str_contains($url, 'SHASUMS') ? str_replace('win-x64.zip', 'win-x64.7z', $fetch($url)) : $fetch($url);

    expect(fn () => (new ReleaseUpdater($missing, '2026-12-16'))->update(['26' => $pinned('26.15.0', '2029-04-30')]))
        ->toThrow(RuntimeException::class, 'Node 26.16.0 lists no checksum for node-v26.16.0-win-x64.zip.');
});

it('keeps the shipped pins as Node published them on the day of their last update', function () {
    $releases = json_decode(file_get_contents(__DIR__.'/../../resources/releases.json'), true);

    expect(array_keys($releases))->toBe([26, 24])
        ->and($releases[26]['version'])->toBe('26.15.0')
        ->and($releases[24]['version'])->toBe('24.24.0')
        ->and($releases[26]['archives']['macos-arm64']['sha256'])->toBe('6de622de10ad1bd66a25d6d5d9cef09aafc9b9985a79e83dfa0d52f0c93be406');
});
