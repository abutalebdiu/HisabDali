<?php

namespace App\Modules\MessMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M54.05 A month of a mess that was finished, with the figures of that hour. Written by Support\Months only. Added by hand (batch 33). */
class MessMonth extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const CLOSED = 'closed';

    public const OPEN = 'open';

    protected $table = 'mess_months';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['figures' => 'array', 'voucher_ids' => 'array', 'closed_at' => 'datetime', 'opened_at' => 'datetime'];
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
