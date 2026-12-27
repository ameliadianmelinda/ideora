<?php

namespace App\Services;

use App\Models\Payment;
use Midtrans\Config;
use Midtrans\CoreApi;
use Midtrans\Transaction;

class MidtransQrisService
{
    public function __construct()
    {
        Config::$serverKey = config('midtrans.server_key');
        Config::$isProduction = config('midtrans.is_production');
        Config::$isSanitized = true;

        // Batas waktu (detik), supaya halaman tidak ikut menggantung kalau Midtrans tidak menjawab.
        // CURLOPT_HTTPHEADER harus ikut ditulis karena library Midtrans selalu membacanya.
        Config::$curlOptions = [CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => []];

        if (config('midtrans.notification_url')) {
            Config::$overrideNotifUrl = config('midtrans.notification_url');
        }
    }

    public function createQr(Payment $payment): Payment
    {
        $minutes = config('midtrans.qr_expiry_minutes');

        // Library Midtrans menambahkan alamat notifikasi ke daftar ini di setiap panggilan. Dikosongkan dulu
        // supaya alamatnya tidak terkirim dobel sesudah closeQr().
        Config::$curlOptions[CURLOPT_HTTPHEADER] = [];

        $response = CoreApi::charge([
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $payment->order_id,
                'gross_amount' => $payment->amount,
            ],
            'qris' => ['acquirer' => 'gopay'],
            'custom_expiry' => [
                'order_time' => now()->format('Y-m-d H:i:s O'),
                'expiry_duration' => $minutes,
                'unit' => 'minute',
            ],
        ]);

        $qrAction = collect($response->actions ?? [])
            ->firstWhere('name', 'generate-qr-code');

        // Dicatat di storage/logs/laravel.log, supaya ketahuan kenapa QR-nya tidak ada.
        if (! $qrAction) {
            throw new \RuntimeException('Midtrans tidak memberi kode QR: ' . json_encode($response));
        }

        $payment->update([
            'qr_url' => $qrAction->url,
            'expires_at' => now()->addMinutes($minutes),
        ]);

        return $payment;
    }

    // Menanyakan status pembayaran ke Midtrans, lalu menyimpannya. Kalau sudah dibayar, tokennya langsung masuk.
    // Dipakai oleh halaman QR, notifikasi Midtrans, dan tombol "Buat QR baru".
    public function syncStatus(Payment $payment): void
    {
        if ($payment->status === 'settlement') {
            return;
        }

        $status = Transaction::status($payment->order_id)->transaction_status;

        if ($status === 'settlement') {
            $payment->markAsPaid();
        } elseif (in_array($status, ['expire', 'cancel', 'deny', 'failure'], true)) {
            $payment->markAsExpired();
        }
    }

    // Menutup QR lama di Midtrans supaya tidak bisa dibayar lagi.
    // Hasilnya false kalau statusnya tidak bisa dicek, jadi belum pasti QR itu sudah dibayar atau belum.
    public function closeQr(Payment $payment): bool
    {
        if (! $payment->qr_url || $payment->status === 'settlement') {
            return true;
        }

        try {
            Transaction::expire($payment->order_id);
        } catch (\Throwable $refused) {
            // Ditolak Midtrans: bisa karena sudah dibayar atau memang sudah habis waktunya, jadi cek statusnya.
            try {
                $this->syncStatus($payment);
            } catch (\Throwable $e) {
                report($e);

                return false;
            }

            if ($payment->refresh()->status === 'pending') {
                report($refused);
            }
        }

        return true;
    }
}
