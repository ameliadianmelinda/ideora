<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\ManagesCredentials;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Sign in and sign up with email + password. Google sign-in lives in SocialiteController.
 */
class EmailAuthController extends Controller
{
    use ManagesCredentials;

    /** Failed sign-in attempts allowed per email + IP before a short lock. */
    protected const MAX_ATTEMPTS = 5;

    public function showLogin()
    {
        return view('auth.login', ['mode' => 'login']);
    }

    public function showRegister()
    {
        return view('auth.login', ['mode' => 'register']);
    }

    public function login(Request $request)
    {
        $this->normalizeInput($request, ['email']);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.string' => 'Format email belum benar.',
            'email.email' => 'Format email belum benar.',
            'email.max' => 'Email maksimal 255 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.string' => 'Kata sandi tidak valid.',
            'password.max' => 'Kata sandi maksimal 255 karakter.',
        ]);

        $key = $this->throttleKey($request);
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        // Accounts created with Google have no password, so they simply fail here like a wrong password
        // (the page explains how to sign in with Google or create a password). One message for every
        // failure so the form never reveals which emails are registered.
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => 'Email atau kata sandi salah.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        // Admins land in the admin panel, everyone else in the dashboard
        return redirect()->intended($request->user()->homePath());
    }

    public function register(Request $request)
    {
        $this->normalizeInput($request, ['name', 'email']);

        $data = $request->validateWithBag('register', [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->max(255)],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'name.string' => 'Nama tidak valid.',
            'name.max' => 'Nama maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.string' => 'Format email belum benar.',
            'email.email' => 'Format email belum benar.',
            'email.max' => 'Email maksimal 255 karakter.',
            'email.unique' => 'Email ini sudah terdaftar. Silakan masuk, atau pakai "Lupa kata sandi" jika lupa.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.string' => 'Kata sandi tidak valid.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 255 karakter.',
            'password.confirmed' => 'Ulangi kata sandi belum sama.',
        ]);

        // Hash explicitly: the model's "hashed" cast would keep a password that merely looks like a hash
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // Sends the verification email. The account exists by now, so a mail failure must not stop the sign-up:
        // the dashboard has a button to send the link again
        try {
            event(new Registered($user));
        } catch (TransportExceptionInterface $e) {
            report($e);
        }

        Auth::login($user);
        $request->session()->regenerate();

        // EnsureHasWorkspace creates the personal workspace (with the welcome tokens) on the first visit
        return redirect('/dashboard');
    }

    protected function throttleKey(Request $request): string
    {
        return 'login|' . Str::transliterate(Str::lower((string) $request->input('email'))) . '|' . $request->ip();
    }
}
