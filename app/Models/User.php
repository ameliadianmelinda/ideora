<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Email sign-ups get a verification link (sent on Registered). Until the email is verified the account
 * works, but gets no welcome tokens, cannot send or accept workspace invites and cannot link another
 * person's Google account. Google sign-ups are verified right away.
 *
 * Admins (role "admin", made with `php artisan admin:create`) only use the admin panel at /admin:
 * they have no workspace. The role is not mass assignable, so no form can grant it.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_USER = 'user';

    public const ROLE_ADMIN = 'admin';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'github_id',
        'avatar',
        'current_workspace_id',
        'has_received_bonus',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Get all projects created by the user.
     */
    public function projects(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Project::class);
    }

    /**
     * Get the workspaces the user belongs to.
     */
    public function workspaces(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user')
                    ->withPivot('role')
                    ->withTimestamps();
    }

    /**
     * Get the current active workspace of the user.
     */
    public function currentWorkspace(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'current_workspace_id');
    }

    /**
     * Get the inboxes of the user.
     */
    public function inboxes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Inbox::class);
    }

    /**
     * Get the token transactions made by the user (in any workspace).
     */
    public function transactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkspaceTransaction::class);
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Where the user lands after signing in: admins have their own panel, everyone else the dashboard.
     */
    public function homePath(): string
    {
        return $this->isAdmin() ? '/admin' : '/dashboard';
    }

    /**
     * Projects of every workspace the user is in, last changed first (Beranda and Proyek).
     */
    public function accessibleProjects(): \Illuminate\Database\Eloquent\Collection
    {
        return Project::whereIn('workspace_id', $this->workspaces->pluck('id'))
            ->with(['techStacks', 'workspace'])
            ->withCount('screens')
            ->latest('updated_at')
            ->get();
    }
}
