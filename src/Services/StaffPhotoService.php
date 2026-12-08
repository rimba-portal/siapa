<?php

declare(strict_types=1);

namespace Rimba\Who\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class StaffPhotoService
{
    public function get(string $filename): Response
    {
        return Http::get(sprintf('http://10.40.3.41:8080/%s.jpg', $filename));
    }
}
