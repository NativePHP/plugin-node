<?php

namespace NativePHP\Node\Exceptions;

use Illuminate\Support\Arr;
use RuntimeException;

/**
 * Thrown by node:download when the app's config chooses a Node line
 * that this version of the plugin does not carry, with a message
 * that names the lines it does carry and where to choose one.
 */
class UnsupportedNodeVersionException extends RuntimeException
{
    /**
     * @param  list<int>  $lines
     */
    public static function forLine(mixed $chosen, string $pluginVersion, array $lines): self
    {
        $chosen = is_scalar($chosen) ? (string) $chosen : get_debug_type($chosen);
        $carried = Arr::join($lines, ', ', ' and ');

        return new self(
            "Node {$chosen} is not available in nativephp/plugin-node {$pluginVersion}, which carries Node {$carried}. "
            ."Set 'version' in config/native/node.php to one of those lines."
        );
    }
}
