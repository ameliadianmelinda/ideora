<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Email verification for email sign-ups. The account is usable right away; verifying unlocks the
 * welcome tokens and workspace invites (see App\Listeners\GrantWelcomeTokens).
 */
class EmailVerificationController extends Controller
{
    /**
     * The link from the email (signed URL, the account must be signed in).
     */
    public function verify(EmailVerificationRequest $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect('/dashboard')->with('success', 'Email kamu sudah terverifikasi.');
        }

        // Marks the email verified and fires Verified, which grants the welcome tokens
        $request->fulfill();

        return redirect('/dashboard')->with('success', 'Email terverifikasi! Token selamat datang sudah masuk ke workspace-mu.');
    }

    public function send(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) {
            return back()->with('success', 'Email kamu sudah terverifikasi.');
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $e) {
            report($e);

            return back()->with('error', 'Email belum bisa dikirim karena ada gangguan di layanan email. Coba lagi nanti ya.');
        }

        return back()->with('success', 'Link verifikasi baru sudah dikirim ke ' . $request->user()->email . '. Cek kotak masuk atau folder spam ya.');
    }
}
