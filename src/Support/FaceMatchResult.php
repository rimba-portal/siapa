<?php

declare(strict_types=1);

namespace Rimba\Who\Support;

final readonly class FaceMatchResult
{
    public function __construct(
        public bool $matched,
        public float $distance,
        public float $threshold,
    ) {}

    public function distanceFormatted(): string
    {
        return number_format($this->distance, 4);
    }

    public function thresholdFormatted(): string
    {
        return number_format($this->threshold, 4);
    }
}
