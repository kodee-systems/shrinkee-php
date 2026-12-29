<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

$client->optimize('photo.jpg', format: 'webp', idempotencyKey: 'product-1042-main');
