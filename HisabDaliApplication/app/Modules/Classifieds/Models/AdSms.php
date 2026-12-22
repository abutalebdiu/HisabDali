<?php

namespace App\Modules\Classifieds\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** One SMS about an ad that HisabDali pays for. Written only by App\Modules\Classifieds\Support\AdSmsSender. Added by hand (batch 20). */
class AdSms extends Model
{
    use HasUuids;

    protected $table = 'ad_sms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['segments' => 'integer', 'scheduled_for' => 'datetime', 'sent_at' => 'datetime'];
    }
}
