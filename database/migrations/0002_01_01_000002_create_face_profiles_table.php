<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('face_profiles', function (Blueprint $table): void {
            $table->id();
            $table->morphs('profileable');
            $table->string('image_url', 2048)->nullable();
            $table->text('face_descriptor');
            $table->timestamps();
            $table->unique(['profileable_type', 'profileable_id']);
        });

        if (! Schema::hasColumn('user_auths', 'face_descriptor')) {
            return;
        }

        $userType = (new (config('auth.providers.users.model')))->getMorphClass();

        DB::table('user_auths')
            ->whereNotNull('face_descriptor')
            ->orderBy('id')
            ->chunkById(100, function ($records) use ($userType): void {
                foreach ($records as $record) {
                    DB::table('face_profiles')->insert([
                        'profileable_type' => $userType,
                        'profileable_id' => $record->user_id,
                        'face_descriptor' => $record->face_descriptor,
                        'created_at' => $record->created_at,
                        'updated_at' => $record->updated_at,
                    ]);
                }
            });

        Schema::table('user_auths', function (Blueprint $table): void {
            $table->dropColumn('face_descriptor');
        });
    }

    public function down(): void
    {
        $userType = (new (config('auth.providers.users.model')))->getMorphClass();

        if (DB::table('face_profiles')->where('profileable_type', '!=', $userType)->exists()) {
            throw new RuntimeException('Cannot roll back face profiles while non-user profiles exist.');
        }

        if (DB::table('face_profiles')->whereNotNull('image_url')->exists()) {
            throw new RuntimeException('Cannot roll back face profiles while profile image URLs exist.');
        }

        if (DB::table('face_profiles')
            ->where('profileable_type', $userType)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('user_auths')
                    ->whereColumn('user_auths.user_id', 'face_profiles.profileable_id');
            })
            ->exists()) {
            throw new RuntimeException('Cannot restore a face profile without its user authentication record.');
        }

        if (! Schema::hasColumn('user_auths', 'face_descriptor')) {
            Schema::table('user_auths', function (Blueprint $table): void {
                $table->text('face_descriptor')->nullable();
            });
        }

        DB::table('face_profiles')
            ->where('profileable_type', $userType)
            ->orderBy('id')
            ->chunkById(100, function ($records): void {
                foreach ($records as $record) {
                    $updated = DB::table('user_auths')
                        ->where('user_id', $record->profileable_id)
                        ->update(['face_descriptor' => $record->face_descriptor]);

                    if ($updated !== 1) {
                        throw new RuntimeException('Cannot restore a face profile without its user authentication record.');
                    }
                }
            });

        Schema::dropIfExists('face_profiles');
    }
};
