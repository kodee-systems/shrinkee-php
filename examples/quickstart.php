<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

$result = $client->optimize('photo.jpg', format: 'webp');
file_put_contents('photo.webp', $result->data);

printf("photo.jpg %d bytes -> photo.webp %d bytes\n", filesize('photo.jpg'), strlen($result->data));
