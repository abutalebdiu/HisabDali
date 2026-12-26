<?php

namespace App\Modules\Serials\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M63.01 What happened to one piece, in order: came in, sold, came back, sent
 * back, gone, a new number. A move of a voucher that was taken back is
 * crossed out (undone_at) and stays. Added by hand (batch 38).
 */
class SerialMove extends Model
{
    use BelongsToBusiness;

    public const UPDATED_AT = null;

    public const KINDS = ['came', 'found', 'sold', 'came_back', 'sent_back', 'gone', 'number', 'dropped'];

    protected $table = 'serial_moves';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['undone_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }
}
