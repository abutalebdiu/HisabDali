<?php

namespace App\Modules\MosquePay\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Funds\Models\Fund;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M48.03 One time of paying, one person or many. Written only by Support\Pays. Added by hand (batch 30). */
class MosquePayRun extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mosque_pay_runs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class)->withoutGlobalScope('business');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MosquePayment::class, 'run_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'mosque_pay_run';
    }

    public function auditLabel(): string
    {
        return (string) $this->paid_on?->toDateString();
    }
}
