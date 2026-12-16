<?php

namespace NativePHP\Node;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use NativePHP\Node\Exceptions\NodeDownloadException;
use NativePHP\Node\Exceptions\UnsupportedNodeVersionException;
use SuperNative\Desktop\Bundled\Contracts\BundlesFiles;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Gives every build of the app the node program of the
 * line in its config. It downloads the archive when
 * the folder is without it and checks it against
 * the pinned checksum before it unpacks node.
 */
class NodeRuntime implements BundlesFiles
{
    /** Whether the line Node retired was named once already. */
    protected bool $warned = false;

    public function __construct(protected Releases $releases) {}

    /**
     * @return array<string, string>
     */
    public function files(string $platform, string $architecture, string $folder): array
    {
        $release = $this->release();
        $archive = $release->archive($platform, $architecture);

        if ($archive === null) {
            throw new NodeDownloadException("Node {$release->version} has no download for {$platform} on {$architecture}.");
        }

        $program = $archive->folder().'/'.$archive->programName();

        if (! is_file($folder.'/'.$program)) {
            $this->unpack($archive, $this->download($archive, $folder), $folder);
        }

        return [$program => 'bin/'.$archive->programName()];
    }

    /**
     * The release of the line the app chooses, which throws when
     * the plugin does not carry it and warns when Node itself
     * no longer supports that line, while a build goes on.
     */
    public function release(): Release
    {
        $chosen = config('native.node.version', 26);
        $line = is_int($chosen) || (is_string($chosen) && ctype_digit($chosen)) ? (int) $chosen : null;
        $release = $line === null ? null : $this->releases->line($line);

        if ($release === null) {
            throw UnsupportedNodeVersionException::forLine($chosen, $this->pluginVersion(), $this->releases->lines());
        }

        if ($release->retiredOn(now()->toDateString()) && ! $this->warned) {
            $this->warned = true;

            $this->warn("Node {$release->line} is no longer supported by Node since {$release->end}. Choose a newer line in config/native/node.php.");
        }

        return $release;
    }

    /**
     * The archive in the folder, downloaded first when it is
     * missing, or does not match its checksum. A download
     * keeps a name of its own until the check is done.
     */
    protected function download(Archive $archive, string $folder): string
    {
        $path = $folder.'/'.$archive->file;

        if (is_file($path) && $this->matches($path, $archive)) {
            return $path;
        }

        File::delete($path);

        $partial = $path.'.part';

        try {
            $response = Http::timeout(600)->sink($partial)->get($archive->url());
        } catch (Throwable $e) {
            File::delete($partial);

            throw new NodeDownloadException("Node could not be downloaded from {$archive->url()}: {$e->getMessage()}", previous: $e);
        }

        if ($response->failed()) {
            File::delete($partial);

            throw new NodeDownloadException("Node could not be downloaded from {$archive->url()}: HTTP {$response->status()}.");
        }

        if (! $this->matches($partial, $archive)) {
            File::delete($partial);

            throw new NodeDownloadException("The download of {$archive->file} does not match its checksum, so it was deleted. Run the build again to download it once more.");
        }

        File::move($partial, $path);

        return $path;
    }

    protected function matches(string $path, Archive $archive): bool
    {
        return hash_equals($archive->sha256, (string) hash_file('sha256', $path));
    }

    /**
     * Unpack the node program alone into its own folder,
     * through a scratch folder, so a program unpacked
     * in part never replaces the one a build uses.
     */
    protected function unpack(Archive $archive, string $path, string $folder): void
    {
        $scratch = $folder.'/.unpacking-'.bin2hex(random_bytes(4));

        File::ensureDirectoryExists($scratch);

        try {
            $process = new Process(['tar', '-xf', $path, '-C', $scratch, $archive->program()]);
            $process->setTimeout(300)->run();

            $unpacked = $scratch.'/'.$archive->program();

            if (! $process->isSuccessful() || ! is_file($unpacked)) {
                throw new NodeDownloadException("{$archive->program()} could not be unpacked from {$archive->file}: ".trim($process->getErrorOutput()));
            }

            File::ensureDirectoryExists($folder.'/'.$archive->folder());
            File::move($unpacked, $folder.'/'.$archive->folder().'/'.$archive->programName());
            File::chmod($folder.'/'.$archive->folder().'/'.$archive->programName(), 0755);
        } finally {
            File::deleteDirectory($scratch);
        }
    }

    /** The version of this plugin, as Composer installed it. */
    protected function pluginVersion(): string
    {
        if (! InstalledVersions::isInstalled('nativephp/plugin-node')) {
            return 'unknown';
        }

        return InstalledVersions::getPrettyVersion('nativephp/plugin-node') ?? 'unknown';
    }

    /**
     * Say a thing to the developer who runs a build. The build has
     * no channel for a warning of a plugin, so the line goes to
     * the error output, which shows below the build's lines.
     */
    protected function warn(string $message): void
    {
        if (defined('STDERR')) {
            fwrite(STDERR, "  WARN  {$message}\n");
        }
    }
}
