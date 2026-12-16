<?php

namespace NativePHP\Node\Exceptions;

use Illuminate\Support\Arr;
use RuntimeException;

/**
 * Thrown by every build, native:run included, when the app chooses
 * a Node line this version of the plugin does not carry, so the
 * first run after a composer update shows it with a way out.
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
