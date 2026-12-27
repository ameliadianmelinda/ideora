<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MidtransNotificationController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->all();

        // 1. Pastikan notifikasi benar-benar dari Midtrans.
        $expected = hash('sha512',
            ($data['order_id'] ?? '') .
            ($data['status_code'] ?? '') .
            ($data['gross_amount'] ?? '') .
            config('midtrans.signature_key')
        );

        if (! hash_equals($expected, $data['signature_key'] ?? '')) {
            return response()->json(['message' => 'invalid signature'], 403);
        }

        // 2. Cari pembayarannya. Order yang tidak dikenal cukup diabaikan.
        $payment = Payment::where('order_id', $data['order_id'])->first();
        if (! $payment) {
            return response()->json(['message' => 'ignored']);
        }

        // 3. Perbarui status sekali saja, walau notifikasi datang berulang.
        DB::transaction(function () use ($payment, $data) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($payment->status === 'settlement') {
                return;
            }

            $status = $data['transaction_status'] ?? null;

            if ($status === 'settlement') {
                $payment->update(['status' => 'settlement', 'paid_at' => now()]);

                // Tambah token ke saldo workspace (kolom tokens_balance).
                Workspace::whereKey($payment->workspace_id)->increment('tokens_balance', $payment->tokens);
            } elseif (in_array($status, ['expire', 'cancel', 'deny'], true)) {
                $payment->update(['status' => $status]);
            }
        });

        return response()->json(['message' => 'ok']);
    }
}