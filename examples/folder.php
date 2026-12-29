<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

$files = array_filter(glob('photos/*') ?: [], 'is_file');
is_dir('optimized') || mkdir('optimized');

foreach ($client->processMany($files, format: 'webp', quality: 80, concurrency: 8) as $item) {
    if ($item->ok()) {
        $name = pathinfo($item->id, PATHINFO_FILENAME);
        file_put_contents("optimized/$name.webp", $item->result->data);
    } else {
        fwrite(STDERR, "{$item->id}: {$item->error->errorCode} {$item->error->getMessage()}\n");
    }
}
