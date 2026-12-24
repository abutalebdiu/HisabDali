<?php

namespace App\Modules\CoopSavings\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M49.02 Money a member asked back: waiting for a second person, paid, refused, or dropped by who asked. Written only by Support\PayBacks. Added by hand (batch 30). */
class CoopSavingBack extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'coop_saving_backs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date', 'amount_paisa' => 'integer', 'yes' => 'boolean', 'answered_at' => 'datetime'];
    }

    public const WAITING = 'waiting';

    public const PAID = 'paid';

    public const REFUSED = 'refused';

    public const DROPPED = 'dropped';

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    public function auditType(): string
    {
        return 'coop_saving_back';
    }

    public function auditLabel(): string
    {
        return (string) $this->party?->name;
    }
}
