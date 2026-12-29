<?php

declare(strict_types=1);

namespace Shrinkee\Internal;

/**
 * One file of a `processMany` run, from the first attempt to the last.
 *
 * @internal
 */
final class ManyJob
{
    public int $attempt = 0;
    public float $readyAt = 0.0;
    public ?Request $request = null;

    public function __construct(
        public readonly string $id,
        public readonly Upload $upload,
        public readonly string $key,
    ) {
    }
}
