<?php

declare(strict_types=1);

namespace Shrinkee;

/** `GET /v1/whoami`. */
final class Whoami
{
    public function __construct(
        public readonly string $userId,
        public readonly string $apiKeyId,
        public readonly string $accountId,
        public readonly string $organization,
        public readonly string $workspaceId,
        public readonly string $workspaceName,
    ) {
    }
}
