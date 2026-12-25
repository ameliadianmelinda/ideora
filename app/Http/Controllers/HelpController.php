<?php

namespace App\Http\Controllers;

use App\Models\Inbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Tanya tim" in the help popup: stores a question that admins read and answer in /admin/support.
 */
class HelpController extends Controller
{
    /** Questions one user can send per hour. */
    protected const LIMIT = 5;

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'message.required' => 'Tulis pertanyaanmu dulu.',
            'message.string' => 'Tulis pertanyaanmu dulu.',
            'message.min' => 'Ceritakan sedikit lebih lengkap (minimal 10 karakter).',
            'message.max' => 'Pertanyaannya terlalu panjang (maksimal 2000 karakter).',
        ]);

        $user = $request->user();
        $key = 'help-ask:' . $user->id;

        if (RateLimiter::tooManyAttempts($key, self::LIMIT)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));

            throw ValidationException::withMessages([
                'message' => "Kamu sudah mengirim banyak pertanyaan. Coba lagi {$minutes} menit lagi ya.",
            ])->status(429);
        }

        RateLimiter::hit($key, 3600);

        Inbox::create([
            'user_id' => $user->id,
            'type' => Inbox::TYPE_SUPPORT,
            'sender' => $user->name,
            'avatar' => '💬',
            'avatar_bg' => 'bg-violet-500/10 text-violet-300 border border-violet-500/20',
            'subject' => Str::limit(Str::squish($data['message']), 60, '…', preserveWords: true),
            'content' => $data['message'],
            'unread' => false,
            'workspace_id' => $user->current_workspace_id,
            'invitation_status' => Inbox::SUPPORT_OPEN,
        ]);

        return response()->json(['success' => true], 201);
    }
}
