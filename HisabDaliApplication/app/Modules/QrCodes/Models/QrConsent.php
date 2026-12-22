<?php

namespace App\Modules\QrCodes\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M35.03 The owner agreed on a day that the farm's name may be shown, and perhaps took it back. Written by QrConsents; old rows stay. Added by hand (batch 18). */
class QrConsent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'qr_consents';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['given_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }

    public function withdrawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by');
    }

    public function auditType(): string
    {
        return 'qr_consent';
    }

    public function auditLabel(): string
    {
        return (string) $this->topic;
    }
}
