<?php

// Laravel: put it in routes/web.php.
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Shrinkee\ShrinkeeApiException;
use Shrinkee\ShrinkeeClient;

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
