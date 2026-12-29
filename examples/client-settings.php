<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(
    getenv('SHRINKEE_API_KEY') ?: '',
    timeout: 60, // seconds for one attempt
    maxRetries: 2, // extra attempts; without it processMany uses 5
);

echo $client->whoami()->workspaceName, PHP_EOL;
