<?php

namespace NativePHP\Node;

/**
 * One archive of a Node release, as nodejs.org publishes it,
 * with the checksum in the release's SHASUMS256.txt, that
 * a download is checked against before it is unpacked.
 */
final class Archive
{
    public function __construct(
        public readonly string $version,
        public readonly string $file,
        public readonly string $sha256,
    ) {}

    /** Where nodejs.org serves the archive. */
    public function url(): string
    {
        return "https://nodejs.org/dist/v{$this->version}/{$this->file}";
    }

    /** The folder the archive holds everything in, such as "node-v26.15.0-darwin-arm64". */
    public function folder(): string
    {
        return (string) preg_replace('/\.(tar\.gz|zip)$/', '', $this->file);
    }

    /** The path of the node program inside the archive. */
    public function program(): string
    {
        return $this->isZip()
            ? $this->folder().'/node.exe'
            : $this->folder().'/bin/node';
    }

    /** The name of the node program, with ".exe" on Windows. */
    public function programName(): string
    {
        return $this->isZip() ? 'node.exe' : 'node';
    }

    public function isZip(): bool
    {
        return str_ends_with($this->file, '.zip');
    }
}
