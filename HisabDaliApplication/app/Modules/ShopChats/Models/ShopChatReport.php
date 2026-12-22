<?php

namespace App\Modules\ShopChats\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M20.04 What one side told HisabDali about a talk; written only by ChatReports. Added by hand (batch 17). */
class ShopChatReport extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public const REASONS = ['abuse', 'cheat', 'outside', 'private', 'other'];

    /** nothing: no rule was broken; warned: told to keep the rules; apart: the two cannot write to each other; stopped: the other one writes to nobody. */
    public const RESULTS = ['nothing', 'warned', 'apart', 'stopped'];

    protected $table = 'shop_chat_reports';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(ShopChat::class, 'shop_chat_id');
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

    public function auditType(): string
    {
        return 'shop_chat_report';
    }

    public function auditLabel(): string
    {
        return (string) __('shop_chat.reasons.'.$this->reason, [], 'bn');
    }
}
