<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

foreach (['webp', 'avif'] as $format) {
    $result = $client->optimize('photo.jpg', format: $format);
    file_put_contents("photo.$format", $result->data);
}
