<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PhoneOtp;
use App\Models\PhoneOtpChallenge;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function showLogin(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function showRegister(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string'], 'remember' => ['nullable', 'boolean']]);
        if (! Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password'], 'status' => User::STATUS_ACTIVE], (bool) ($credentials['remember'] ?? false))) {
            return back()->withErrors(['email' => __('auth.failed')])->onlyInput('email');
        }
        $request->session()->regenerate();

        return redirect()->intended('/dashboard');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()], 'phone_number' => ['required', 'string', 'max:30'],
            'account_type' => ['required', 'in:buyer,seller'], 'shop_name' => ['nullable', 'required_if:account_type,seller', 'string', 'max:180'],
        ]);
        $user = DB::transaction(function () use ($data): User {
            $role = $data['account_type'] === 'seller' ? User::ROLE_SELLER : User::ROLE_USER;
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Hash::make($data['password']), 'phone_number' => $data['phone_number'], 'role' => $role, 'status' => User::STATUS_ACTIVE, 'phone_verified' => false]);
            if ($role === User::ROLE_SELLER) {
                $base = Str::slug($data['shop_name']) ?: 'shop';
                $slug = $base;
                $suffix = 2;
                while (Shop::where('slug', $slug)->exists()) {
                    $slug = $base.'-'.($suffix++);
                }
                Shop::create(['owner_id' => $user->id, 'name' => $data['shop_name'], 'slug' => $slug, 'phone' => $data['phone_number'], 'verification_status' => 'pending', 'verified' => false]);
            }

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();

        return redirect($user->isSeller() ? '/seller/verification' : '/dashboard');
    }

    public function showResetPassword(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', ['token' => $token, 'email' => $request->query('email', '')]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $status = PasswordBroker::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
        });
        if ($status !== PasswordBroker::PASSWORD_RESET) {
            return back()->withErrors(['email' => __($status)]);
        }
        $user = User::where('email', $data['email'])->firstOrFail();
        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/dashboard')->with('success', __('messages.password_reset_success'));
    }

    public function sendPasswordReset(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $status = PasswordBroker::sendResetLink(['email' => $data['email']]);
        if ($status !== PasswordBroker::RESET_LINK_SENT) {
            return back()->withErrors(['email' => __($status)]);
        }

        return back()->with('success', __('messages.password_reset_link_sent'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * Guest phone sign-in, step 1: send a hashed PhoneOtp (purpose=login).
     * The code is delivered out-of-band only (SMS provider in production;
     * the log driver in local/testing, like the API send-otp flow) and is
     * never returned in the response or stored in plain text.
     */
    public function requestPhoneLoginOtp(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone_number' => ['required', 'string', 'max:30']]);
        $phone = $this->normalizePhoneNumber($data['phone_number']);
        $user = $this->findUserByPhone($phone);
        if (! $user || $user->status !== User::STATUS_ACTIVE) {
            return back()->withErrors(['phone_number' => __('messages.phone_login_no_account')])->onlyInput('phone_number');
        }
        if (PhoneOtp::where('phone_number', $phone)->where('purpose', 'login')->where('verified_at', null)->where('created_at', '>=', now()->subSeconds(60))->exists()) {
            return back()->withErrors(['phone_number' => __('messages.phone_otp_wait')])->onlyInput('phone_number');
        }
        if ((string) config('services.phone_otp.driver', 'log') === 'log' && app()->environment('production')) {
            return back()->withErrors(['phone_number' => __('messages.phone_not_configured')])->onlyInput('phone_number');
        }
        $otp = PhoneOtp::createOtp($phone, 'login');
        if (app()->environment('local', 'testing')) {
            Log::info('Phone login OTP generated for local development', ['phone_number' => $phone, 'code' => $otp->plainCode]);
        }

        return back()->with('success', __('messages.phone_code_sent'))->onlyInput('phone_number');
    }

    /**
     * Guest phone sign-in, step 2: verify the code against the bcrypt
     * hash and sign the matching account in with a session.
     */
    public function verifyPhoneLogin(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone_number' => ['required', 'string', 'max:30'], 'code' => ['required', 'digits:6'], 'remember' => ['nullable', 'boolean']]);
        $phone = $this->normalizePhoneNumber($data['phone_number']);
        $otp = PhoneOtp::where('phone_number', $phone)->where('purpose', 'login')->where('verified_at', null)->where('expires_at', '>', now())->latest()->first();
        if (! $otp || ! $otp->verify($data['code'])) {
            throw ValidationException::withMessages(['code' => __('messages.otp_invalid')]);
        }
        $user = $this->findUserByPhone($phone);
        if (! $user || $user->status !== User::STATUS_ACTIVE) {
            return back()->withErrors(['phone_number' => __('messages.phone_login_no_account')])->onlyInput('phone_number');
        }
        Auth::login($user, (bool) ($data['remember'] ?? false));
        $request->session()->regenerate();

        return redirect()->intended('/dashboard')->with('success', __('messages.signed_in'));
    }

    /**
     * Users register with a raw local number (09…) while OTPs are stored
     * normalised (+959…). Match either spelling so a phone login works
     * whichever form the account was created with.
     */
    private function normalizePhoneNumber(string $phoneNumber): string
    {
        $cleaned = preg_replace('/[^\d+]/', '', $phoneNumber) ?? '';
        if (str_starts_with($cleaned, '+959')) {
            return $cleaned;
        }
        if (str_starts_with($cleaned, '+950')) {
            return '+959'.substr($cleaned, 4);
        }
        if (str_starts_with($cleaned, '9590')) {
            return '+959'.substr($cleaned, 4);
        }
        if (str_starts_with($cleaned, '959')) {
            return '+'.$cleaned;
        }
        if (str_starts_with($cleaned, '09')) {
            return '+95'.substr($cleaned, 1);
        }
        if (str_starts_with($cleaned, '9') && strlen($cleaned) === 9) {
            return '+959'.$cleaned;
        }

        return $cleaned;
    }

    /** @return list<string> */
    private function phoneCandidates(string $phoneNumber): array
    {
        $normalized = $this->normalizePhoneNumber($phoneNumber);
        $candidates = [$normalized];
        if (str_starts_with($normalized, '+95')) {
            $candidates[] = '0'.substr($normalized, 3);
            $candidates[] = substr($normalized, 3);
        }

        return array_values(array_unique($candidates));
    }

    private function findUserByPhone(string $phoneNumber): ?User
    {
        return User::whereIn('phone_number', $this->phoneCandidates($phoneNumber))->first();
    }

    public function showVerifyPhone(): Response
    {
        $user = Auth::user();

        return Inertia::render('Auth/VerifyPhone', ['user' => [
            'name' => $user->name,
            'phone_number' => $user->phone_number,
            'phone_verified' => (bool) $user->phone_verified,
        ]]);
    }

    public function showProfileCompletion(): Response
    {
        $user = Auth::user();

        return Inertia::render('Auth/ProfileComplete', ['user' => [
            'name' => $user->name,
            'region' => $user->region,
            'phone_number' => $user->phone_number,
            'phone_verified' => (bool) $user->phone_verified,
        ]]);
    }

    public function showProfile(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profile/Index', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'region' => $user->region,
                'phone_number' => $user->phone_number,
                'phone_verified' => (bool) $user->phone_verified,
                'role' => $user->role,
                'shop_verified' => (bool) ($user->shop?->verified ?? false),
            ],
            'stats' => [
                'orders' => Order::where('buyer_id', $user->id)->count(),
                'favorites' => Schema::hasTable('favorites') ? DB::table('favorites')->where('user_id', $user->id)->count() : 0,
            ],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
        ]);
        $request->user()->update($data);

        return back()->with('success', __('messages.profile_updated'));
    }

    public function requestPhoneOtp(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone_number' => ['required', 'string', 'max:30']]);
        $phone = trim($data['phone_number']);
        if (PhoneOtpChallenge::where('phone_number', $phone)->where('created_at', '>=', now()->subSeconds(60))->exists()) {
            return back()->withErrors(['phone_number' => 'Please wait before requesting another code.']);
        }
        $code = (string) random_int(100000, 999999);
        $challenge = PhoneOtpChallenge::create([
            'user_id' => $request->user()->id,
            'phone_number' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
            'request_ip' => $request->ip(),
        ]);
        $driver = (string) config('services.phone_otp.driver', 'log');
        if ($driver === 'log' || app()->environment('local', 'testing')) {
            Log::info('Phone OTP generated', ['challenge_id' => $challenge->id, 'phone_number' => $phone]);
        }
        if ($driver === 'log' && app()->environment('production')) {
            $challenge->delete();

            return back()->withErrors(['phone_number' => 'Phone verification is not configured yet. Please contact support.']);
        }

        return back()->with('success', __('messages.phone_code_sent'))->with('otp_challenge_id', $challenge->id);
    }

    public function verifyPhoneOtp(Request $request): RedirectResponse
    {
        $data = $request->validate(['challenge_id' => ['required', 'integer', 'exists:phone_otp_challenges,id'], 'code' => ['required', 'digits:6']]);
        DB::transaction(function () use ($request, $data): void {
            $challenge = PhoneOtpChallenge::query()->lockForUpdate()->findOrFail($data['challenge_id']);
            abort_unless((int) $challenge->user_id === (int) $request->user()->id, 403);
            if (! $challenge->verifyCode($data['code'])) {
                throw ValidationException::withMessages(['code' => 'The code is invalid, expired, or has reached its attempt limit.']);
            }
            $request->user()->update(['phone_number' => $challenge->phone_number, 'phone_verified' => true]);
        });

        return back()->with('success', __('messages.phone_verified_success'));
    }

    public function completeProfile(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'region' => ['required', 'string', 'max:120']]);
        abort_unless($request->user()->phone_verified, 422, 'Verify your phone number first.');
        $request->user()->update([...$data, 'profile_completed_at' => now()]);

        return redirect()->intended('/dashboard')->with('success', __('messages.profile_completed'));
    }
}
