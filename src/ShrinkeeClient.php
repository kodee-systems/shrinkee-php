<?php

declare(strict_types=1);

namespace Shrinkee;

use Shrinkee\Internal\Job;
use Shrinkee\Internal\ManyRunner;
use Shrinkee\Internal\Retry;
use Shrinkee\Internal\Transport;
use Shrinkee\Internal\Upload;

/**
 * Client for https://api.shrinkee.com. One image per request; `processMany` runs many that way.
 *
 * A file is a path (a plain string), image bytes wrapped in {@see Bytes}, or a readable stream.
 *
 * `maxRetries` is the number of extra attempts after the first. When it is omitted, a single call retries
 * twice and `processMany` retries five times. Retries cover HTTP 429, HTTP 503 and network errors, and
 * reuse the same `Idempotency-Key`. A `Retry-After` value on 429 or 503 is the delay.
 *
 * The client keeps no state that changes between calls, so one instance can be shared.
 */
final class ShrinkeeClient
{
    public const VERSION = '1.0.0';
    public const DEFAULT_BASE_URL = 'https://api.shrinkee.com';

    private const RETRIES = 2;
    private const RETRIES_OF_MANY = 5;

    private readonly Transport $transport;
    private readonly int $maxRetries;
    private readonly int $manyRetries;

    /**
     * @param int|null $maxRetries Extra attempts after the first (default: 2 for one call, 5 for many)
     * @param float $timeout Seconds for one request, upload and download included
     */
    public function __construct(
        #[\SensitiveParameter]
        string $apiKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        ?int $maxRetries = null,
        float $timeout = 60.0,
    ) {
        if ($maxRetries !== null && $maxRetries < 0) {
            throw new \InvalidArgumentException('maxRetries must be an integer >= 0');
        }
        $this->maxRetries = $maxRetries ?? self::RETRIES;
        $this->manyRetries = $maxRetries ?? self::RETRIES_OF_MANY;
        $this->transport = new Transport(
            trim($apiKey),
            rtrim($baseUrl === '' ? self::DEFAULT_BASE_URL : $baseUrl, '/'),
            $timeout,
        );
    }

    /**
     * The key never shows up in dumps, logs or serialized copies.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->transport->baseUrl,
            'maxRetries' => $this->maxRetries,
            'timeout' => $this->transport->timeout,
        ];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new \LogicException('A ShrinkeeClient holds an API key and cannot be serialized.');
    }

    /**
     * Optimize or convert one image. `POST /v1/process`.
     *
     * @param string|Bytes|resource $file
     */
    public function process(
        mixed $file,
        ?string $format = null,
        ?int $quality = null,
        ?int $maxWidth = null,
        ?int $maxHeight = null,
        ?string $idempotencyKey = null,
    ): ImageResult {
        $job = Job::process('/v1/process', $format, $quality, $maxWidth, $maxHeight);

        return $this->send($job, $file, $idempotencyKey);
    }

    /**
     * Same as {@see process()} on `POST /v1/optimize`.
     *
     * @param string|Bytes|resource $file
     */
    public function optimize(
        mixed $file,
        ?string $format = null,
        ?int $quality = null,
        ?int $maxWidth = null,
        ?int $maxHeight = null,
        ?string $idempotencyKey = null,
    ): ImageResult {
        $job = Job::process('/v1/optimize', $format, $quality, $maxWidth, $maxHeight);

        return $this->send($job, $file, $idempotencyKey);
    }

    /**
     * Resize one image. `POST /v1/resize`. The image is never enlarged.
     *
     * @param string|Bytes|resource $file
     */
    public function resize(
        mixed $file,
        ?int $width = null,
        ?int $height = null,
        ?string $resizeMode = null,
        ?string $format = null,
        ?int $quality = null,
        ?string $idempotencyKey = null,
    ): ImageResult {
        $job = Job::resize($width, $height, $resizeMode, $format, $quality);

        return $this->send($job, $file, $idempotencyKey);
    }

    /** `GET /v1/whoami`. It is not retried. */
    public function whoami(): Whoami
    {
        $this->transport->requireKey();
        $answer = $this->transport->get('/v1/whoami')->send();
        $payload = json_decode($answer->body(), true);
        if (!is_array($payload)) {
            throw new ShrinkeeApiException(
                'whoami response was not JSON',
                'INVALID_RESPONSE',
                $answer->status,
                requestId: $answer->header('x-request-id'),
            );
        }
        $text = static fn (string $name): string => is_string($payload[$name] ?? null) ? $payload[$name] : '';
        $workspaceId = $text('workspaceId');

        return new Whoami(
            $text('userId'),
            $text('apiKeyId'),
            $text('accountId'),
            $text('organization'),
            $workspaceId,
            $text('workspaceName') !== '' ? $text('workspaceName') : $workspaceId,
        );
    }

    /**
     * Optimize or resize many images, one request per image, up to `concurrency` at a time.
     *
     * Inputs are read lazily: the next one is taken only when a slot is free. Results arrive in completion
     * order. A file larger than 50 MiB fails before any request. 401, 402, 403 and DAILY_CAP_REACHED stop
     * scheduling; the inputs that were not started come back as ABORTED_AFTER_FATAL. Stop early by leaving
     * the loop; running transfers are closed.
     *
     * Each input is a path, a {@see Bytes}, a stream, or `['id' => 'name', 'file' => <one of those>]`.
     *
     * @param iterable<mixed> $inputs
     * @param string $operation optimize or resize
     * @return \Generator<int, ManyResult>
     */
    public function processMany(
        iterable $inputs,
        string $operation = 'optimize',
        int $concurrency = Limits::DEFAULT_CONCURRENCY,
        ?string $format = null,
        ?int $quality = null,
        ?int $maxWidth = null,
        ?int $maxHeight = null,
        ?int $width = null,
        ?int $height = null,
        ?string $resizeMode = null,
    ): \Generator {
        if ($concurrency < 1 || $concurrency > Limits::MAX_CONCURRENCY) {
            throw new \InvalidArgumentException('concurrency must be an integer from 1 to 16');
        }
        $job = Job::many($operation, $format, $quality, $maxWidth, $maxHeight, $width, $height, $resizeMode);
        $this->transport->requireKey();

        // The arguments are checked at the call; the run itself starts with the first result that is asked for.
        return (new ManyRunner($this->transport, $job, $this->manyRetries, $concurrency))->run($inputs);
    }

    private function send(Job $job, mixed $file, ?string $idempotencyKey): ImageResult
    {
        $this->transport->requireKey();
        $key = Transport::idempotencyKey($idempotencyKey);
        $upload = Upload::read($file);
        for ($attempt = 0;; $attempt++) {
            try {
                return $this->transport->post($job, $upload, $key)->send()->image();
            } catch (ShrinkeeApiException $error) {
                if ($attempt >= $this->maxRetries || !Retry::isTransient($error)) {
                    throw $error;
                }
                Retry::sleep(Retry::delay($error, $attempt));
            }
        }
    }
}
