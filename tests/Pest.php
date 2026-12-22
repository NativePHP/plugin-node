<?php

use Illuminate\Support\Facades\File;
use NativePHP\Node\Archive;
use NativePHP\Node\Release;
use NativePHP\Node\Releases;
use NativePHP\Node\Tests\TestCase;

uses(TestCase::class)->in('Feature');

/**
 * A folder of the temp folder, which the test removes again.
 */
function temporaryFolder(): string
{
    $folder = sys_get_temp_dir().'/plugin-node-'.bin2hex(random_bytes(4));

    File::ensureDirectoryExists($folder);

    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($folder));

    return realpath($folder);
}

/**
 * An archive laid out as Node's archives are, with
 * a node program that is a shell script and npm
 * and a readme beside it, which stay packed.
 */
function nodeArchive(string $folder, string $name): string
{
    $root = $name;
    $program = str_contains($name, '-win-') ? "{$root}/node.exe" : "{$root}/bin/node";

    File::ensureDirectoryExists(dirname("{$folder}/src/{$program}"));
    File::put("{$folder}/src/{$program}", "#!/bin/sh\n# {$name}\necho \"node \$@\"\n");
    File::put("{$folder}/src/{$root}/README.md", 'Node');
    File::ensureDirectoryExists("{$folder}/src/{$root}/bin");
    File::put("{$folder}/src/{$root}/bin/npm", 'npm');

    $archive = str_contains($name, '-win-') ? "{$folder}/{$name}.zip" : "{$folder}/{$name}.tar.gz";
    $format = str_contains($name, '-win-') ? ['--format', 'zip', '-cf'] : ['-czf'];

    exec(implode(' ', array_map('escapeshellarg', ['tar', ...$format, $archive, '-C', "{$folder}/src", $root])), $output, $status);

    expect($status)->toBe(0);

    File::deleteDirectory("{$folder}/src");

    return $archive;
}

/**
 * The plugin's releases, with the given archive as its only line.
 */
function releasesWith(string $archive, int $line = 26, string $version = '26.15.0', string $end = '2029-04-30'): Releases
{
    preg_match('/-(darwin|linux|win)-(arm64|x64)\./', basename($archive), $match);

    $platform = ['darwin' => 'macos', 'linux' => 'linux', 'win' => 'windows'][$match[1]];

    return new Releases([
        $line => new Release($line, $version, $end, [
            "{$platform}-{$match[2]}" => new Archive($version, basename($archive), hash_file('sha256', $archive)),
        ]),
    ]);
}
