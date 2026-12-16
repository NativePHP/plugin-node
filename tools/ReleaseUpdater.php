<?php

namespace NativePHP\Node\Tools;

use Closure;
use RuntimeException;

/**
 * Pins the newest release of each line the plugin carries, and
 * of each new LTS line, with the checksums nodejs.org lists
 * for its archives in the SHASUMS256.txt of the release.
 */
final class ReleaseUpdater
{
    public const INDEX = 'https://nodejs.org/dist/index.json';

    public const SCHEDULE = 'https://raw.githubusercontent.com/nodejs/Release/main/schedule.json';

    /** The archive of each platform and architecture, by the end of its name. */
    public const ARCHIVES = [
        'macos-arm64' => 'darwin-arm64.tar.gz',
        'macos-x64' => 'darwin-x64.tar.gz',
        'linux-arm64' => 'linux-arm64.tar.gz',
        'linux-x64' => 'linux-x64.tar.gz',
        'windows-arm64' => 'win-arm64.zip',
        'windows-x64' => 'win-x64.zip',
    ];

    /**
     * @param  Closure(string): string  $fetch  the body at a URL
     * @param  string  $today  the day it runs, as Y-m-d
     */
    public function __construct(private Closure $fetch, private string $today) {}

    /**
     * The releases brought up to date, and the release they call
     * for: "patch" for a newer release of a line, "minor" for
     * a new line, or "none", with a note for every change.
     *
     * @param  array<int|string, array{version: string, end: string, archives: array<string, array{file: string, sha256: string}>}>  $releases
     * @return array{releases: array<int, array{version: string, end: string, archives: array<string, array{file: string, sha256: string}>}>, bump: string, notes: list<string>, retired: list<string>}
     */
    public function update(array $releases): array
    {
        $newest = $this->newestLtsReleases();
        $schedule = $this->json(self::SCHEDULE);

        $updated = [];
        $bump = 'none';
        $notes = [];
        $retired = [];

        foreach ($releases as $line => $release) {
            $line = (int) $line;
            $end = $schedule["v{$line}"]['end'] ?? $release['end'];
            $latest = $newest[$line] ?? null;

            if ($latest !== null && version_compare($latest, $release['version'], '>')) {
                $release = $this->pin($latest, $end);
                $bump = 'patch';
                $notes[] = "Node {$line} moves from {$releases[$line]['version']} to {$latest}.";
            }

            if ($end < $this->today) {
                $retired[] = "Node {$line} reached its end on {$end}. Remove it in the next major release.";
            }

            $updated[$line] = [...$release, 'end' => $end];
        }

        $carried = array_keys($updated);

        foreach ($newest as $line => $version) {
            $end = $schedule["v{$line}"]['end'] ?? null;

            if ($line <= max($carried) || ! is_string($end) || $end < $this->today) {
                continue;
            }

            $updated[$line] = $this->pin($version, $end);
            $bump = 'minor';
            $notes[] = "Node {$line} is a new LTS line, at {$version}.";
        }

        krsort($updated);

        return ['releases' => $updated, 'bump' => $bump, 'notes' => $notes, 'retired' => $retired];
    }

    /**
     * The newest release of each LTS line, keyed
     * by line, from Node's index, which lists
     * each release, with the newest first.
     *
     * @return array<int, string>
     */
    private function newestLtsReleases(): array
    {
        $newest = [];

        foreach ($this->json(self::INDEX) as $release) {
            if (($release['lts'] ?? false) === false) {
                continue;
            }

            $version = ltrim((string) $release['version'], 'v');

            $newest[(int) $version] ??= $version;
        }

        return $newest;
    }

    /**
     * A release with an archive for each platform
     * and architecture, and each checksum from
     * Node's SHASUMS256.txt of the release.
     *
     * @return array{version: string, end: string, archives: array<string, array{file: string, sha256: string}>}
     */
    private function pin(string $version, string $end): array
    {
        $sums = [];

        foreach (explode("\n", ($this->fetch)("https://nodejs.org/dist/v{$version}/SHASUMS256.txt")) as $row) {
            if (preg_match('/^([0-9a-f]{64})\s+(\S+)$/', trim($row), $match)) {
                $sums[$match[2]] = $match[1];
            }
        }

        $archives = [];

        foreach (self::ARCHIVES as $key => $suffix) {
            $file = "node-v{$version}-{$suffix}";

            $archives[$key] = [
                'file' => $file,
                'sha256' => $sums[$file] ?? throw new RuntimeException("Node {$version} lists no checksum for {$file}."),
            ];
        }

        return ['version' => $version, 'end' => $end, 'archives' => $archives];
    }

    /** @return array<mixed> */
    private function json(string $url): array
    {
        $decoded = json_decode(($this->fetch)($url), true);

        if (! is_array($decoded)) {
            throw new RuntimeException("{$url} did not answer with JSON.");
        }

        return $decoded;
    }
}
