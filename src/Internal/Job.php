<?php

declare(strict_types=1);

namespace Shrinkee\Internal;

use Shrinkee\ShrinkeeApiException;

/**
 * The endpoint and the form fields of one image call, checked before anything is sent.
 *
 * @internal
 */
final class Job
{
    private const FORMATS = ['webp', 'avif', 'jpeg', 'png', 'jxl'];
    private const RESIZE_MODES = ['fit', 'cover', 'contain', 'inside', 'outside'];

    /** @param array<string, string> $fields */
    private function __construct(
        public readonly string $path,
        public readonly array $fields,
    ) {
    }

    public static function process(string $path, ?string $format, ?int $quality, ?int $maxWidth, ?int $maxHeight): self
    {
        self::assertFormat($format);
        self::assertQuality($quality);
        self::assertPositive($maxWidth, 'maxWidth');
        self::assertPositive($maxHeight, 'maxHeight');

        return self::of($path, [
            'format' => $format,
            'quality' => $quality,
            'max_width' => $maxWidth,
            'max_height' => $maxHeight,
        ]);
    }

    public static function resize(
        ?int $width,
        ?int $height,
        ?string $resizeMode,
        ?string $format,
        ?int $quality,
    ): self {
        if ($width === null && $height === null) {
            throw self::invalid('resize requires width or height');
        }
        self::assertPositive($width, 'width');
        self::assertPositive($height, 'height');
        if ($resizeMode !== null && !in_array($resizeMode, self::RESIZE_MODES, true)) {
            throw self::invalid('resizeMode must be fit, cover, contain, inside or outside');
        }
        self::assertFormat($format);
        self::assertQuality($quality);

        return self::of('/v1/resize', [
            'width' => $width,
            'height' => $height,
            'resize_mode' => $resizeMode,
            'format' => $format,
            'quality' => $quality,
        ]);
    }

    /** An option of the other operation is refused: the images would be billed without it. */
    public static function many(
        string $operation,
        ?string $format,
        ?int $quality,
        ?int $maxWidth,
        ?int $maxHeight,
        ?int $width,
        ?int $height,
        ?string $resizeMode,
    ): self {
        if ($operation === 'optimize') {
            if ($width !== null || $height !== null || $resizeMode !== null) {
                throw self::invalid('width, height and resizeMode belong to the operation resize');
            }

            return self::process('/v1/optimize', $format, $quality, $maxWidth, $maxHeight);
        }
        if ($operation !== 'resize') {
            throw new \InvalidArgumentException('operation must be optimize or resize');
        }
        if ($maxWidth !== null || $maxHeight !== null) {
            throw self::invalid('maxWidth and maxHeight belong to the operation optimize');
        }

        return self::resize($width, $height, $resizeMode, $format, $quality);
    }

    /** @param array<string, string|int|null> $values */
    private static function of(string $path, array $values): self
    {
        $fields = [];
        foreach ($values as $name => $value) {
            if ($value !== null) {
                $fields[$name] = (string) $value;
            }
        }

        return new self($path, $fields);
    }

    private static function assertFormat(?string $format): void
    {
        if ($format !== null && !in_array($format, self::FORMATS, true)) {
            throw self::invalid('format must be webp, avif, jpeg, png or jxl');
        }
    }

    private static function assertQuality(?int $quality): void
    {
        if ($quality !== null && ($quality < 1 || $quality > 100)) {
            throw self::invalid('quality must be an integer from 1 to 100');
        }
    }

    private static function assertPositive(?int $value, string $name): void
    {
        if ($value !== null && $value < 1) {
            throw self::invalid($name . ' must be a positive integer');
        }
    }

    private static function invalid(string $message): ShrinkeeApiException
    {
        return new ShrinkeeApiException($message, 'INVALID_REQUEST', 400);
    }
}
