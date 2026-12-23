<?php

use NativePHP\Node\NodeServiceProvider;

it('chooses Node 26 unless the app says otherwise', function () {
    expect(config('native.node.version'))->toBe(26);
});

it('publishes its config to config/native/node.php, with the comment as written', function () {
    $published = NodeServiceProvider::pathsToPublish(NodeServiceProvider::class, 'native-node-config');

    expect(array_values($published))->toBe([config_path('native/node.php')])
        ->and(file_get_contents(array_key_first($published)))->toContain(implode("\n", [
            '    | Here you may choose the Node LTS line that is bundled with your app.',
            '    | Any LTS line which Node itself still supports may be chosen here.',
            '    | The node:download command lists the lines if you pick another.',
        ]));
});
