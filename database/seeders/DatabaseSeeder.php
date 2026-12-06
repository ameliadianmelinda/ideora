<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Create/get test user
        $user = User::updateOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => bcrypt('password'),
            ]
        );

        // 2. Create another user to own the external workspace
        $admin = User::updateOrCreate(
            ['email' => 'admin@airlangga.dev'],
            [
                'name' => 'Airlangga Dev Admin',
                'password' => bcrypt('password'),
            ]
        );

        // Seeded accounts count as verified (invites between them need verified emails)
        foreach ([$user, $admin] as $seeded) {
            $seeded->forceFill(['email_verified_at' => $seeded->email_verified_at ?? now()])->save();
        }

        // 3. Create active workspace for test user
        $workspace = \App\Models\Workspace::updateOrCreate(
            ['slug' => 'personal-workspace'],
            [
                'owner_id' => $user->id,
                'name' => 'Personal Workspace',
                'tokens_balance' => 20,
            ]
        );

        // Attach owner pivot
        if (!$user->workspaces()->where('workspace_id', $workspace->id)->exists()) {
            $user->workspaces()->attach($workspace->id, ['role' => 'owner']);
        }

        // Set active workspace
        $user->update([
            'current_workspace_id' => $workspace->id
        ]);

        // 4. Create external workspace for invitation testing
        $externalWs = \App\Models\Workspace::updateOrCreate(
            ['slug' => 'airlangga-dev'],
            [
                'owner_id' => $admin->id,
                'name' => 'Airlangga Dev',
                'tokens_balance' => 150,
            ]
        );
        
        if (!$admin->workspaces()->where('workspace_id', $externalWs->id)->exists()) {
            $admin->workspaces()->attach($externalWs->id, ['role' => 'owner']);
        }

        // Seed Projects
        $this->call(ProjectSeeder::class);

        // Associate all projects to the personal workspace and user
        \App\Models\Project::whereNull('workspace_id')->update([
            'user_id' => $user->id,
            'workspace_id' => $workspace->id
        ]);

        // 5. Seed Inbox Messages
        // Truncate inboxes to avoid duplicates
        \App\Models\Inbox::truncate();

        // System Inbox
        \App\Models\Inbox::create([
            'user_id' => $user->id,
            'type' => 'system',
            'sender' => 'Tim ideora',
            'avatar' => '🤖',
            'avatar_bg' => 'bg-zinc-800 text-zinc-400 border border-white/10',
            'subject' => 'Selamat datang di ideora! 🚀',
            'content' => "Halo!\n\nSelamat datang di ideora.\n\nKamu dapat 20 token gratis di workspace pribadimu. Itu cukup untuk membuat 2 proyek baru (10 token per proyek).\n\nKalau butuh bantuan, buka Bantuan di kanan atas dasbor. Selamat berkarya!",
            'unread' => true,
        ]);

        // Invitation Inbox
        \App\Models\Inbox::create([
            'user_id' => $user->id,
            'type' => 'invitation',
            'sender' => 'Airlangga Dev',
            'avatar' => '🤝',
            'avatar_bg' => 'bg-amber-500/10 text-amber-400 border border-amber-500/20',
            'subject' => 'Undangan Kolaborasi: Bergabung ke Workspace Airlangga Dev',
            'content' => "Airlangga Dev mengundang kamu untuk berkolaborasi di workspace proyek mereka.\n\nDengan bergabung, kamu bisa melihat, membuat, dan mengubah proyek bersama anggota tim lainnya.\n\nMau bergabung ke workspace ini?",
            'unread' => true,
            'workspace_id' => $externalWs->id,
            'invitation_status' => 'pending',
        ]);

        // Billing Top-Up Inbox (same wording as WorkspaceController::buyTokens)
        \App\Models\Inbox::create([
            'user_id' => $user->id,
            'type' => 'billing',
            'sender' => 'Tagihan ideora',
            'avatar' => '💳',
            'avatar_bg' => 'bg-blue-500/10 text-blue-400 border border-blue-500/20',
            'subject' => 'Top Up Token Berhasil - Paket Starter Ditambahkan 🌟',
            'content' => "Terima kasih atas pembelianmu!\n\nDetail Pembelian:\n- Paket: Paket Starter\n- Jumlah Token: +50 Token\n- Total Biaya: Rp 19.000 (Lunas)\n- Invoice ID: INV-20260705001-A\n- Waktu Transaksi: 05 Jul 2026, 14:30 WIB\n\nSaldo token workspace '{$workspace->name}' sudah diperbarui. Cek halaman Token & harga untuk melihat sisa tokenmu.",
            'unread' => false,
        ]);
    }
}
