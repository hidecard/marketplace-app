<?php

namespace Tests\Feature;

use App\Models\PhoneOtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhoneOtpHashTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_otp_stores_only_a_hash_not_the_plain_code(): void
    {
        $otp = PhoneOtp::createOtp('09123456789', 'verification');

        $this->assertNotEmpty($otp->plainCode);
        $this->assertMatchesRegularExpression('/^\$2y\$/', (string) $otp->code_hash);
        $this->assertTrue(Hash::check($otp->plainCode, $otp->code_hash));
        // The legacy column must not hold a usable code.
        $this->assertSame('', $otp->getAttributes()['code']);
        $this->assertDatabaseHas('phone_otps', ['id' => $otp->id, 'code' => '']);
    }

    public function test_verify_accepts_the_code_and_rejects_wrong_codes(): void
    {
        $otp = PhoneOtp::createOtp('09123456789', 'verification');

        $this->assertFalse($otp->verify('000000'));
        $this->assertTrue($otp->fresh()->verify($otp->plainCode));
        $this->assertNotNull($otp->fresh()->verified_at);
    }

    public function test_api_verify_otp_works_from_a_hashed_record(): void
    {
        // Api\AuthController normalizes 09… numbers to +959… before lookup.
        $user = User::factory()->create(['phone_number' => '+959123456789', 'phone_verified' => false]);

        PhoneOtp::create([
            'phone_number' => '+959123456789',
            'code' => '',
            'code_hash' => Hash::make('123456'),
            'purpose' => 'verification',
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'phone_number' => '09123456789',
            'code' => '123456',
            'purpose' => 'verification',
        ])->assertOk();

        $this->assertTrue($user->fresh()->phone_verified);
    }

    public function test_api_verify_otp_rejects_a_wrong_code(): void
    {
        PhoneOtp::create([
            'phone_number' => '+959123456789',
            'code' => '',
            'code_hash' => Hash::make('123456'),
            'purpose' => 'verification',
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/auth/verify-otp', [
            'phone_number' => '09123456789',
            'code' => '654321',
            'purpose' => 'verification',
        ])->assertStatus(422);
    }
}
