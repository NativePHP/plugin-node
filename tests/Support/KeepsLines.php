<?php

namespace NativePHP\Node\Tests\Support;

use Closure;

/** Output middleware that passes each line on as it came. */
class KeepsLines
{
    public function handle(string $line, Closure $next): mixed
    {
        return $next($line);
    }
}
