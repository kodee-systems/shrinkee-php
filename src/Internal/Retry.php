<?php

declare(strict_types=1);

namespace Shrinkee\Internal;

use Shrinkee\ShrinkeeApiException;

/**
 * When an attempt is made again, and how long the client waits first.
 *
 * @internal
 */
final class Retry
{
    public static function isTransient(ShrinkeeApiException $error): bool
    {
        if ($error->errorCode === 'NETWORK_ERROR') {
            return true;
        }

        // The daily cap lifts at the next UTC day: waiting for it inside a call is pointless.
        return ($error->status === 429 || $error->status === 503) && $error->errorCode !== 'DAILY_CAP_REACHED';
    }

    /** Seconds before the attempt that follows number `$attempt`, counted from 0. */
    public static function delay(ShrinkeeApiException $error, int $attempt): float
    {
        return $error->retryAfter ?? 0.2 * (2 ** $attempt);
    }

    public static function sleep(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) round($seconds * 1_000_000));
        }
    }

    /** A `Retry-After` header as seconds from now, whether it holds a number of seconds or an HTTP date. */
    public static function seconds(?string $header): ?float
    {
        $header = trim($header ?? '');
        if (preg_match('/^[0-9]{1,9}$/', $header) === 1) {
            return (float) $header;
        }
        $date = \DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', $header, new \DateTimeZone('UTC'));

        return $date === false ? null : max(0.0, (float) ($date->getTimestamp() - time()));
    }
}
