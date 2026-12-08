<?php

declare(strict_types=1);

namespace Rimba\Who\Filament\Actions;

use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Rimba\People\Models\Staff;
use Rimba\Who\Components\FaceDescriptorCapture;
use Rimba\Who\Services\StaffFaceVerificationService;
use Rimba\Who\Support\FaceMatchResult;

final class VerifyStaffFaceAction
{
    /**
     * The optional callback may request these parameters:
     *
     * - Staff $staff
     * - FaceMatchResult $result
     * - Action $action
     */
    public static function make(
        string $name = 'verifyStaffFace',
        ?Closure $onVerified = null,
    ): Action {
        return Action::make($name)
            ->label('Verify Staff Face')
            ->icon('heroicon-o-shield-check')
            ->color('primary')
            ->modalHeading('Staff Face Verification')
            ->modalDescription(
                'Select a staff member, capture the live face, and submit for secure server-side verification.',
            )
            ->modalSubmitActionLabel('Verify Staff')
            ->modalWidth(Width::Large)
            ->schema([
                Select::make('staff_id')
                    ->label('Select Staff')
                    ->placeholder('Search by staff number or name')
                    ->searchable()
                    ->native(false)
                    ->required()
                    ->live()
                    ->getSearchResultsUsing(
                        static function (string $search): array {
                            return Staff::query()
                                ->where('status', 'active')
                                ->where(
                                    static function (
                                        Builder $query,
                                    ) use ($search): void {
                                        $query
                                            ->where(
                                                'staff_no',
                                                'like',
                                                "%{$search}%",
                                            )
                                            ->orWhere(
                                                'name',
                                                'like',
                                                "%{$search}%",
                                            );
                                    },
                                )
                                ->orderBy('name')
                                ->limit(50)
                                ->get([
                                    'id',
                                    'staff_no',
                                    'name',
                                ])
                                ->mapWithKeys(
                                    static fn (Staff $staff): array => [
                                        $staff->getKey() => self::staffLabel($staff),
                                    ],
                                )
                                ->all();
                        },
                    )
                    ->getOptionLabelUsing(
                        static function (
                            mixed $value,
                        ): ?string {
                            $staff = Staff::query()->find($value);

                            return $staff
                                ? self::staffLabel($staff)
                                : null;
                        },
                    )
                    ->afterStateUpdated(
                        static function (Set $set): void {
                            // A scan must be captured again whenever
                            // the selected staff member changes.
                            $set('live_capture', null);
                        },
                    ),

                FaceDescriptorCapture::make('live_capture')
                    ->label('Live Face')
                    ->helperText(
                        'Only the live descriptor is submitted. The registered descriptor remains encrypted on the server.',
                    )
                    ->required()
                    ->columnSpanFull(),
            ])
            ->action(
                static function (
                    array $data,
                    Action $action,
                ) use ($onVerified): void {
                    $actor = Filament::auth()->user();

                    abort_unless(
                        $actor instanceof Authenticatable,
                        403,
                    );

                    $staff = Staff::query()->findOrFail((int) $data['staff_id']);

                    $result = app(
                        StaffFaceVerificationService::class,
                    )->verify(
                        actor: $actor,
                        staff: $staff,
                        capture: (array) $data['live_capture'],
                        request: request(),
                    );

                    if (! $result->matched) {
                        Notification::make()
                            ->danger()
                            ->title('Face did not match')
                            ->body(
                                sprintf(
                                    'Distance %s exceeded threshold %s. Capture the face again.',
                                    $result->distanceFormatted(),
                                    $result->thresholdFormatted(),
                                ),
                            )
                            ->send();

                        // Keep the action modal open.
                        $action->halt();

                        return;
                    }

                    if ($onVerified instanceof Closure) {
                        app()->call(
                            $onVerified,
                            [
                                'staff' => $staff,
                                'result' => $result,
                                'action' => $action,
                            ],
                        );
                    }

                    Notification::make()
                        ->success()
                        ->title('Staff verified')
                        ->body(
                            sprintf(
                                '%s — %s matched successfully.',
                                $staff->staff_no,
                                $staff->name,
                            ),
                        )
                        ->send();
                },
            );
    }

    private static function staffLabel(Staff $staff): string
    {
        return sprintf(
            '%s — %s',
            $staff->staff_no,
            $staff->name,
        );
    }
}
