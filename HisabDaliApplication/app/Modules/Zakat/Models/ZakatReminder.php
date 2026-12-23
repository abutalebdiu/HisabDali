<?php

namespace App\Modules\Zakat\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M13.19 The day a person wants to be reminded of zakat, for the own sheet or a business's. Written only by Support\Reminders. Added by hand (batch 26). */
class ZakatReminder extends Model
{
    use HasUuids;

    protected $table = 'zakat_reminders';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'told_for' => 'date:Y-m-d'];
    }
}
