<?php

use NativePHP\Node\NodeServiceProvider;
use SuperNative\Desktop\Internal\Plugin\ManifestCheck;
use SuperNative\Desktop\Internal\Plugin\Plugin;

it('chooses Node 26 unless the app says otherwise', function () {
    expect(config('native.node.version'))->toBe(26);
});

it('publishes its config to config/native/node.php, with the comment as written', function () {
    $published = NodeServiceProvider::pathsToPublish(NodeServiceProvider::class, 'native-node-config');

    expect(array_values($published))->toBe([config_path('native/node.php')])
        ->and(file_get_contents(array_key_first($published)))->toContain(implode("\n", [
            '    | Here you may choose the Node LTS line that is bundled with your app.',
            '    | Any LTS line which Node itself still supports may be chosen here.',
            '    | The build will list the available lines if you choose another.',
        ]));
});

it('ships no native code and no section of its own, as a plugin that only downloads files', function () {
    $manifest = json_decode(file_get_contents(__DIR__.'/../../nativephp.json'), true);
    $plugin = new Plugin('nativephp/plugin-node', '1.0.0', dirname(__DIR__, 2), $manifest, 'macos');

    expect($plugin->declaresPlatform())->toBeFalse()
        ->and($plugin->shipsFiles())->toBeTrue()
        ->and($manifest)->not->toHaveKey('platforms');
});

it('passes the checks a build makes on its manifest', function () {
    $manifest = json_decode(file_get_contents(__DIR__.'/../../nativephp.json'), true);

    expect(ManifestCheck::problem($manifest, 'macos'))->toBeNull();
})->skip(! class_exists(ManifestCheck::class), 'This version of the desktop package does not check manifests.');
