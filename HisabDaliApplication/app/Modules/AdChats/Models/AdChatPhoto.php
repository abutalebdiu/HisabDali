<?php

namespace App\Modules\AdChats\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M80.06 A private picture of a talk; the file is on the private disk (AdChatPhotos). Added by hand (batch 20). */
class AdChatPhoto extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'ad_chat_photos';

    protected $guarded = ['*'];

    protected $hidden = ['path'];
}
