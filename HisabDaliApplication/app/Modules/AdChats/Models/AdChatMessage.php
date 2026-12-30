<?php

namespace App\Modules\AdChats\Models;

use App\Modules\AdChats\Support\AdOffers;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M80.06 One message of a talk, or one step of a price offer; only added, by AdChats. Added by hand (batch 20). */
class AdChatMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const TEXT = 'text';

    protected $table = 'ad_chat_messages';

    protected $guarded = ['*'];

    protected $attributes = ['what' => self::TEXT, 'warnings' => '[]', 'auto' => false];

    protected function casts(): array
    {
        return ['message_no' => 'integer', 'paisa' => 'integer', 'warnings' => 'array', 'auto' => 'boolean', 'created_at' => 'datetime'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AdChat::class, 'ad_chat_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(AdChatPhoto::class)->orderBy('created_at')->orderBy('id');
    }

    /** What stands in the talk, in the reader's language where it is ours. */
    public function words(): string
    {
        return match (true) {
            $this->what !== self::TEXT => (string) __('ad_chat.said.'.$this->what, ['price' => AdOffers::taka((int) $this->paisa)]),
            $this->ready !== null && is_string($text = __('ad_chat.ready.'.$this->side.'.'.$this->ready)) && ! str_starts_with($text, 'ad_chat.') => $text,
            default => (string) $this->body,
        };
    }
}
