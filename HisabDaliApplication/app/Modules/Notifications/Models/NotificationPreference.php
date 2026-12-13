<?php

namespace App\Modules\Notifications\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * M22.03 One push switch of one person: for all their businesses
 * (business_id NULL) or for one, and one group. Added by hand. No row means
 * on (FR-M22.03-07). Written only by Support\Preferences, which refuses the
 * security group (FR-M22.03-08).
 */
class NotificationPreference extends Model
{
    use HasUuids;

    protected $table = 'notification_preferences';

    protected $fillable = ['group_key', 'channel', 'enabled'];

    protected $attributes = [
        'channel' => 'push',
        'enabled' => true,
    ];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
