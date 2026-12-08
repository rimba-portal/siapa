<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Rimba\Who\Services\StaffPhotoService;

Route::get('/pic/{filename}', function (string $filename, StaffPhotoService $photos) {
    $response = $photos->get($filename);
    if (! $response->ok()) {
        abort(404);
    }

    return response(
        $response->body()
    )->header(
        'Content-Type',
        'image/jpeg'
    );
})->name('staff.pic');
