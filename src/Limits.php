<?php

declare(strict_types=1);

namespace Shrinkee;

/** Caps shared with the API. */
final class Limits
{
    public const MAX_FILE_BYTES = 50 * 1024 * 1024;
    public const MAX_DIMENSION = 16384;
    public const DEFAULT_QUALITY = 75;
    public const DEFAULT_CONCURRENCY = 4;
    public const MAX_CONCURRENCY = 16;

    private function __construct()
    {
    }
}
