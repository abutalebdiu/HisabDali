<?php

namespace App\Modules\ShopChats\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M20.04 One message of a talk; only added, by ShopChats. Added by hand (batch 17). */
class ShopChatMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'shop_chat_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['message_no' => 'integer', 'contact' => 'boolean'];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(ShopChat::class, 'shop_chat_id');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ShopChatPhoto::class)->orderBy('created_at')->orderBy('id');
    }
}
