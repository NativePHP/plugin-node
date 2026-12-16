<?php

namespace NativePHP\Node;

use InvalidArgumentException;

/**
 * The Node lines this version of the plugin carries, read from
 * resources/releases.json, which a scheduled workflow keeps
 * current with the releases and checksums on nodejs.org.
 */
final class Releases
{
    /**
     * @param  array<int, Release>  $releases
     */
    public function __construct(protected array $releases) {}

    public static function fromFile(string $path): self
    {
        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new InvalidArgumentException("The Node releases in {$path} are not valid JSON.");
        }

        $releases = [];

        foreach ($decoded as $line => $release) {
            $archives = [];

            foreach ($release['archives'] as $key => $archive) {
                $archives[$key] = new Archive($release['version'], $archive['file'], $archive['sha256']);
            }

            $releases[(int) $line] = new Release((int) $line, $release['version'], $release['end'], $archives);
        }

        return new self($releases);
    }

    /** The release of the given line, or null when the plugin does not carry it. */
    public function line(int $line): ?Release
    {
        return $this->releases[$line] ?? null;
    }

    /**
     * The lines the plugin carries, the newest first.
     *
     * @return list<int>
     */
    public function lines(): array
    {
        $lines = array_keys($this->releases);

        rsort($lines);

        return $lines;
    }
}
