<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;
use Shrinkee\Bytes;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

$data = file_get_contents('photo.jpg'); // or pass an open stream: fopen('photo.jpg', 'rb')
$result = $client->optimize(new Bytes((string) $data), format: 'webp');

echo strlen($result->data), ' ', $result->contentType, PHP_EOL; // the bytes are in $result->data
