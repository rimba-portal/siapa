<?php

declare(strict_types=1);

namespace Rimba\Who\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use JsonException;
use Rimba\People\Builders\StaffNumberFallbackQuery;
use Rimba\People\Models\Staff;
use Rimba\Who\Models\FaceProfile;
use Rimba\Who\Services\FaceDescriptorGenerator;
use Rimba\Who\Services\StaffPhotoService;
use RuntimeException;

#[Description('Generate missing staff face profiles from staff photos')]
#[Signature('who:generate-staff-face-profiles {--staff= : Generate for one staff number}')]
final class GenerateStaffFaceProfilesCommand extends Command
{
    public function handle(StaffPhotoService $photos, FaceDescriptorGenerator $generator): int
    {
        $staffNumber = $this->option('staff');
        if ($staffNumber !== null && (! is_string($staffNumber) || trim($staffNumber) === '')) {
            $this->error('Provide a non-empty staff number.');

            return self::FAILURE;
        }

        try {
            $generator->assertReady();
        } catch (RuntimeException $runtimeException) {
            $this->error($runtimeException->getMessage());

            return self::FAILURE;
        }

        $created = 0;
        $skipped = 0;
        $failed = 0;
        $seen = 0;

        Staff::query()
            ->with('personAttributes')
            ->when($staffNumber !== null, fn ($query) => $query->where('staff_no', $staffNumber))
            ->chunkById(100, function ($staffMembers) use ($photos, $generator, &$created, &$skipped, &$failed, &$seen): void {
                foreach ($staffMembers as $staff) {
                    $seen++;

                    if (FaceProfile::query()->whereMorphedTo('profileable', $staff)->exists()) {
                        $skipped++;

                        continue;
                    }

                    $number = StaffNumberFallbackQuery::forRecord($staff);
                    if ($number === null || $number === '') {
                        $this->error("Staff ID {$staff->getKey()}: no photo number.");
                        $failed++;

                        continue;
                    }

                    try {
                        $response = $photos->get($number);
                        if (! $response->ok()) {
                            throw new RuntimeException("Photo request returned HTTP {$response->status()}.");
                        }

                        $descriptor = $generator->generate($response->body());
                        $profile = FaceProfile::query()->firstOrCreate(
                            [
                                'profileable_type' => $staff->getMorphClass(),
                                'profileable_id' => $staff->getKey(),
                            ],
                            [
                                'image_url' => route('staff.pic', ['filename' => $number]),
                                'face_descriptor' => $descriptor,
                            ],
                        );

                        if ($profile->wasRecentlyCreated) {
                            $created++;
                        } else {
                            $skipped++;
                        }
                    } catch (ConnectionException|JsonException|RuntimeException $exception) {
                        $this->error("Staff ID {$staff->getKey()}: {$exception->getMessage()}");
                        $failed++;
                    }
                }
            });

        if ($seen === 0 && $staffNumber !== null) {
            $this->error('No staff member found with that staff number.');

            return self::FAILURE;
        }

        $this->info("Created: {$created}; skipped: {$skipped}; failed: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
