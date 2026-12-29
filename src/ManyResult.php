<?php

declare(strict_types=1);

namespace Shrinkee;

/** One file from `processMany`, in completion order. */
final class ManyResult
{
    public function __construct(
        public readonly string $id,
        public readonly ?ImageResult $result = null,
        public readonly ?ShrinkeeApiException $error = null,
    ) {
    }

    /**
     * @phpstan-assert-if-true !null $this->result
     * @phpstan-assert-if-false !null $this->error
     */
    public function ok(): bool
    {
        return $this->result !== null;
    }
}
