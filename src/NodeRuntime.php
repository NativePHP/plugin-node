<?php

namespace NativePHP\Node;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use NativePHP\Node\Exceptions\NodeDownloadException;
use NativePHP\Node\Exceptions\UnsupportedNodeVersionException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Puts the node program of the line in the app's config into the
 * app's project, where the app's bundle list has it, but only
 * after the download matched the checksum the plugin pins.
 */
class NodeRuntime
{
    /** The folder in the app's project with a folder for each architecture. */
    public const FOLDER = 'nativephp/plugins/nativephp/plugin-node';

    /** The file beside the program that names the release it came from. */
    protected const RECORD = 'release.txt';

    public function __construct(protected Releases $releases) {}

    /** The release of the line the app chooses, which throws when the plugin does not carry it. */
    public function release(): Release
    {
        $chosen = config('native.node.version', 26);
        $line = is_int($chosen) || (is_string($chosen) && ctype_digit($chosen)) ? (int) $chosen : null;
        $release = $line === null ? null : $this->releases->line($line);

        return $release ?? throw UnsupportedNodeVersionException::forLine($chosen, $this->pluginVersion(), $this->releases->lines());
    }

    /** Whether the folder holds the program of this archive already. */
    public function has(Archive $archive, string $folder): bool
    {
        $record = $folder.'/'.self::RECORD;

        return is_file($folder.'/'.$archive->programName())
            && is_file($record)
            && File::get($record) === $archive->folder();
    }

    /**
     * Download the archive and put its program in the folder. The work is
     * done in a scratch folder, and what an interrupted run left there
     * is deleted first, so no partial file can end up as a program.
     */
    public function download(Archive $archive, string $folder): void
    {
        $scratch = $folder.'/.download';

        File::deleteDirectory($scratch);
        File::ensureDirectoryExists($scratch);

        try {
            $this->fetch($archive, $scratch.'/'.$archive->file);
            $this->unpack($archive, $scratch);
            $this->place($archive, $scratch.'/'.$archive->program(), $folder);
        } finally {
            File::deleteDirectory($scratch);
        }
    }

    protected function fetch(Archive $archive, string $path): void
    {
        try {
            $response = Http::timeout(600)->sink($path)->get($archive->url());
        } catch (Throwable $e) {
            throw new NodeDownloadException("Node could not be downloaded from {$archive->url()}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            throw new NodeDownloadException("Node could not be downloaded from {$archive->url()}: HTTP {$response->status()}.");
        }

        if (! hash_equals($archive->sha256, (string) hash_file('sha256', $path))) {
            throw new NodeDownloadException("The download of {$archive->file} does not match its checksum, so it was deleted. Run node:download again to download it once more.");
        }
    }

    /** Unpack the program alone, as npm and the rest of the archive stay out of the app. */
    protected function unpack(Archive $archive, string $scratch): void
    {
        $process = new Process(['tar', '-xf', $scratch.'/'.$archive->file, '-C', $scratch, $archive->program()]);
        $process->setTimeout(300)->run();

        if (! $process->isSuccessful() || ! is_file($scratch.'/'.$archive->program())) {
            throw new NodeDownloadException("{$archive->program()} could not be unpacked from {$archive->file}: ".trim($process->getErrorOutput()));
        }
    }

    /**
     * The record goes first and is written last, so a run that is cut
     * short in between leaves behind a program without a record. A
     * later run replaces it, so the record is always the truth.
     */
    protected function place(Archive $archive, string $program, string $folder): void
    {
        File::delete($folder.'/'.self::RECORD);
        File::chmod($program, 0755);
        File::move($program, $folder.'/'.$archive->programName());
        File::put($folder.'/'.self::RECORD, $archive->folder());
    }

    /** The version of this plugin, as Composer installed it. */
    protected function pluginVersion(): string
    {
        if (! InstalledVersions::isInstalled('nativephp/plugin-node')) {
            return 'unknown';
        }

        return InstalledVersions::getPrettyVersion('nativephp/plugin-node') ?? 'unknown';
    }
}
