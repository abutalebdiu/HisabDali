<?php

namespace App\Modules\ConBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ConProjects\Models\ConProject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M45.05 Security a contractor gave for a tender or a work: money (voucher con_security) or a bank guarantee, which is only written down. Written only by Support\Securities. Added by hand (batch 28). */
class ConSecurity extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['tender', 'performance', 'other'];

    public const FORMS = ['money', 'guarantee'];

    protected $table = 'con_securities';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'given_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'closed_on' => 'date:Y-m-d'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** What came back or did not. */
    public function steps(): HasMany
    {
        return $this->hasMany(ConMoneyEntry::class, 'security_id')->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at');
    }

    public function isMoney(): bool
    {
        return $this->form === 'money';
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('con_bills.security.kinds.'.$this->kind, [], $locale);
    }

    public function auditType(): string
    {
        return 'con_security';
    }

    public function auditLabel(): string
    {
        return $this->kindLabel('bn');
    }
}
