<?php

namespace App\Modules\FreeRenewals\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M47.05 One time something was renewed: from which last day to which, the expense and the draft made with it. Written only by Support\Renewals. Added by hand (batch 29). */
class FreeRenewalStep extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_renewal_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d', 'done_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function renewal(): BelongsTo
    {
        return $this->belongsTo(FreeRenewal::class, 'renewal_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FreeInvoice::class, 'invoice_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stands(): bool
    {
        return $this->undone_at === null;
    }

    /** The expense counts only while its voucher was not taken back. */
    public function costStands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function auditType(): string
    {
        return 'free_renewal_step';
    }

    public function auditLabel(): string
    {
        return (string) $this->renewal?->name;
    }
}
