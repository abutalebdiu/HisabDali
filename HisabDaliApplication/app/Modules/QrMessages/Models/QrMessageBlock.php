<?php

namespace App\Modules\QrMessages\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M35.04 Whom a business (or, without a business, HisabDali for everybody)
 * does not want to hear: the message, the account if there was one, and the
 * network until the end of that day. Written only by QrMessageBlocks. Added
 * by hand (batch 23).
 */
class QrMessageBlock extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'qr_message_blocks';

    protected $guarded = ['*'];

    protected $hidden = ['user_id', 'network_hash'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(QrMessage::class, 'qr_message_id')->withoutGlobalScope('business');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by');
    }

    public function auditType(): string
    {
        return 'qr_message_block';
    }

    public function auditLabel(): string
    {
        return (string) $this->message?->number;
    }
}
