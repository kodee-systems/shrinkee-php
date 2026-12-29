<?php

declare(strict_types=1);

namespace Shrinkee\Internal;

use Shrinkee\ImageResult;
use Shrinkee\ShrinkeeApiException;

/**
 * What came back from one attempt: a response, or a network failure.
 *
 * @internal
 */
final class Answer
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        private readonly array $headers,
        private readonly string $body,
        private readonly ?string $failure,
    ) {
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    /** The body of a 200 answer. Anything else is thrown. */
    public function body(): string
    {
        if ($this->failure !== null) {
            throw new ShrinkeeApiException($this->failure, 'NETWORK_ERROR', 0);
        }
        if ($this->status !== 200) {
            throw $this->error();
        }

        return $this->body;
    }

    public function image(): ImageResult
    {
        $body = $this->body();
        $type = trim(explode(';', $this->header('content-type') ?? '', 2)[0]);

        return new ImageResult(
            $body,
            $type !== '' ? $type : 'application/octet-stream',
            $this->header('x-request-id'),
            strtolower(trim($this->header('x-shrinkee-result') ?? '')) === 'original-kept',
        );
    }

    private function error(): ShrinkeeApiException
    {
        $payload = json_decode($this->body, true);
        $error = is_array($payload) && is_array($payload['error'] ?? null) ? $payload['error'] : [];
        $details = [];
        foreach (is_array($error['details'] ?? null) ? $error['details'] : [] as $name => $value) {
            $details[(string) $name] = $value;
        }

        return new ShrinkeeApiException(
            is_string($error['message'] ?? null) ? $error['message'] : $this->description(),
            is_string($error['code'] ?? null) ? $error['code'] : 'HTTP_ERROR',
            $this->status,
            $details,
            Retry::seconds($this->header('retry-after')),
            $this->header('x-request-id'),
        );
    }

    /** For an answer that is not the API's own JSON, such as a firewall page: its first words. */
    private function description(): string
    {
        $text = preg_replace('/<[^>]*>/', ' ', substr($this->body, 0, 2000)) ?? '';
        $words = substr(trim(preg_replace('/\s+/', ' ', $text) ?? ''), 0, 120);

        return $words === '' ? 'HTTP ' . $this->status : 'HTTP ' . $this->status . ': ' . $words;
    }
}
