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
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));
            $minutes = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

            return (new MailMessage)
                ->subject('Buat kata sandi baru untuk BuatJalan')
                ->greeting('Halo!')
                ->line('Kami menerima permintaan untuk membuat kata sandi baru untuk akun BuatJalan-mu.')
                ->action('Buat kata sandi baru', $url)
                ->line("Link ini berlaku {$minutes} menit.")
                ->line('Kalau kamu tidak meminta ini, abaikan saja email ini. Kata sandimu tidak akan berubah.')
                ->salutation('Salam, Tim BuatJalan');
        });

        // Email verification of email sign-ups, in Bahasa Indonesia
        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            return (new MailMessage)
                ->subject('Verifikasi email akun BuatJalan-mu')
                ->greeting('Halo!')
                ->line('Terima kasih sudah mendaftar di BuatJalan. Klik tombol di bawah untuk memverifikasi emailmu.')
                ->action('Verifikasi email', $url)
                ->line('Setelah terverifikasi, kamu dapat 20 token gratis dan bisa berkolaborasi di workspace.')
                ->line('Kalau kamu tidak merasa mendaftar, abaikan saja email ini.')
                ->salutation('Salam, Tim BuatJalan');
        });
    }
}
