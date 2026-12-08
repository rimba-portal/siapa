<?php

declare(strict_types=1);

namespace Rimba\Who\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Unguarded]
#[Hidden(['face_descriptor'])]
class FaceProfile extends Model
{
    protected function casts(): array
    {
        return [
            'face_descriptor' => 'encrypted:array',
        ];
    }

    public function profileable(): MorphTo
    {
        return $this->morphTo();
    }
}
