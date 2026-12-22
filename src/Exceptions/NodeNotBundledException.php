<?php

namespace NativePHP\Node\Exceptions;

use NativePHP\Node\NodeRuntime;
use RuntimeException;
use Throwable;

/**
 * Thrown by ChildProcess::node() when the app it runs in was built
 * without Node, which was not downloaded or isn't in the bundle
 * list, and also when it is run outside an app a build made.
 */
class NodeNotBundledException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(
            'ChildProcess::node() found no Node in a build of your app. Run "php artisan node:download", then list the program '
            .'under "bundle" in config/native/desktop.php, such as \''.NodeRuntime::FOLDER.'/arm64/node\' => \'bin/node\' '
            .'under \'macos-arm64\', and build your app again. Outside your app, such as in a test, use ChildProcess::fake().',
            previous: $previous,
        );
    }
}
