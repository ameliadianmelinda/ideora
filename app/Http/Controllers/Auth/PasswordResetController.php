<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\ManagesCredentials;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * "Lupa kata sandi": email a reset link, then set a new password with it.
 * Also how accounts created with Google get a password for email sign-in.
 */
class PasswordResetController extends Controller
{
    use ManagesCredentials;

    public function request()
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request)
    {
        $this->normalizeInput($request, ['email']);

        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.string' => 'Format email belum benar.',
            'email.email' => 'Format email belum benar.',
            'email.max' => 'Email maksimal 255 karakter.',
        ]);

        try {
            Password::sendResetLink($request->only('email'));
        } catch (TransportExceptionInterface $e) {
            report($e);

            // The link never left, so the next try must not wait for the one-minute pause between links
            if ($user = User::where('email', $request->input('email'))->first()) {
                Password::deleteToken($user);
            }

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Email belum bisa dikirim karena ada gangguan di layanan email. Coba lagi nanti ya.']);
        }

        // Same answer whether or not the email exists (or was throttled), so the form never reveals accounts
        return back()->with('status', 'Kalau email itu terdaftar, tautan untuk membuat kata sandi baru sudah kami kirim. Cek kotak masuk atau folder spam ya.');
    }

    public function edit(Request $request, string $token)
    {
        $email = $request->query('email');

        return view('auth.reset-password', [
            'token' => $token,
            'email' => is_string($email) ? Str::lower(trim($email)) : '',
        ]);
    }

    public function update(Request $request)
    {
        $this->normalizeInput($request, ['email']);

        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)->max(255)],
        ], [
            'token.required' => 'Tautan ini tidak valid. Minta tautan baru ya.',
            'token.string' => 'Tautan ini tidak valid. Minta tautan baru ya.',
            'email.required' => 'Email wajib diisi.',
            'email.string' => 'Format email belum benar.',
            'email.email' => 'Format email belum benar.',
            'email.max' => 'Email maksimal 255 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.string' => 'Kata sandi tidak valid.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 255 karakter.',
            'password.confirmed' => 'Ulangi kata sandi belum sama.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                // Opening the emailed link proves the inbox is theirs, so the email counts as verified
                $wasUnverified = ! $user->hasVerifiedEmail();
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                // Whoever was signed in with the old password is signed out everywhere
                $this->endOtherSessions($user);

                event(new PasswordReset($user));
                if ($wasUnverified) {
                    event(new Verified($user)); // grants the welcome tokens
                }
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'Kata sandi baru sudah tersimpan. Silakan masuk.');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'Tautan ini tidak valid atau sudah kedaluwarsa. Minta tautan baru lewat "Lupa kata sandi".']);
    }
}
