<?php

namespace Tests\Feature;

use App\Models\PhoneOtp;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneLoginWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    public function test_phone_login_request_creates_a_hashed_login_otp(): void
    {
        User::factory()->create(['phone_number' => '+959123456789']);

        $this->post('/login/phone/request', ['phone_number' => '09123456789'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('phone_otps', [
            'phone_number' => '+959123456789',
            'purpose' => 'login',
            'code' => '',
        ]);
        $otp = PhoneOtp::where('phone_number', '+959123456789')->where('purpose', 'login')->firstOrFail();
        $this->assertNotEmpty($otp->code_hash);
    }

    public function test_phone_login_verify_signs_in_with_the_code(): void
    {
        $user = User::factory()->create(['phone_number' => '+959123456789']);
        $otp = PhoneOtp::createOtp('+959123456789', 'login');

        $this->post('/login/phone/verify', ['phone_number' => '09123456789', 'code' => $otp->plainCode])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_phone_login_verify_works_when_the_account_stores_the_local_number(): void
    {
        $user = User::factory()->create(['phone_number' => '09123456789']);
        $otp = PhoneOtp::createOtp('+959123456789', 'login');

        $this->post('/login/phone/verify', ['phone_number' => '09123456789', 'code' => $otp->plainCode])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_phone_login_verify_rejects_a_wrong_code(): void
    {
        User::factory()->create(['phone_number' => '+959123456789']);
        PhoneOtp::createOtp('+959123456789', 'login');

        $this->post('/login/phone/verify', ['phone_number' => '09123456789', 'code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_phone_login_request_for_an_unknown_number_returns_an_error_and_creates_no_otp(): void
    {
        $this->post('/login/phone/request', ['phone_number' => '09999999999'])
            ->assertSessionHasErrors('phone_number');
        $this->assertDatabaseMissing('phone_otps', ['purpose' => 'login']);
    }

    public function test_phone_login_request_is_throttled(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login/phone/request', ['phone_number' => '0900000000'.$i])
                ->assertRedirect();
        }
        $this->post('/login/phone/request', ['phone_number' => '09000000006'])
            ->assertTooManyRequests();
    }

    public function test_api_phone_login_works_for_a_locally_stored_number(): void
    {
        $user = User::factory()->create(['phone_number' => '09123456789']);
        $otp = PhoneOtp::createOtp('+959123456789', 'login');

        $this->postJson('/api/auth/verify-otp', [
            'phone_number' => '09123456789',
            'code' => $otp->plainCode,
            'purpose' => 'login',
        ])->assertOk()->assertJsonStructure(['token', 'user'])
            ->assertJsonPath('user.id', $user->id);
    }
}
