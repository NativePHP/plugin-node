<?php

namespace NativePHP\Node\Commands;

use Illuminate\Console\Command;
use NativePHP\Node\Exceptions\NodeDownloadException;
use NativePHP\Node\Exceptions\UnsupportedNodeVersionException;
use NativePHP\Node\NodeRuntime;
use SuperNative\Desktop\Facades\System;

class DownloadNodeCommand extends Command
{
    protected $signature = 'node:download
                            {--arch= : The architecture to download Node for, "arm64" or "x64", this machine\'s by default}';

    protected $description = 'Download the Node runtime that your app bundles';

    public function handle(NodeRuntime $runtime): int
    {
        $platform = match (PHP_OS_FAMILY) {
            'Darwin' => 'macos',
            'Windows' => 'windows',
            default => 'linux',
        };

        $architecture = $this->option('arch') ?: System::arch();

        if (! in_array($architecture, ['arm64', 'x64'], true)) {
            $this->components->error("The architecture must be \"arm64\" or \"x64\", got \"{$architecture}\".");

            return self::FAILURE;
        }

        try {
            $release = $runtime->release();

            if ($release->retiredOn(now()->toDateString())) {
                $this->components->warn("Node {$release->line} is no longer supported by Node since {$release->end}. Choose a newer line in config/native/node.php.");
            }

            $archive = $release->archive($platform, $architecture)
                ?? throw new NodeDownloadException("Node {$release->version} has no download for {$platform} on {$architecture}.");

            $folder = NodeRuntime::FOLDER.'/'.$architecture;
            $program = $folder.'/'.$archive->programName();

            if ($runtime->has($archive, base_path($folder))) {
                $this->components->info("Node {$release->version} is already in {$program}.");

                return self::SUCCESS;
            }

            $this->components->task(
                "Downloading Node {$release->version} for {$platform} on {$architecture}",
                fn () => $runtime->download($archive, base_path($folder)),
            );
        } catch (UnsupportedNodeVersionException|NodeDownloadException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Node {$release->version} is ready in {$program}.");

        return self::SUCCESS;
    }
}
