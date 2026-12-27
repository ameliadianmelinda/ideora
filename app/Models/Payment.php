<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Payment extends Model
{
    protected $fillable = [
        'user_id', 'workspace_id', 'package', 'tokens', 'amount',
        'order_id', 'status', 'qr_url', 'expires_at', 'paid_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Workspace yang menerima tokennya. Kosong kalau workspace itu sudah dihapus.
    public function workspace()
    {
        return $this->belongsTo(Workspace::class);
    }

    // Nama paket untuk ditampilkan, misalnya "Paket Populer".
    public function packageName(): string
    {
        return config("midtrans.packages.{$this->package}.name", 'Paket ' . ucfirst($this->package));
    }

    // Status untuk panel admin: 'success', 'waiting' (QR masih bisa dibayar) atau 'failed'.
    // QR yang lewat batas waktu bisa masih 'pending' di database kalau halamannya ditutup, jadi waktunya ikut dicek.
    public function result(): string
    {
        return match (true) {
            $this->status === 'settlement' => 'success',
            $this->status === 'pending' && $this->qr_url && $this->expires_at?->isFuture() => 'waiting',
            default => 'failed',
        };
    }

    // Penjelasan untuk pembayaran yang gagal, kosong untuk yang lain.
    public function failReason(): ?string
    {
        return match (true) {
            $this->result() !== 'failed' => null,
            ! $this->qr_url => 'Kode QR tidak berhasil dibuat',
            default => 'Tidak dibayar sampai batas waktu habis',
        };
    }

    // Aturan yang sama dengan result(), untuk menyaring daftar.
    public function scopeWithResult(Builder $query, string $result): void
    {
        $waiting = fn (Builder $query) => $query->where('status', 'pending')->whereNotNull('qr_url')->where('expires_at', '>', now());

        match ($result) {
            'success' => $query->where('status', 'settlement'),
            'waiting' => $query->where($waiting),
            'failed' => $query->where('status', '!=', 'settlement')->where(fn (Builder $query) => $query
                ->where('status', '!=', 'pending')->orWhereNull('qr_url')->orWhereNull('expires_at')->orWhere('expires_at', '<=', now())),
        };
    }

    // Menandai tidak bisa dibayar lagi. Hanya yang masih pending, supaya pembayaran yang baru saja lunas tidak tertimpa.
    public function markAsExpired(): void
    {
        static::whereKey($this->id)->where('status', 'pending')->update(['status' => 'expire']);
    }

    // Menandai lunas, memasukkan tokennya, dan mengirim bukti ke Inbox pembeli.
    // Aman dipanggil berkali-kali (notifikasi Midtrans bisa datang dobel): tokennya tetap hanya masuk sekali.
    public function markAsPaid(): void
    {
        DB::transaction(function () {
            // Syaratnya ada di dalam UPDATE, jadi kalau dipanggil bersamaan hanya satu yang berhasil.
            $firstTime = static::whereKey($this->id)->where('status', '!=', 'settlement')
                ->update(['status' => 'settlement', 'paid_at' => now()]);

            $this->refresh();

            if (! $firstTime) {
                return;
            }

            // Kalau workspace tujuannya sudah dihapus, tokennya masuk ke workspace lain milik pembeli.
            $workspace = $this->workspace
                ?? $this->user->currentWorkspace
                ?? $this->user->workspaces()->first()
                ?? throw new \RuntimeException("Pembayaran {$this->order_id} sudah dibayar, tapi pembelinya tidak punya workspace.");

            $workspace->increment('tokens_balance', $this->tokens);
            $this->update(['workspace_id' => $workspace->id]);

            $name = $this->packageName();
            $price = 'Rp ' . number_format($this->amount, 0, ',', '.');

            // Harga di sini yang dihitung sebagai pendapatan di panel admin.
            WorkspaceTransaction::create([
                'workspace_id' => $workspace->id,
                'user_id' => $this->user_id,
                'type' => 'top_up',
                'amount' => $this->tokens,
                'price' => $this->amount,
                'description' => "Top Up: {$name} (+{$this->tokens} Token)",
            ]);

            Inbox::create([
                'user_id' => $this->user_id,
                'type' => 'billing',
                'sender' => 'Tagihan ideora',
                'avatar' => '💳',
                'avatar_bg' => 'bg-blue-500/10 text-blue-400 border border-blue-500/20',
                'subject' => "Top Up Token Berhasil - {$name} Ditambahkan 🌟",
                'content' => "Terima kasih atas pembelianmu!\n\nDetail Pembelian:\n- Paket: {$name}\n- Jumlah Token: +{$this->tokens} Token\n- Total Biaya: {$price} (Lunas)\n- ID Pembayaran: {$this->order_id}\n- Waktu Transaksi: " . $this->paid_at->format('d M Y, H:i') . " WIB\n\nSaldo token workspace '{$workspace->name}' sudah diperbarui. Cek halaman Token & harga untuk melihat sisa tokenmu.",
                'unread' => true,
            ]);
        });
    }
}
