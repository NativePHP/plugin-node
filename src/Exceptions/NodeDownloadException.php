<?php

namespace NativePHP\Node\Exceptions;

use RuntimeException;

/**
 * Thrown when Node cannot be downloaded or be unpacked, or when
 * the download does not match its checksum, stopping a build
 * before any file that was not checked can reach the app.
 */
class NodeDownloadException extends RuntimeException {}
