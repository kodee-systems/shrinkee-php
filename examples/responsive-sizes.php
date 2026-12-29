<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

foreach ([400, 800, 1600] as $width) {
    $result = $client->resize('photo.jpg', width: $width, format: 'webp');
    file_put_contents("photo-$width.webp", $result->data);
}
