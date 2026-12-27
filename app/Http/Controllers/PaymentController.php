<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\MidtransQrisService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    // Tombol "Lanjut bayar" di halaman Token & harga mengirim form ke sini.
    public function store(Request $request, MidtransQrisService $midtrans)
    {
        $data = $request->validate([
            'package' => ['required', Rule::in(array_keys(config('midtrans.packages')))],
        ]);

        // Workspace yang tertulis di konfirmasi, karena yang aktif bisa sudah diganti di tab lain.
        $workspace = $request->user()->workspaces()->find($request->integer('workspace_id'));

        $payment = $this->newPayment($request, $data['package'], $workspace?->id);
        $this->mintaQr($midtrans, $payment);

        return redirect()->route('payment.show', $payment);
    }

    // Menampilkan halaman QR dan hitung mundur.
    public function show(Request $request, Payment $payment)
    {
        $this->pastikanMilikSendiri($request, $payment);

        return view('payment.show', compact('payment'));
    }

    // Dipanggil saat hitung mundur habis: buat order dan QR baru untuk paket yang sama.
    public function regenerate(Request $request, Payment $payment, MidtransQrisService $midtrans)
    {
        $this->pastikanMilikSendiri($request, $payment);

        // QR lama ditutup dulu supaya tidak bisa dibayar dua kali. Kalau ternyata sudah dibayar, jangan buat QR baru.
        $checked = $midtrans->closeQr($payment);

        if ($payment->refresh()->status === 'settlement') {
            return redirect()->route('payment.show', $payment)->with('success', 'Pembayaranmu sudah diterima, jadi jangan bayar lagi.');
        }

        // Belum pasti QR lama sudah dibayar atau belum, jadi jangan buat QR baru dulu.
        if (! $checked) {
            return redirect()->route('payment.show', $payment)->with('error', 'Pembayaran sebelumnya belum bisa dicek. Coba lagi sebentar lagi.');
        }

        $payment->markAsExpired();

        $newPayment = $this->newPayment($request, $payment->package, $payment->workspace_id);
        $this->mintaQr($midtrans, $newPayment);

        return redirect()->route('payment.show', $newPayment);
    }

    // Dicek oleh halaman QR setiap 5 detik. Statusnya ditanyakan juga ke Midtrans, karena notifikasi bisa terlambat
    // dan tidak pernah sampai ke localhost.
    public function status(Request $request, Payment $payment, MidtransQrisService $midtrans)
    {
        $this->pastikanMilikSendiri($request, $payment);

        // Lock ini menjaga supaya hanya ada satu pertanyaan ke Midtrans dalam satu waktu untuk setiap pembayaran.
        if ($payment->qr_url) {
            rescue(fn () => Cache::lock("cek-bayar-{$payment->id}", 30)->get(fn () => $midtrans->syncStatus($payment)));
        }

        return response()->json(['status' => $payment->refresh()->status]);
    }

    // Dipanggil oleh server Midtrans setiap kali status pembayaran berubah. Siapa pun bisa mengirim ke alamat ini, jadi
    // isinya tidak dipercaya: hanya order_id yang dipakai, lalu statusnya ditanyakan langsung ke Midtrans.
    public function notification(Request $request, MidtransQrisService $midtrans)
    {
        try {
            $payment = Payment::where('order_id', $request->input('order_id'))->first();

            if ($payment) {
                $midtrans->syncStatus($payment);
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Coba lagi nanti'], 503); // Midtrans akan mengirim ulang
        }

        return response()->json(['message' => 'OK']);
    }

    // Membuat satu baris pembayaran baru dengan order_id yang unik. Tanpa $workspaceId, token untuk workspace yang sedang aktif.
    private function newPayment(Request $request, string $packageKey, ?int $workspaceId = null): Payment
    {
        $package = config("midtrans.packages.{$packageKey}");

        return Payment::create([
            'user_id' => $request->user()->id,
            'workspace_id' => $workspaceId ?? $request->user()->current_workspace_id,
            'package' => $packageKey,
            'tokens' => $package['tokens'],
            'amount' => $package['price'],
            'order_id' => 'IDEORA-' . now()->format('YmdHis') . '-' . Str::upper(Str::random(6)),
        ]);
    }

    // Minta kode QR ke Midtrans. Kalau gagal, qr_url tetap kosong dan halaman pembayaran
    // menampilkan tombol "Coba lagi", bukan halaman error 500.
    private function mintaQr(MidtransQrisService $midtrans, Payment $payment): void
    {
        try {
            $midtrans->createQr($payment);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // Pengguna hanya boleh membuka pembayaran miliknya sendiri.
    private function pastikanMilikSendiri(Request $request, Payment $payment): void
    {
        abort_unless((int) $payment->user_id === (int) $request->user()->id, 403);
    }
}
