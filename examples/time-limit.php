<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '', timeout: 20); // seconds, one attempt

$result = $client->optimize('photo.jpg', format: 'webp');
file_put_contents('photo.webp', $result->data);
