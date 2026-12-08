<?php

declare(strict_types=1);

namespace Rimba\Who\Components;

use Closure;
use Filament\Forms\Components\Field;

final class FaceDescriptorCapture extends Field
{
    protected string $view =
        'bites::components.face-descriptor-capture';

    protected float|Closure|null $minimumDetectionScore = null;

    protected float|Closure|null $consistencyThreshold = null;

    public function minimumDetectionScore(
        float|Closure|null $score,
    ): static {
        $this->minimumDetectionScore = $score;

        return $this;
    }

    public function consistencyThreshold(
        float|Closure|null $threshold,
    ): static {
        $this->consistencyThreshold = $threshold;

        return $this;
    }

    public function getMinimumDetectionScore(): float
    {
        return (float) (
            $this->evaluate($this->minimumDetectionScore)
            ?? config(
                'bites.auth.security.face_min_detection_score',
                0.80,
            )
        );
    }

    public function getConsistencyThreshold(): float
    {
        return (float) (
            $this->evaluate($this->consistencyThreshold)
            ?? config(
                'bites.auth.security.face_capture_consistency_threshold',
                0.35,
            )
        );
    }

    public function getModelsUrl(): string
    {
        return asset('models');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->default(null);

        $this->rule(function (): Closure {
            return function (
                string $attribute,
                mixed $value,
                Closure $fail,
            ): void {
                $dimensions = (int) config(
                    'bites.auth.security.face_descriptor_dimensions',
                    128,
                );

                $descriptor = is_array($value)
                    ? ($value['descriptor'] ?? null)
                    : null;

                if (
                    ! is_array($descriptor)
                    || count($descriptor) !== $dimensions
                ) {
                    $fail('Capture a valid live face before verifying.');

                    return;
                }

                foreach ($descriptor as $item) {
                    if (
                        ! is_numeric($item)
                        || ! is_finite((float) $item)
                    ) {
                        $fail(
                            'The captured face descriptor is invalid. Scan again.',
                        );

                        return;
                    }
                }
            };
        });

        $this->dehydrateStateUsing(
            static function (mixed $state): ?array {
                if (
                    ! is_array($state)
                    || ! is_array($state['descriptor'] ?? null)
                ) {
                    return null;
                }

                return [
                    'descriptor' => array_map(
                        static fn (mixed $value): float => (float) $value,
                        array_values($state['descriptor']),
                    ),
                    'captured_at' => (string) ($state['captured_at'] ?? ''),
                ];
            },
        );
    }
}
