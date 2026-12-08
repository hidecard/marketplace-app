<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class PhoneOtp extends Model
{
    protected $fillable = ['phone_number', 'code', 'code_hash', 'purpose', 'attempts', 'expires_at', 'verified_at'];

    protected $hidden = ['code', 'code_hash'];

    /**
     * Plain code of the OTP created by createOtp(), kept in memory only
     * so the caller (e.g. the local-dev SMS log) can deliver it. It is a
     * plain PHP property, never an Eloquent attribute, so it is never
     * persisted to the database or serialized into a response.
     */
    public ?string $plainCode = null;

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public static function generateCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    public static function createOtp(string $phoneNumber, string $purpose = 'verification', int $ttlMinutes = 10): self
    {
        // Invalidate any existing unexpired OTPs for this phone/purpose
        self::where('phone_number', $phoneNumber)
            ->where('purpose', $purpose)
            ->where('verified_at', null)
            ->where('expires_at', '>', now())
            ->delete();

        $code = self::generateCode();

        $otp = self::create([
            'phone_number' => $phoneNumber,
            // Legacy column kept for migration compatibility; it no longer
            // holds a usable code. Only the bcrypt hash is stored.
            'code' => '',
            'code_hash' => Hash::make($code),
            'purpose' => $purpose,
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        $otp->plainCode = $code;

        return $otp;
    }

    public function verify(string $code): bool
    {
        if ($this->verified_at !== null) {
            return false;
        }

        if ($this->expires_at->isPast()) {
            return false;
        }

        if ($this->attempts >= 5) {
            return false;
        }

        $this->increment('attempts');

        if (! $this->code_hash || ! Hash::check($code, $this->code_hash)) {
            return false;
        }

        $this->update(['verified_at' => now()]);

        return true;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
