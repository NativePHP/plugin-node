<?php

namespace NativePHP\Node;

/**
 * The newest release of a Node LTS line that the plugin carries,
 * the day Node stops supporting that line, and the archive of
 * every platform and architecture, keyed as "macos-arm64".
 */
final class Release
{
    /**
     * @param  array<string, Archive>  $archives
     */
    public function __construct(
        public readonly int $line,
        public readonly string $version,
        public readonly string $end,
        public readonly array $archives,
    ) {}

    /** The archive for a platform and an architecture, or null when Node has none. */
    public function archive(string $platform, string $architecture): ?Archive
    {
        return $this->archives["{$platform}-{$architecture}"] ?? null;
    }

    /** Whether Node no longer supports the line on the given day, written as Y-m-d. */
    public function retiredOn(string $day): bool
    {
        return $this->end < $day;
    }
}
