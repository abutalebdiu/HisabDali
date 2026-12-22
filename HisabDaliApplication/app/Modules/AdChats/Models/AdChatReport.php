<?php

namespace App\Modules\AdChats\Models;

use App\Models\User;
use App\Modules\ShopChats\Models\ShopChatReport;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.06 What one side told HisabDali about a talk; written only by AdChatReports. Added by hand (batch 20). */
class AdChatReport extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public const REASONS = ['cheat', 'money_first', 'abuse', 'private', 'other'];

    /** The same as for talks with shops: nothing, warned, apart, stopped. */
    public const RESULTS = ShopChatReport::RESULTS;

    protected $table = 'ad_chat_reports';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AdChat::class, 'ad_chat_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }
}
