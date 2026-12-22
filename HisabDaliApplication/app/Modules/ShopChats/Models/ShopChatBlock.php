<?php

namespace App\Modules\ShopChats\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M20.04 Who may not write to whom; written only by ChatBlocks. Added by hand (batch 17). */
class ShopChatBlock extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const SUPPORT = 'support';

    protected $table = 'shop_chat_blocks';

    protected $guarded = ['*'];
}
