<?php

declare(strict_types=1);

namespace Shrinkee\Internal;

use Shrinkee\Bytes;
use Shrinkee\Limits;
use Shrinkee\ShrinkeeApiException;

/**
 * The bytes and the file name of one image, read before the first attempt.
 *
 * @internal
 */
final class Upload
{
    private function __construct(
        public readonly string $data,
        public readonly string $filename,
    ) {
    }

    /**
     * @param int|null $maxBytes A larger file is refused before it is loaded into memory
     */
    public static function read(mixed $file, ?int $maxBytes = null): self
    {
        [$data, $filename] = match (true) {
            $file instanceof Bytes => [$file->data, $file->filename],
            is_string($file) => self::fromPath($file, $maxBytes),
            is_resource($file) && get_resource_type($file) === 'stream' => self::fromStream($file, $maxBytes),
            default => throw self::invalid('file must be a path (string), a Shrinkee\\Bytes, or a readable stream'),
        };
        self::assertSize(strlen($data), $maxBytes);
        if ($data === '') {
            throw self::invalid('the file is empty');
        }

        return new self($data, $filename !== '' ? $filename : 'image');
    }

    /** @return array{string, string} */
    private static function fromPath(string $path, ?int $maxBytes): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw self::invalid('File not found or not readable: ' . $path);
        }
        self::assertSize((int) filesize($path), $maxBytes);
        $data = file_get_contents($path);
        if ($data === false) {
            throw self::invalid('File could not be read: ' . $path);
        }

        return [$data, basename($path)];
    }

    /**
     * @param resource $stream
     * @return array{string, string}
     */
    private static function fromStream($stream, ?int $maxBytes): array
    {
        // One byte more than the limit shows that the stream is too large.
        $data = stream_get_contents($stream, $maxBytes === null ? null : $maxBytes + 1);
        if ($data === false) {
            throw self::invalid('Stream could not be read');
        }
        $uri = stream_get_meta_data($stream)['uri'] ?? '';

        return [$data, str_starts_with($uri, 'php:') ? '' : basename($uri)];
    }

    private static function assertSize(int $size, ?int $maxBytes): void
    {
        if ($maxBytes !== null && $size > $maxBytes) {
            throw new ShrinkeeApiException(
                'File exceeds 50 MiB',
                'HTTP_LIMIT_EXCEEDED',
                413,
                ['limit_bytes' => Limits::MAX_FILE_BYTES, 'size_bytes' => $size, 'local' => true],
            );
        }
    }

    private static function invalid(string $message): ShrinkeeApiException
    {
        return new ShrinkeeApiException($message, 'INVALID_REQUEST', 400);
    }
}
