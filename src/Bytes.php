<?php

declare(strict_types=1);

namespace Shrinkee;

/**
 * Image bytes held in memory. A plain string passed to the client is always a file path, so bytes go
 * through this wrapper and are never mistaken for a path.
 */
final class Bytes
{
    public function __construct(
        public readonly string $data,
        public readonly string $filename = 'image',
    ) {
    }

    /**
     * The size, not the bytes: dumping an input must not print the picture.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['data' => strlen($this->data) . ' bytes', 'filename' => $this->filename];
    }
}
