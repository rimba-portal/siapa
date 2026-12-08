# siapa

## Prototype staff face comparison

`VerifyStaffFaceAction` compares a browser-generated descriptor on the server
with an encrypted descriptor stored in `face_profiles`. A staff profile is used
first; if none exists, the linked user's profile is used. A staff member does
not need a user account when they have their own profile.

```php
use Rimba\Who\Filament\Actions\VerifyStaffFaceAction;

VerifyStaffFaceAction::make();
```

Enroll a staff member or user in backend code by associating a profile with
the corresponding model. `image_url` is optional and should point to an
appropriately protected image; the descriptor is encrypted at rest.

```php
use Rimba\Who\Models\FaceProfile;

$profile = new FaceProfile([
    'image_url' => $imageUrl,
    'face_descriptor' => $descriptor,
]);
$profile->profileable()->associate($staff); // Or associate a user.
$profile->save();
```

The migration moves existing user descriptors from `user_auths` into user-owned
profiles. It cannot be rolled back while staff profiles, profile image URLs, or
user profiles without a corresponding authentication record exist.

The lobby dashboard captures a photo and descriptor for the signed-in user's
profile. Photos are stored on the public disk under `face_profile/`; configure
the public storage link before using the dashboard. Existing photos under
`images/user/` are copied to the new location when the profile is saved.
Files on the public disk are publicly accessible.

To enroll staff from their existing photos, install Node.js and the package's
local dependencies. For a Composer installation, run
`npm ci --prefix vendor/rimba/siapa` from the application root; for a local
path repository, run `npm ci --prefix rimba/siapa`. Reinstall the dependencies
after a Composer update replaces the package directory. Then run
`php artisan who:generate-staff-face-profiles`. Use `--staff=STAFF_NO` to
process a single staff member. The command uses the staff photo's old-number
fallback, skips existing staff profiles, and reports missing or unsuitable
photos as failures. It does not overwrite existing profiles. Photo extraction
runs locally and requires the bundled face models. Set `APP_URL` to the
application's public base URL so the stored photo URLs are correct.

Publish the face models with `php artisan vendor:publish --tag=rimba-who-face-models`.
Camera access requires a secure browser context (HTTPS or localhost). Scope or
authorize the staff search and action to the users and staff permitted by the
host application.

**This is not identity verification or a signing control.** The descriptor is
provided by the browser and can be forged or replayed; there is no liveness or
anti-spoofing check. Do not use the result to authorize signing or set
`last_face_auth_at`. This prototype does not start a separate local service.