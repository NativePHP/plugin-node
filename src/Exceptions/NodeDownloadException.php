<?php

namespace NativePHP\Node\Exceptions;

use RuntimeException;

/**
 * Thrown when Node cannot be downloaded or be unpacked, or when
 * the download does not match its checksum, before a program
 * that was not checked can replace the one that is there.
 */
class NodeDownloadException extends RuntimeException {}
