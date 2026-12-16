<?php

namespace NativePHP\Node\Tests;

use NativePHP\Node\NodeServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use SuperNative\Core\CoreServiceProvider;
use SuperNative\Desktop\NativeServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            CoreServiceProvider::class,
            NativeServiceProvider::class,
            NodeServiceProvider::class,
        ];
    }
}
