<?php

namespace App\Modules\CoopProfit\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\YearClose\Models\YearClose;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M49.05 The profit of one year and how it is shared. Written only by Support\ProfitShares. Added by hand (batch 31). */
class ProfitShare extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRAFT = 'draft';

    public const BOOKED = 'booked';

    public const UNDONE = 'undone';

    protected $table = 'coop_profit_shares';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'keep' => '{}', 'shares_by' => 'months'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'decided_on' => 'date:Y-m-d', 'booked_at' => 'datetime', 'undone_at' => 'datetime', 'keep' => 'array', 'shares_bp' => 'integer', 'people' => 'integer',
            'profit_paisa' => 'integer', 'reserve_paisa' => 'integer', 'bad_paisa' => 'integer', 'dev_paisa' => 'integer', 'other_paisa' => 'integer', 'losses_paisa' => 'integer', 'members_paisa' => 'integer'];
    }

    public function parts(): HasMany
    {
        return $this->hasMany(ProfitPart::class, 'share_id')->withoutGlobalScope('business');
    }

    public function close(): BelongsTo
    {
        return $this->belongsTo(YearClose::class, 'year_close_id')->withoutGlobalScope('business');
    }

    public function booker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    public function isBooked(): bool
    {
        return $this->state === self::BOOKED;
    }

    /** Its vouchers; more than one only when there are more members than lines on a voucher. */
    public function vouchers(): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $this->business_id)->where('voucher_type', 'coop_profit')->where('meta->share_id', (string) $this->getKey())->orderBy('number');
    }

    public function auditType(): string
    {
        return 'coop_profit_share';
    }

    public function auditLabel(): string
    {
        return (string) $this->year_name;
    }
}
