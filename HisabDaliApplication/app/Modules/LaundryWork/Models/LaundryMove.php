<?php

namespace App\Modules\LaundryWork\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** M43.03 One press on one order: a step, ready, handed over, not found, spoilt, found again. Written by App\Modules\LaundryWork\Support\Work. Added by hand (batch 27). */
class LaundryMove extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const STEP = 'step';

    public const READY = 'ready';

    public const GIVE = 'give';

    public const MISSING = 'missing';

    public const DAMAGED = 'damaged';

    public const FOUND = 'found';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'pieces' => 'integer', 'made_at' => 'immutable_datetime', 'undone_at' => 'immutable_datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(LaundryOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    /** The pieces, each with where it was and where it went (pivot from_state, from_step, to_state, to_step). */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(LaundryPiece::class, 'laundry_move_pieces', 'move_id', 'piece_id')->withoutGlobalScope('business')->withPivot(['from_state', 'from_step', 'to_state', 'to_step'])->orderBy('no');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    /** "ইস্ত্রিতে গেছে", "তৈরি" */
    public function label(): string
    {
        return $this->kind === self::STEP ? (string) __('laundry_work.went.'.$this->step) : (string) __('laundry_work.kinds.'.$this->kind);
    }
}
