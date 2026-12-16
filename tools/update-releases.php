<?php

/*
 * Brings resources/releases.json up to date with nodejs.org, and tells
 * the workflow which release that calls for, through GITHUB_OUTPUT.
 */

use NativePHP\Node\Tools\ReleaseUpdater;

require __DIR__.'/../vendor/autoload.php';

$path = __DIR__.'/../resources/releases.json';

$fetch = function (string $url): string {
    $body = @file_get_contents($url, false, stream_context_create([
        'http' => ['timeout' => 60, 'user_agent' => 'nativephp-plugin-node-updater'],
    ]));

    if ($body === false) {
        throw new RuntimeException("Could not fetch {$url}.");
    }

    return $body;
};

$result = (new ReleaseUpdater($fetch, gmdate('Y-m-d')))->update(json_decode((string) file_get_contents($path), true));

file_put_contents($path, json_encode($result['releases'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

foreach ($result['notes'] as $note) {
    echo $note.PHP_EOL;
}

foreach ($result['retired'] as $note) {
    echo "::warning::{$note}".PHP_EOL;
}

if ($output = getenv('GITHUB_OUTPUT')) {
    $notes = implode("\n", array_map(fn (string $note) => "- {$note}", $result['notes']));

    file_put_contents($output, "bump={$result['bump']}\nnotes<<NOTES\n{$notes}\nNOTES\n", FILE_APPEND);
}
