<?php

declare(strict_types=1);

namespace Rimba\Who\Traits;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Rimba\Who\Models\AuthenticationAttempt;
use Rimba\Who\Models\UserAuth;
use SensitiveParameter;

trait HasUserAuth
{
    public function userAuth(): HasOne
    {
        return $this->hasOne(UserAuth::class);
    }

    public function authenticationAttempts(): HasMany
    {
        return $this->hasMany(AuthenticationAttempt::class);
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->userAuth?->totp_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $userAuth = $this->userAuth()->firstOrFail();
        $userAuth->update([
            'totp_secret' => $secret,
            ...($secret === null ? ['setup_completed' => false] : []),
        ]);
        $this->setRelation('userAuth', $userAuth);
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->userAuth?->totp_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $userAuth = $this->userAuth()->firstOrFail();
        $userAuth->update(['totp_recovery_codes' => $codes]);
        $this->setRelation('userAuth', $userAuth);
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }
}
