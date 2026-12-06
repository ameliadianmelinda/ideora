<?php

namespace App\Console\Commands;

use App\Http\Controllers\Auth\Concerns\ManagesCredentials;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * The only way to get an admin account: `php artisan admin:create`. Running it again for an existing
 * admin email sets a new password. Emails of normal user accounts are refused, so an admin always
 * has its own email and password.
 */
class CreateAdmin extends Command
{
    use ManagesCredentials;

    protected $signature = 'admin:create
        {--email= : Email untuk masuk ke panel admin}
        {--name= : Nama admin}';

    protected $description = 'Buat akun admin untuk panel /admin (atau ganti kata sandi admin yang sudah ada)';

    public function handle(): int
    {
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask('Email admin'))));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('Format email belum benar.');

            return self::FAILURE;
        }

        $admin = User::where('email', $email)->first();

        if ($admin && ! $admin->isAdmin()) {
            $this->error('Email ini sudah dipakai akun pengguna biasa. Pakai email lain yang khusus untuk admin.');

            return self::FAILURE;
        }

        if ($admin && ! $this->confirm('Akun admin dengan email ini sudah ada. Ganti kata sandinya?', true)) {
            $this->info('Tidak ada yang diubah.');

            return self::SUCCESS;
        }

        $name = $admin?->name ?? trim((string) ($this->option('name') ?: $this->ask('Nama admin', 'Admin BuatJalan')));
        $password = (string) $this->secret('Kata sandi (minimal 8 karakter)');
        $confirmation = (string) $this->secret('Ulangi kata sandi');

        $validator = Validator::make(
            ['name' => $name, 'password' => $password, 'password_confirmation' => $confirmation],
            ['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'confirmed', Password::min(8)->max(255)]],
            [
                'name.required' => 'Nama wajib diisi.',
                'name.max' => 'Nama maksimal 255 karakter.',
                'password.required' => 'Kata sandi wajib diisi.',
                'password.min' => 'Kata sandi minimal 8 karakter.',
                'password.max' => 'Kata sandi maksimal 255 karakter.',
                'password.confirmed' => 'Ulangi kata sandi belum sama.',
            ],
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $isNew = ! $admin;
        $admin ??= new User();

        // role and email_verified_at are not mass assignable. A new remember token signs out
        // "remember me" devices; for an existing admin the other sessions end as well.
        $admin->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => User::ROLE_ADMIN,
            'email_verified_at' => $admin->email_verified_at ?? now(),
            'remember_token' => Str::random(60),
        ])->save();

        if (! $isNew) {
            $this->endOtherSessions($admin);
        }

        $this->info($isNew
            ? "Akun admin dibuat. Masuk di /login dengan {$email}, nanti langsung diarahkan ke /admin."
            : "Kata sandi admin {$email} sudah diganti.");

        return self::SUCCESS;
    }
}
