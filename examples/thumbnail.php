<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

$result = $client->resize('photo.jpg', width: 400, height: 400, format: 'webp');
file_put_contents('thumb.webp', $result->data);
