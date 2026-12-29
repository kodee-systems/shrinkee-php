![Shrinkee](https://shrinkee.com/brand/readme-header-1280x320.png)

# Shrinkee PHP SDK

[![Packagist](https://img.shields.io/packagist/v/shrinkee/shrinkee-php)](https://packagist.org/packages/shrinkee/shrinkee-php) [![CI](https://github.com/kodee-systems/shrinkee-php/actions/workflows/ci.yml/badge.svg)](https://github.com/kodee-systems/shrinkee-php/actions/workflows/ci.yml) [![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4)](https://www.php.net) [![License: MIT](https://img.shields.io/badge/license-MIT-blue)](https://github.com/kodee-systems/shrinkee-php/blob/main/LICENSE)

Use the [Shrinkee](https://shrinkee.com) API from PHP to compress, convert, and resize images. Send JPEG, PNG, WebP, AVIF, JPEG XL, HEIC, TIFF, or GIF. Get back an optimized JPEG, PNG, WebP, AVIF, or JPEG XL. Processing runs on Shrinkee's servers, so you don't have to run or scale it yourself.

- **No image libraries to install.** HEIC, AVIF, and JPEG XL work without native codecs on your machine.
- **No gain, no charge.** When the format and the dimensions stay the same and the image can't get smaller, you get the original back and it isn't billed.
- **Safe retries.** Server-busy responses and network errors are retried automatically, and the same job isn't billed twice.
- **Whole folders.** `processMany` processes up to 16 images at a time and yields each result as soon as it's ready.
- **No other packages.** It needs PHP and its curl extension.

PHP 8.3 or newer with the curl extension.

## Quickstart

1. Create a key at [shrinkee.com/dashboard/api](https://shrinkee.com/dashboard/api). The key must belong to a workspace with an active API plan (see [Pricing](#pricing)).
2. Set the environment variable `SHRINKEE_API_KEY`: `export SHRINKEE_API_KEY="..."` on macOS and Linux, `$env:SHRINKEE_API_KEY = "..."` in PowerShell.
3. Install the package and put a `photo.jpg` in the project folder.

```bash
composer require shrinkee/shrinkee-php
```

Save this as `quickstart.php` and run it with `php quickstart.php`:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Shrinkee\ShrinkeeClient;

$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '');

$result = $client->optimize('photo.jpg', format: 'webp');
file_put_contents('photo.webp', $result->data);

printf("photo.jpg %d bytes -> photo.webp %d bytes\n", filesize('photo.jpg'), strlen($result->data));
```

It writes `photo.webp` and prints both sizes.

## Common tasks

These snippets use the `$client` from the quickstart. Imports are omitted for brevity. Complete programs are in [`examples/`](https://github.com/kodee-systems/shrinkee-php/tree/main/examples).

### Convert HEIC photos to JPEG

Convert iPhone photos to JPEG for wider compatibility.

```php
$result = $client->optimize('IMG_0042.heic', format: 'jpeg', quality: 80);
file_put_contents('IMG_0042.jpg', $result->data);
```

### Make WebP and AVIF

Create both formats from the same image.

```php
foreach (['webp', 'avif'] as $format) {
    $result = $client->optimize('photo.jpg', format: $format);
    file_put_contents("photo.$format", $result->data);
}
```

### Make a thumbnail

The image fits inside the box and keeps its proportions. Nothing is cropped or enlarged.

```php
$result = $client->resize('photo.jpg', width: 400, height: 400, format: 'webp');
file_put_contents('thumb.webp', $result->data);
```

### Make sizes for `srcset`

If you set only the width, the height is calculated to keep the proportions. Each size is billed as one image.

```php
foreach ([400, 800, 1600] as $width) {
    $result = $client->resize('photo.jpg', width: $width, format: 'webp');
    file_put_contents("photo-$width.webp", $result->data);
}
```

### Shrink without changing the format

Omit `format` to keep the format of a JPEG, PNG, WebP, AVIF, or JPEG XL. HEIC, TIFF, and GIF become JPEG.

```php
$result = $client->optimize('logo.png');
if ($result->originalKept) {
    echo "Already as small as it gets, not billed\n";
} else {
    file_put_contents('logo.png', $result->data);
}
```

### Work with bytes instead of files

Use this when the image is already in memory, for example after an upload or a download from object storage.

```php
use Shrinkee\Bytes;

$data = file_get_contents('photo.jpg'); // or pass an open stream: fopen('photo.jpg', 'rb')
$result = $client->optimize(new Bytes((string) $data), format: 'webp');

echo strlen($result->data), ' ', $result->contentType, PHP_EOL; // the bytes are in $result->data
```

### Process a whole folder

A failed image doesn't stop the others. Only a 401, 402, or 403, or `DAILY_CAP_REACHED` stops the run.

```php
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
```

Files that differ only in the extension get the same output name here, so add something to the name if your folder has such pairs.

### Optimize uploads

A handler for Laravel. It returns 413 or 422 when the API rejects the image and 502 for any other error, and logs the details on the server.

In a new project: `composer create-project laravel/laravel app && cd app && composer require shrinkee/shrinkee-php`

```php
Route::post('/upload', function (Request $request) {
    $request->validate(['image' => 'required|file|max:51200']);
    $client = new ShrinkeeClient(config('services.shrinkee.key'));

    try {
        $result = $client->optimize($request->file('image')->getRealPath(), format: 'webp');
    } catch (ShrinkeeApiException $error) {
        report($error);
        $status = in_array($error->status, [413, 422], true) ? $error->status : 502;

        return response()->json(['error' => 'The image could not be processed'], $status);
    }

    return response($result->data)->header('Content-Type', $result->contentType);
});
```

The handler reads the key from `config/services.php`: `'shrinkee' => ['key' => env('SHRINKEE_API_KEY')]`. PHP has upload limits of its own. Set `upload_max_filesize` to `50M` and `post_max_size` a little higher in `php.ini`.

This is a minimal example. Anyone who can reach the endpoint can use up your API budget. Before you make it public, require a sign-in or add rate limiting. Each image is held in memory while it is processed, so also limit how many uploads run at once.

### Handle errors

The SDK throws API errors as `ShrinkeeApiException`.

```php
use Shrinkee\ShrinkeeApiException;

try {
    $client->optimize('photo.jpg', format: 'webp');
} catch (ShrinkeeApiException $error) {
    if ($error->status === 402) {
        echo "Check the API plan and the card: https://shrinkee.com/dashboard/billing\n";
    } else {
        echo "{$error->status} {$error->errorCode}: {$error->getMessage()} (request {$error->requestId})\n";
    }
}
```

### Set a time limit or cancel

The default timeout for one attempt is 60 seconds. Use this instead of the client above.

```php
$client = new ShrinkeeClient(getenv('SHRINKEE_API_KEY') ?: '', timeout: 20); // seconds, one attempt
```

Leaving the `processMany` loop with `break` ends the run: no further image is sent. The transfers move only while the loop asks for the next result, so work inside the loop that takes longer than the time limit can end a running one as a network error. It is retried with the same key.

## API

### Client

To set your own values, create the client like this instead of the client above.

```php
$client = new ShrinkeeClient(
    getenv('SHRINKEE_API_KEY') ?: '',
    timeout: 60, // seconds for one attempt
    maxRetries: 2, // extra attempts; without it processMany uses 5
);
```

### Methods

| Method | Returns | What it does |
| --- | --- | --- |
| `optimize($file, ...options)` | `ImageResult` | Compress an image, or convert it to another format |
| `process($file, ...options)` | `ImageResult` | The same as `optimize` |
| `resize($file, ...options)` | `ImageResult` | Resize an image, and optionally convert it |
| `processMany($files, operation: 'optimize', concurrency: 4, ...options)` | `Generator` of `ManyResult` | Process many images, one request each. Results arrive in the order they finish |
| `whoami()` | `Whoami` | Show which workspace the key belongs to. A quick way to test a key |

`$file` is a path, `new Bytes($data)`, or an open stream. Options are named arguments.

### Options

| Option | Used by | Meaning |
| --- | --- | --- |
| `format` | all | `webp`, `avif`, `jpeg`, `png`, or `jxl`. Default: the input format; HEIC, TIFF, and GIF become JPEG |
| `quality` | all | 1 to 100, default 75. PNG is lossless and ignores it. JPEG XL is lossless at 100 |
| `maxWidth`, `maxHeight` | `optimize` | Maximum width and height in pixels. An image already within both limits isn't resized |
| `width`, `height` | `resize` | Target size in pixels. At least one is required |
| `resizeMode` | `resize` | `fit` (default) keeps the image inside the box. `cover` fills the box, so one side can be longer than requested |
| `idempotencyKey` | single calls | Your own key for this job, 8 to 128 characters. Default: a new key for each call |

`contain` and `inside` do the same as `fit`; `outside` does the same as `cover`. No mode crops the image.

### Result

| Field | Type | Meaning |
| --- | --- | --- |
| `data` | `string` | The image |
| `contentType` | `string` | For example `image/webp` |
| `originalKept` | `bool` | `true` when the original came back and was not billed |
| `requestId` | `?string` | Include it when you contact support |

Each `ManyResult` has `id`, `ok()`, `result` and `error`.

### Errors

`ShrinkeeApiException` has `status`, `errorCode`, `getMessage()`, `details`, `retryAfter`, and `requestId`. The most common errors:

| Status | Code | Why | What to do |
| --- | --- | --- | --- |
| 401 | `E_AUTH_INVALID_API_KEY`, `MISSING_API_KEY` | The key is wrong, revoked, or empty | Check `SHRINKEE_API_KEY` |
| 402 | `API_SUBSCRIPTION_REQUIRED` | The workspace has no API plan | [Start one](https://shrinkee.com/dashboard/api) |
| 402 | `PAYMENT_METHOD_REQUIRED` | There is no card on file | [Add one](https://shrinkee.com/dashboard/billing) |
| 409 | `IDEMPOTENCY_KEY_REUSED` | You already used this key for a different file or different options | Use a new key |
| 413 | `HTTP_LIMIT_EXCEEDED` | The file or its dimensions are too large | See [Limits](#limits) |
| 422 | `HTTP_DECODE_FAILED`, `HTTP_INVALID_IMAGE` | The file isn't an image we can read | Check the file |
| 429 | `SERVER_BUSY`, `MINUTE_CAP_REACHED`, `HOURLY_CAP_REACHED` | The service is busy, or the workspace reached its limit per minute or hour | Retried for you |
| 429 | `DAILY_CAP_REACHED` | The workspace reached its daily image limit | Try again after midnight UTC |
| 503 | `TIME_LIMIT`, `HTTP_INTERNAL` | Processing took too long, or the service had a problem | Retried for you |
| 0 | `NETWORK_ERROR` | No response arrived, or the time limit was reached | Retried for you |
| — | `ABORTED_AFTER_FATAL` | `processMany` stopped before it started this file, because an earlier error affects every file | Fix that error, then process this file again |

All codes: [error reference](https://shrinkee.com/docs/errors).

## Retries and billing

- HTTP 429, HTTP 503, and network errors are retried: up to 2 more times for a single call, and up to 5 more times per file in `processMany`. If the API sends `Retry-After`, the SDK waits that long. `whoami` is never retried.
- Every call has an `Idempotency-Key`, and its retries reuse it. That's why the same job isn't billed twice.
- The API remembers an `Idempotency-Key` for 7 days. Within that time, repeating a call with the same key, file, and options counts as the same job and isn't billed again. Reusing the key with a different file or different options returns 409.
- Set your own key if your program might repeat the whole job, for example after a restart:

```php
$client->optimize('photo.jpg', format: 'webp', idempotencyKey: 'product-1042-main');
```

- You pay only when an image gets smaller, is converted, or is resized. Failed images and returned originals are free.
- `processMany` doesn't start new files after a 401, 402, or 403, or `DAILY_CAP_REACHED`. The remaining files come back with the code `ABORTED_AFTER_FATAL` and aren't billed.

## Limits

| Limit | Value |
| --- | --- |
| File | 50 MiB |
| Dimensions | 33,554,432 pixels in total (about 5800 × 5800), 16,384 pixels per side |
| Processing time | 30 seconds per image |
| `processMany` concurrency | 1 to 16, default 4 |
| Images per workspace | 10,000 per minute, 100,000 per hour, 1,000,000 per day |

iPhone photos of 12 or 24 megapixels fit. A 48-megapixel photo is too large and isn't billed. For a GIF, only the first frame is used. See all [limits](https://shrinkee.com/docs/api/limits).

## Pricing

From 2.95 USD per 1,000 images (graduated), and at least 5 USD per billing period. A payment card is required. Details on [shrinkee.com/pricing](https://shrinkee.com/pricing).

## Help

- **Documentation:** [PHP](https://shrinkee.com/docs/sdk/php), [API reference](https://shrinkee.com/docs/api), [changelog](https://github.com/kodee-systems/shrinkee-php/blob/main/CHANGELOG.md)
- **Bugs in this SDK:** [open an issue](https://github.com/kodee-systems/shrinkee-php/issues) and include the request ID. Never post your API key.
- **Account and billing:** [support@shrinkee.com](mailto:support@shrinkee.com)
- **Security problems:** follow [SECURITY.md](https://github.com/kodee-systems/shrinkee-php/blob/main/SECURITY.md). Don't report them in a public issue.
- **Contributing:** see [CONTRIBUTING.md](https://github.com/kodee-systems/shrinkee-php/blob/main/CONTRIBUTING.md)

## License

[MIT](https://github.com/kodee-systems/shrinkee-php/blob/main/LICENSE). Shrinkee is developed by [Kodee](https://www.kodeedev.com).
