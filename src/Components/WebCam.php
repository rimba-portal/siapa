<?php

declare(strict_types=1);

namespace Rimba\Who\Components;

use Closure;
use Filament\Forms\Components\Field;
use Illuminate\Support\Facades\Storage;

class WebCam extends Field
{
    protected string $view = 'bites::webcam';

    protected string|Closure|null $descriptorStatePath = null;

    public function descriptorStatePath(string|Closure $path): static
    {
        $this->descriptorStatePath = $path;

        return $this;
    }

    public function getDescriptorStatePath(): ?string
    {
        return $this->evaluate($this->descriptorStatePath);
    }

    public function getPhotoUrl(): ?string
    {
        $state = $this->getState();

        if (! is_string($state) || blank($state)) {
            return null;
        }

        if (str_starts_with($state, 'data:image/')) {
            return $state;
        }

        if (
            str_starts_with($state, 'http://')
            || str_starts_with($state, 'https://')
            || str_starts_with($state, '/')
        ) {
            return $state;
        }

        return Storage::disk('public')->url($state);
    }
}
