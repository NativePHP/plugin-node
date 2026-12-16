<?php

namespace NativePHP\Node\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use NativePHP\Node\Exceptions\NodeDownloadException;
use NativePHP\Node\Exceptions\UnsupportedNodeVersionException;
use NativePHP\Node\NodeRuntime;
use SuperNative\Desktop\Internal\Bundled\BundleResolver;

class DownloadNodeCommand extends Command
{
    protected $signature = 'node:download
                            {--arch= : The architecture to download Node for, "arm64" or "x64", this machine\'s by default}';

    protected $description = 'Download the Node runtime that the next build of your app bundles';

    public function handle(NodeRuntime $runtime): int
    {
        $platform = match (PHP_OS_FAMILY) {
            'Darwin' => 'macos',
            'Windows' => 'windows',
            default => 'linux',
        };

        $architecture = $this->option('arch') ?: $this->architecture();

        if (! in_array($architecture, ['arm64', 'x64'], true)) {
            $this->components->error("The architecture must be \"arm64\" or \"x64\", got \"{$architecture}\".");

            return self::FAILURE;
        }

        // The folder each build hands the plugin, so a build
        // finds the download there, and does not download
        // it again while your config's line stays put.
        $folder = BundleResolver::downloadFolder(base_path(), 'nativephp/plugin-node');

        File::ensureDirectoryExists($folder);

        try {
            $release = $runtime->release();
            $runtime->files($platform, $architecture, $folder);
        } catch (UnsupportedNodeVersionException|NodeDownloadException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Node {$release->version} for {$platform} on {$architecture} is ready in ".str_replace(base_path().'/', '', $folder).'.');

        return self::SUCCESS;
    }

    /** This machine's architecture, named as the build names it. */
    protected function architecture(): string
    {
        $machine = strtolower(php_uname('m'));

        return match ($machine) {
            'arm64', 'aarch64' => 'arm64',
            'x86_64', 'amd64' => 'x64',
            default => $machine,
        };
    }
}
