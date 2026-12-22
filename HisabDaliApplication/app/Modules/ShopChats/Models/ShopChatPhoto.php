<?php

namespace App\Modules\ShopChats\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M20.04 A private picture of a talk; the file is on the private disk (ChatPhotos). Added by hand (batch 17). */
class ShopChatPhoto extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'shop_chat_photos';

    protected $guarded = ['*'];
}
