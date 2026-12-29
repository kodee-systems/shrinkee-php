<?php

declare(strict_types=1);

namespace Shrinkee;

/** Image bytes from one successful call. */
final class ImageResult
{
    public function __construct(
        public readonly string $data,
        public readonly string $contentType,
        public readonly ?string $requestId = null,
        public readonly bool $originalKept = false,
    ) {
    }

    /**
     * The size, not the bytes: dumping a result must not print the picture.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'data' => strlen($this->data) . ' bytes',
            'contentType' => $this->contentType,
            'requestId' => $this->requestId,
            'originalKept' => $this->originalKept,
        ];
    }
}
