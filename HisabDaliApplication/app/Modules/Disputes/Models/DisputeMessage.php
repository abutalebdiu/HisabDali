<?php

namespace App\Modules\Disputes\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M20.02 One thing somebody wrote or did in a dispute; only added, by Disputes. Added by hand (batch 16). */
class DisputeMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** HisabDali's own note: neither the buyer nor the seller sees it. */
    public const NOTE = 'note';

    protected $table = 'dispute_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['message_no' => 'integer'];
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(DisputePhoto::class)->orderBy('created_at')->orderBy('id');
    }
}
