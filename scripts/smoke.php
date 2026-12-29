<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

// Needs a real key and spends one image: SHRINKEE_API_KEY=... php scripts/smoke.php
$apiKey = getenv('SHRINKEE_API_KEY');
if ($apiKey === false || $apiKey === '') {
    fwrite(STDERR, "Set SHRINKEE_API_KEY first.\n");
    exit(1);
}
$client = new ShrinkeeClient($apiKey);
$result = $client->optimize(__DIR__ . '/../fixtures/sample-400x300.png', format: 'webp');
printf("%s %d bytes, request %s\n", $result->contentType, strlen($result->data), $result->requestId ?? 'none');
