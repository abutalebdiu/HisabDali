<?php

namespace App\Modules\EduFees\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M73.02, M74.02 Money of one guardian in one go. Whether it stands is read from its voucher. Written by Support\Receipts only. Added by hand (batch 43). */
class EduReceipt extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'edu_receipts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'amount_paisa' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(EduReceiptLine::class, 'receipt_id')->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers as v')->whereColumn('v.id', 'edu_receipts.voucher_id')->where('v.status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return $this->voucher?->isPosted() === true;
    }

    /** The number people see. */
    public function number(): string
    {
        return (string) $this->voucher?->number;
    }

    public function auditType(): string
    {
        return 'edu_receipt';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
