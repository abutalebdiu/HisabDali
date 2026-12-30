<?php

namespace App\Modules\ServiceOffices\Models;

use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.16 A paid bill of an office written as an expense of its own business, by one press. Written only by Support\OfficeBooks. Added by hand (batch 48). */
class OfficeEntry extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_office_entries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'written_at' => 'datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Still in the books: not taken back there by hand. */
    public function stands(): bool
    {
        return $this->voucher !== null && $this->voucher->isPosted();
    }
}
