<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

$result = $client->optimize('IMG_0042.heic', format: 'jpeg', quality: 80);
file_put_contents('IMG_0042.jpg', $result->data);
