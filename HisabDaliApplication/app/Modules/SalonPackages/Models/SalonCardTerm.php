<?php

namespace App\Modules\SalonPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.03 One time a card was paid for: from a day to a day, with the percent off of that day. Written only by Cards. Added by hand (batch 26). */
class SalonCardTerm extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const RUNNING = 'running';

    public const CANCELLED = 'cancelled';

    public const REVERSED = 'reversed';

    protected $table = 'salon_card_terms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'services_bp' => 'integer', 'goods_bp' => 'integer', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(SalonCard::class, 'card_id')->withoutGlobalScope('business');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SalonPlan::class, 'plan_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->name_en) ? (string) $this->name_en : (string) $this->name;
    }
}
