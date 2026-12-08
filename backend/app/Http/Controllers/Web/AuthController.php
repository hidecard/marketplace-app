<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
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
            return back()->withErrors(['email' => 'These credentials do not match our records or the account is inactive.'])->onlyInput('email');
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

        return redirect('/dashboard')->with('success', 'Password reset successfully.');
    }

    public function sendPasswordReset(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $status = PasswordBroker::sendResetLink(['email' => $data['email']]);
        if ($status !== PasswordBroker::RESET_LINK_SENT) {
            return back()->withErrors(['email' => __($status)]);
        }

        return back()->with('success', 'Password reset link sent. Check your email.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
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

        return back()->with('success', 'Profile updated successfully.');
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
        $exposeCode = (bool) config('services.phone_otp.expose_code', false) || ($driver === 'log' && app()->environment('local', 'testing'));
        if ($driver === 'log' || app()->environment('local', 'testing')) {
            Log::info('Phone OTP generated', ['challenge_id' => $challenge->id, 'phone_number' => $phone, 'code' => $code]);
        }
        if ($driver === 'log' && ! $exposeCode && app()->environment('production')) {
            $challenge->delete();

            return back()->withErrors(['phone_number' => 'Phone verification is not configured yet. Please contact support.']);
        }
        $response = back()->with('success', $exposeCode ? 'Demo verification code generated. Enter it below to verify this phone number.' : 'Verification code sent. Enter the code from your SMS or verification provider.')->with('otp_challenge_id', $challenge->id);
        if ($exposeCode) {
            $response->with('otp_code', $code);
        }

        return $response;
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

        return back()->with('success', 'Phone number verified. You can now complete your profile.');
    }

    public function completeProfile(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'region' => ['required', 'string', 'max:120']]);
        abort_unless($request->user()->phone_verified, 422, 'Verify your phone number first.');
        $request->user()->update([...$data, 'profile_completed_at' => now()]);

        return redirect()->intended('/dashboard')->with('success', 'Profile completed successfully.');
    }
}
