<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // "Lupa kata sandi" email in Bahasa Indonesia
        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            // The theme of the page that asked for the link (see partials/theme)
            $theme = in_array(request('theme'), ['light', 'dark'], true) ? ['theme' => request('theme')] : [];
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ] + $theme, false));
            $minutes = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

            return (new MailMessage)
                ->view(['emails.action', 'emails.action-text'])
                ->subject('Buat kata sandi baru untuk Ideora')
                ->greeting('Halo!')
                ->line('Kami menerima permintaan untuk membuat kata sandi baru untuk akun Ideora-mu.')
                ->action('Buat kata sandi baru', $url)
                ->line("Link ini berlaku {$minutes} menit.")
                ->line('Kalau kamu tidak meminta ini, abaikan saja email ini. Kata sandimu tidak akan berubah.')
                ->salutation('Salam, Tim Ideora');
        });

        // Email verification of email sign-ups, in Bahasa Indonesia
        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            return (new MailMessage)
                ->view(['emails.action', 'emails.action-text'])
                ->subject('Verifikasi email akun Ideora-mu')
                ->greeting('Halo!')
                ->line('Terima kasih sudah mendaftar di Ideora. Klik tombol di bawah untuk memverifikasi emailmu.')
                ->action('Verifikasi email', $url)
                ->line('Setelah terverifikasi, kamu dapat 20 token gratis dan bisa berkolaborasi di workspace.')
                ->line('Kalau kamu tidak merasa mendaftar, abaikan saja email ini.')
                ->salutation('Salam, Tim Ideora');
        });
    }
}
