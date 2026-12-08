<?php

declare(strict_types=1);

namespace Rimba\Who\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Rimba\People\Models\Staff;
use Rimba\Who\Models\AuthenticationAttempt;
use Rimba\Who\Models\FaceProfile;
use Rimba\Who\Support\FaceMatchResult;

final class StaffFaceVerificationService
{
    /**
     * Compare a live browser-generated face descriptor with the selected
     * staff member's encrypted registered descriptor.
     *
     * The registered descriptor never leaves the server.
     *
     * @param array{
     *     descriptor?: array<int, int|float|string>,
     *     captured_at?: string
     * } $capture
     */
    public function verify(
        Authenticatable $actor,
        Staff $staff,
        array $capture,
        Request $request,
    ): FaceMatchResult {
        Gate::forUser($actor)->authorize(
            'verify-staff-face',
            $staff,
        );

        $dimensions = (int) config(
            'bites.auth.security.face_descriptor_dimensions',
            128,
        );

        $threshold = (float) config(
            'bites.auth.security.face_match_threshold',
            0.50,
        );

        $liveDescriptor = $this->validateDescriptor(
            descriptor: $capture['descriptor'] ?? null,
            dimensions: $dimensions,
            message: 'Capture a valid live face before verifying.',
        );

        $profile = FaceProfile::query()
            ->whereMorphedTo('profileable', $staff)
            ->first();

        if (! $profile) {
            $staff->loadMissing('user');

            if ($staff->user) {
                $profile = FaceProfile::query()
                    ->whereMorphedTo('profileable', $staff->user)
                    ->first();
            }
        }

        $registeredDescriptor = $this->validateDescriptor(
            descriptor: $profile?->face_descriptor,
            dimensions: $dimensions,
            message: 'The selected staff member does not have a valid registered face descriptor.',
        );

        $rateLimitKey = $this->rateLimitKey(
            actor: $actor,
            staff: $staff,
            ipAddress: $request->ip(),
        );

        $maxAttempts = (int) config(
            'bites.auth.security.face_verification_max_attempts',
            5,
        );

        $decaySeconds = (int) config(
            'bites.auth.security.face_verification_decay_seconds',
            60,
        );

        if (RateLimiter::tooManyAttempts($rateLimitKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);

            throw ValidationException::withMessages([
                'live_capture' => "Too many failed verification attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $distance = $this->euclideanDistance(
            $registeredDescriptor,
            $liveDescriptor,
        );

        $matched = $distance <= $threshold;

        $result = new FaceMatchResult(
            matched: $matched,
            distance: $distance,
            threshold: $threshold,
        );

        if ($matched) {
            RateLimiter::clear($rateLimitKey);
        } else {
            RateLimiter::hit($rateLimitKey, $decaySeconds);
        }

        $this->recordAttempt(
            actor: $actor,
            staff: $staff,
            result: $result,
            request: $request,
        );

        return $result;
    }

    /**
     * @return array<int, float>
     */
    private function validateDescriptor(
        mixed $descriptor,
        int $dimensions,
        string $message,
    ): array {
        $validator = Validator::make(
            ['descriptor' => $descriptor],
            [
                'descriptor' => [
                    'required',
                    'array',
                    "size:{$dimensions}",
                ],
                'descriptor.*' => [
                    'required',
                    'numeric',
                    'between:-2,2',
                ],
            ],
        );

        if ($validator->fails()) {
            throw ValidationException::withMessages([
                'live_capture' => $message,
            ]);
        }

        $values = array_map(
            static fn (mixed $value): float => (float) $value,
            array_values($descriptor),
        );

        foreach ($values as $value) {
            if (! is_finite($value)) {
                throw ValidationException::withMessages([
                    'live_capture' => $message,
                ]);
            }
        }

        return $values;
    }

    /**
     * @param  array<int, float>  $registered
     * @param  array<int, float>  $live
     */
    private function euclideanDistance(
        array $registered,
        array $live,
    ): float {
        $sum = 0.0;

        foreach ($registered as $index => $registeredValue) {
            $difference = $registeredValue - $live[$index];
            $sum += $difference * $difference;
        }

        return sqrt($sum);
    }

    private function rateLimitKey(
        Authenticatable $actor,
        Staff $staff,
        ?string $ipAddress,
    ): string {
        return 'staff-face-verification:'.hash(
            'sha256',
            implode('|', [
                (string) $actor->getAuthIdentifier(),
                (string) $staff->getKey(),
                (string) $ipAddress,
            ]),
        );
    }

    private function recordAttempt(
        Authenticatable $actor,
        Staff $staff,
        FaceMatchResult $result,
        Request $request,
    ): void {
        AuthenticationAttempt::query()->create([
            // The person whose face was checked.
            'user_id' => $staff->user_id,

            // The logged-in person operating the verification.
            'actor_user_id' => $actor->getAuthIdentifier(),

            'provider' => 'face-api',
            'identifier' => (string) $staff->staff_no,
            'event' => 'staff_face_verification',
            'success' => $result->matched,

            'message' => $result->matched
                ? 'face_matched'
                : 'distance_above_threshold',

            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),

            'metadata' => [
                'staff_id' => $staff->getKey(),
                'distance' => round($result->distance, 6),
                'threshold' => $result->threshold,
            ],
        ]);
    }
}
