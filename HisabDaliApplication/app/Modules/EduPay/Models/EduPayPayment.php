<?php

namespace App\Modules\EduPay\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\EduBatches\Models\EduTeacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M74.04 Money one teacher got; it stands while its voucher stands. Written only by Support\Pays. Added by hand (batch 44). */
class EduPayPayment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'edu_pay_payments';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d', 'amount_paisa' => 'integer'];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(EduTeacher::class, 'teacher_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Only those whose voucher was not taken back. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'edu_pay_payments.voucher_id')->where('vouchers.status', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function auditType(): string
    {
        return 'edu_pay_payment';
    }

    public function auditLabel(): string
    {
        return (string) $this->teacher?->name();
    }
}
