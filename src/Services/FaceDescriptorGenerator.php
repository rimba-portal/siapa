<?php

declare(strict_types=1);

namespace Rimba\Who\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class FaceDescriptorGenerator
{
    public function assertReady(): void
    {
        $script = __DIR__.'/../../resources/scripts/extract-face-descriptor.cjs';
        $process = new Process([
            'node',
            '-e',
            "require(require('node:module').createRequire(process.argv[1]).resolve('@napi-rs/canvas'))",
            $script,
        ]);
        $process->setTimeout(30);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                'Face extraction dependency check failed. Install Node.js and run npm ci --prefix "'.dirname($script, 3).
                '". Node output: '.trim($process->getErrorOutput()),
            );
        }
    }

    /** @return array<int, float> */
    public function generate(string $image): array
    {
        $process = new Process([
            'node',
            __DIR__.'/../../resources/scripts/extract-face-descriptor.cjs',
            (string) config('bites.auth.security.face_min_detection_score', 0.80),
        ]);
        $process->setInput($image);
        $process->setTimeout(120);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('Face extraction failed: '.trim($process->getErrorOutput()));
        }

        $descriptor = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $dimensions = (int) config('bites.auth.security.face_descriptor_dimensions', 128);

        if (! is_array($descriptor) || count($descriptor) !== $dimensions || ! array_is_list($descriptor)) {
            throw new RuntimeException('Face extraction returned an invalid descriptor.');
        }

        foreach ($descriptor as $value) {
            if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value) || $value < -2 || $value > 2) {
                throw new RuntimeException('Face extraction returned an invalid descriptor.');
            }
        }

        return array_map(static fn (int|float $value): float => (float) $value, $descriptor);
    }
}
