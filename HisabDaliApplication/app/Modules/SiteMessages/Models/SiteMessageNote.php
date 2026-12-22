<?php

namespace App\Modules\SiteMessages\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an admin did with a message from the website, and the state after it. Added by hand (batch 20). */
class SiteMessageNote extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'site_message_notes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
