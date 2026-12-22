<?php

namespace App\Modules\AdChats\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.06 Who may not reach whom about ads; written only by AdChatBlocks. Added by hand (batch 20). */
class AdChatBlock extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'ad_chat_blocks';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['by_support' => 'boolean', 'created_at' => 'datetime'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function auditType(): string
    {
        return 'ad_chat_block';
    }

    public function auditLabel(): string
    {
        return '-';
    }
}
