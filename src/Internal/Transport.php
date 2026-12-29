<?php

declare(strict_types=1);

namespace Shrinkee\Internal;

use Shrinkee\ShrinkeeApiException;
use Shrinkee\ShrinkeeClient;

/**
 * Prepares the requests to the API, with the key.
 *
 * @internal
 */
final class Transport
{
    /** Wrapped, so that no dump or export of the client shows the key. */
    private readonly \SensitiveParameterValue $apiKey;

    public function __construct(
        #[\SensitiveParameter]
        string $apiKey,
        public readonly string $baseUrl,
        public readonly float $timeout,
    ) {
        $this->apiKey = new \SensitiveParameterValue($apiKey);
    }

    public function requireKey(): void
    {
        if ($this->apiKey() === '') {
            throw new ShrinkeeApiException('API key is required', 'MISSING_API_KEY', 401);
        }
    }

    public function get(string $path): Request
    {
        return $this->request($path, []);
    }

    public function post(Job $job, Upload $upload, string $idempotencyKey): Request
    {
        $request = $this->request($job->path, ['Idempotency-Key: ' . $idempotencyKey]);
        $file = new \CURLStringFile($upload->data, self::escaped($upload->filename), 'application/octet-stream');
        curl_setopt($request->handle, CURLOPT_POST, true);
        curl_setopt($request->handle, CURLOPT_POSTFIELDS, $job->fields + ['file' => $file]);

        return $request;
    }

    /** The caller's key after a length check, or a new UUID. */
    public static function idempotencyKey(?string $key): string
    {
        if ($key === null) {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
            $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

            return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
        }
        if (strlen($key) < 8 || strlen($key) > 128) {
            throw new ShrinkeeApiException(
                'Idempotency-Key must be 8–128 characters',
                'INVALID_IDEMPOTENCY_KEY',
                400,
            );
        }

        return $key;
    }

    private function apiKey(): string
    {
        return $this->apiKey->getValue();
    }

    /** A line break would end the header of the file part. */
    private static function escaped(string $filename): string
    {
        return str_replace(["\r", "\n"], ['%0D', '%0A'], $filename);
    }

    /** @param list<string> $headers */
    private function request(string $path, array $headers): Request
    {
        $handle = curl_init($this->baseUrl . $path);
        if ($handle === false) {
            throw new ShrinkeeApiException('Network request failed', 'NETWORK_ERROR', 0);
        }
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey(),
                'User-Agent: shrinkee-php/' . ShrinkeeClient::VERSION,
                'Accept: */*',
                ...$headers,
            ],
            CURLOPT_TIMEOUT_MS => (int) round($this->timeout * 1000),
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        return new Request($handle);
    }
}
