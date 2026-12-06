<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\ManagesCredentials;
use App\Http\Controllers\Controller;
use App\Models\User;
use Exception;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialUser;
use Laravel\Socialite\Facades\Socialite;

/**
 * Sign in with Google (the only social provider). Email + password sign-in lives in EmailAuthController.
 */
class SocialiteController extends Controller
{
    use ManagesCredentials;

    /** Providers that may be used to sign in or be linked to an account. */
    public const PROVIDERS = ['google'];

    /**
     * Redirect the user to the provider authentication page.
     */
    public function redirectToProvider(string $provider)
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);

        return Socialite::driver($provider)->redirect();
    }

    /**
     * Obtain the user information from the provider.
     */
    public function handleProviderCallback(Request $request, string $provider)
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);

        $linking = Auth::check();

        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (Exception $e) {
            Log::error("Socialite Login Error [{$provider}]: " . $e->getMessage(), ['exception' => $e]);

            return $this->failed($linking, 'Masuk dengan Google gagal. Coba lagi, atau masuk dengan email.');
        }

        $email = $socialUser->getEmail();
        $email = is_string($email) ? Str::lower(trim($email)) : '';
        $raw = (array) $socialUser->getRaw();

        if ($email === '') {
            return $this->failed($linking, 'Email akun Google-mu tidak bisa dibaca. Coba akun lain, atau masuk dengan email.');
        }

        // Only trust an address Google itself has verified
        if (! filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $this->failed($linking, 'Email akun Google-mu belum diverifikasi oleh Google. Verifikasi dulu di Google, atau masuk dengan email.');
        }

        if ($linking) {
            return $this->linkToCurrentUser($request->user(), $socialUser, $email, $raw);
        }

        $user = User::where('google_id', $socialUser->getId())->first();
        $passwordCleared = false;

        if (! $user) {
            $user = User::where('email', $email)->first();

            if ($user) {
                // Claiming an existing account by email is only safe when Google is the authority for the
                // address (Gmail or a Google Workspace domain). Otherwise sign in normally and link in Settings.
                if (! $this->googleOwnsAddress($email, $raw)) {
                    return redirect()->route('login')->with('error', 'Email ini sudah terdaftar. Masuk dengan email dan kata sandi, lalu hubungkan Google di Pengaturan > Akun.');
                }

                $passwordCleared = $this->linkToExistingAccount($user, $socialUser);
            } else {
                $user = User::create([
                    'name' => $socialUser->getName() ?: ($socialUser->getNickname() ?: 'Pengguna Google'),
                    'email' => $email,
                    'google_id' => $socialUser->getId(),
                    'avatar' => $socialUser->getAvatar(),
                    'password' => null, // Google accounts sign in without a password
                ]);
                // Google has verified this address
                $user->forceFill(['email_verified_at' => now()])->save();
            }
        } elseif ($socialUser->getAvatar() && $user->avatar !== $socialUser->getAvatar()) {
            $user->update(['avatar' => $socialUser->getAvatar()]);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        $redirect = redirect()->intended($user->homePath());

        // The flag opens Settings > Akun, which explains what happened and offers a new password
        return $passwordCleared
            ? $redirect->with('success', 'Akunmu sekarang terhubung dengan Google. Demi keamanan, kata sandi lama dihapus.')->with('password_cleared', true)
            : $redirect;
    }

    /**
     * Settings > Akun > Hubungkan: link Google to the signed-in account.
     */
    protected function linkToCurrentUser(User $user, SocialUser $socialUser, string $email, array $raw)
    {
        $owner = User::where('google_id', $socialUser->getId())->first();
        if ($owner && $owner->id !== $user->id) {
            return redirect('/dashboard')->with('error', 'Akun Google ini sudah terhubung ke akun lain.');
        }

        // An account whose email is not verified yet may only link the Google account of that same address
        // (which proves the inbox and verifies it). Otherwise whoever registered someone else's email could
        // attach their own Google and keep access after the real owner resets the password.
        $provesEmail = $email === Str::lower($user->email) && $this->googleOwnsAddress($email, $raw);
        $wasUnverified = ! $user->hasVerifiedEmail();

        if ($wasUnverified && ! $provesEmail) {
            return redirect('/dashboard')->with('error', "Verifikasi emailmu dulu, atau hubungkan akun Google dengan email yang sama ({$user->email}).");
        }

        $user->forceFill([
            'google_id' => $socialUser->getId(),
            'avatar' => $user->avatar ?: $socialUser->getAvatar(),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        if ($wasUnverified) {
            event(new Verified($user));
        }

        return redirect('/dashboard')->with('success', 'Akun Google berhasil dihubungkan. Sekarang kamu bisa masuk lewat Google.');
    }

    /**
     * Link Google to an account that was created with the same email address.
     *
     * If that email was never verified, someone else may have registered it (and set the password)
     * before its real owner arrived through Google. Google proves who owns the inbox, so the unverified
     * password is removed and old sessions are ended; the owner can create a new password in Settings.
     *
     * @return bool Whether an unverified password was removed
     */
    protected function linkToExistingAccount(User $user, SocialUser $socialUser): bool
    {
        $wasUnverified = ! $user->hasVerifiedEmail();
        $passwordCleared = $wasUnverified && filled($user->password);

        $attributes = [
            'google_id' => $socialUser->getId(),
            'avatar' => $user->avatar ?: $socialUser->getAvatar(),
        ];
        if ($wasUnverified) {
            $attributes['email_verified_at'] = now();
        }
        if ($passwordCleared) {
            $attributes['password'] = null;
            $attributes['remember_token'] = Str::random(60);
        }

        $user->forceFill($attributes)->save();

        if ($passwordCleared) {
            $this->endOtherSessions($user);
        }
        if ($wasUnverified) {
            event(new Verified($user));
        }

        return $passwordCleared;
    }

    /**
     * Google is the authority for Gmail addresses and for Google Workspace domains (the "hd" claim).
     */
    protected function googleOwnsAddress(string $email, array $raw): bool
    {
        if (Str::endsWith($email, ['@gmail.com', '@googlemail.com'])) {
            return true;
        }

        $domain = is_string($raw['hd'] ?? null) ? Str::lower($raw['hd']) : '';

        return $domain !== '' && Str::endsWith($email, '@' . $domain);
    }

    /**
     * A failed Google step: back to the sign-in page, or to the dashboard when the user was linking.
     */
    protected function failed(bool $linking, string $message)
    {
        return $linking
            ? redirect('/dashboard')->with('error', 'Gagal menghubungkan akun Google. Coba lagi ya.')
            : redirect()->route('login')->with('error', $message);
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
