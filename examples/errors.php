<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;
use Shrinkee\ShrinkeeApiException;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

try {
    $client->optimize('photo.jpg', format: 'webp');
} catch (ShrinkeeApiException $error) {
    if ($error->status === 402) {
        echo "Check the API plan and the card: https://shrinkee.com/dashboard/billing\n";
    } else {
        echo "{$error->status} {$error->errorCode}: {$error->getMessage()} (request {$error->requestId})\n";
    }
}
