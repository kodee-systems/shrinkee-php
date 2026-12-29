<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

$result = $client->optimize('logo.png');
if ($result->originalKept) {
    echo "Already as small as it gets, not billed\n";
} else {
    file_put_contents('logo.png', $result->data);
}
