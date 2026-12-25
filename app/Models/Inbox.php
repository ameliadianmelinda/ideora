<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inbox extends Model
{
    use HasFactory;

    /**
     * A question sent from the help popup. It belongs to the user who asked, is not listed in their inbox,
     * and admins read it in /admin/support. invitation_status holds SUPPORT_OPEN or SUPPORT_ANSWERED.
     */
    public const TYPE_SUPPORT = 'support';

    /** The team's answer: a normal unread inbox message for the user who asked. */
    public const TYPE_SUPPORT_REPLY = 'support_reply';

    public const SUPPORT_OPEN = 'open';

    public const SUPPORT_ANSWERED = 'answered';

    protected $fillable = [
        'user_id',
        'type',
        'sender',
        'avatar',
        'avatar_bg',
        'subject',
        'content',
        'unread',
        'workspace_id',
        'invitation_status',
    ];

    protected $casts = [
        'unread' => 'boolean',
    ];

    /**
     * Get the user who owns this inbox item.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the workspace associated with this inbox item (e.g. for invitations).
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
