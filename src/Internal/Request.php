<?php

declare(strict_types=1);

namespace Shrinkee\Internal;

/**
 * One prepared curl transfer, which collects the headers of its answer.
 *
 * @internal
 */
final class Request
{
    /** @var array<string, string> */
    private array $headers = [];

    public function __construct(public readonly \CurlHandle $handle)
    {
        curl_setopt($handle, CURLOPT_HEADERFUNCTION, function (\CurlHandle $handle, string $line): int {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $this->headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            }

            return strlen($line);
        });
    }

    /** Runs the transfer now and waits for it. */
    public function send(): Answer
    {
        $body = curl_exec($this->handle);

        return $this->answer(is_string($body) ? $body : '', curl_errno($this->handle));
    }

    /** The answer of a finished transfer. `$result` is its CURLE_* code. */
    public function answer(string $body, int $result): Answer
    {
        $failure = null;
        if ($result !== CURLE_OK) {
            $failure = curl_error($this->handle) ?: (curl_strerror($result) ?: 'Network request failed');
        }
        $status = (int) curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE);

        return new Answer($status, $this->headers, $body, $failure);
    }
}
