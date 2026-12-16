<?php

namespace NativePHP\Node;

use InvalidArgumentException;

/**
 * The rules node() keeps for its script, as php() does for its own:
 * the script comes first, never an option of Node's, and it is a
 * file inside the app once each link in its path is followed.
 */
final class Script
{
    /**
     * A mistake in the call itself throws, as it does for php().
     *
     * @param  list<string>  $cmd
     */
    public static function ensureCommand(array $cmd, string $alias): void
    {
        if ($cmd === [] || $cmd[0] === '') {
            throw new InvalidArgumentException('ChildProcess::node() needs a script, got an empty command.');
        }

        if (str_starts_with($cmd[0], '-')) {
            throw new InvalidArgumentException(
                "ChildProcess::node() needs a script as the first element, got '{$cmd[0]}'. "
                .'Node options cannot be the command. Pass them in NODE_OPTIONS through env.'
            );
        }

        if ($alias === '') {
            throw new InvalidArgumentException('ChildProcess::node() needs an alias, got an empty one.');
        }
    }

    /**
     * The script as the real file, resolved against the app's
     * root, or the reason it is refused, in the same words
     * the shell uses when it refuses a script of php().
     *
     * @return array{0: string|null, 1: string|null}
     */
    public static function resolve(string $script, string $root): array
    {
        $root = realpath($root);

        if ($root === false) {
            return [null, 'The app has no folder to run scripts from.'];
        }

        $absolute = str_starts_with($script, '/') ? $script : $root.'/'.$script;
        $resolved = realpath($absolute);

        if ($resolved === false) {
            return [null, "Script not found: {$absolute}"];
        }

        if (! str_starts_with($resolved, $root.'/')) {
            return [null, "Script is outside the app: {$resolved}"];
        }

        if (! is_file($resolved)) {
            return [null, "Script is not a file: {$resolved}"];
        }

        return [$resolved, null];
    }
}
