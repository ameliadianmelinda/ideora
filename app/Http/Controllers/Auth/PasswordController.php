<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\ManagesCredentials;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Settings > Akun: create a password (accounts made with Google) or change it.
 */
class PasswordController extends Controller
{
    use ManagesCredentials;

    public function update(Request $request)
    {
        $user = $request->user();
        $hadPassword = filled($user->password);

        // Only the new password and its confirmation, as in the use case "Pengaturan Pengguna"
        $request->validateWithBag('password', [
            'password' => ['required', 'string', 'confirmed', Password::min(8)->max(255)],
        ], [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.string' => 'Kata sandi baru tidak valid.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.max' => 'Kata sandi baru maksimal 255 karakter.',
            'password.confirmed' => 'Kata sandi baru dan konfirmasi tidak sama. Coba ketik ulang.',
        ]);

        // Hash explicitly (the "hashed" cast keeps values that merely look like a hash) and sign out
        // other devices: a new remember token and no other sessions
        $user->forceFill([
            'password' => Hash::make($request->input('password')),
            'remember_token' => Str::random(60),
        ])->save();
        $this->endOtherSessions($user, $request->session()->getId());

        return back()->with('success', $hadPassword
            ? 'Kata sandi berhasil diperbarui. Perangkat lain yang masih masuk sudah dikeluarkan.'
            : 'Kata sandi dibuat. Sekarang kamu juga bisa masuk dengan email.');
    }
}
