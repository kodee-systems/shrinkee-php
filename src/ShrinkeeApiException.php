<?php

declare(strict_types=1);

namespace Shrinkee;

/**
 * One failed call, or one file inside `processMany`.
 *
 * `errorCode`, the message and `details` come from the JSON error envelope. `status` is the HTTP status
 * (0 when the network failed). `retryAfter` is the `Retry-After` value in seconds, when the API sent one.
 */
final class ShrinkeeApiException extends \RuntimeException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status,
        public readonly array $details = [],
        public readonly ?float $retryAfter = null,
        public readonly ?string $requestId = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** Link to the page that explains this error, when the API sent one. */
    public function docsUrl(): ?string
    {
        $url = $this->details['docs_url'] ?? null;

        return is_string($url) ? $url : null;
    }
}
