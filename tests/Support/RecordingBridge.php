<?php

namespace NativePHP\Node\Tests\Support;

use SuperNative\Desktop\Internal\Bridge\BridgeClient;

/** A bridge that keeps each call to the shell, and answers with nothing. */
class RecordingBridge extends BridgeClient
{
    /** @var list<array{0: string, 1: array<string, mixed>}> */
    public array $posts = [];

    public function post(string $endpoint, array $data = []): array
    {
        $this->posts[] = [$endpoint, $data];

        return [];
    }

    public function get(string $endpoint, array $data = []): array
    {
        return [];
    }

    public function ensureSupported(string $verb, string $endpoint): void {}
}
