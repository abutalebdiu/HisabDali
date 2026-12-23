<?php

namespace App\Modules\SalonPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** M42.03 A package sold to a customer. What is left in it is money owed in services (2160). Written only by Packages. Added by hand (batch 26). */
class SalonPackage extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    public const RETURNED = 'returned';

    public const ENDED = 'ended';

    public const REVERSED = 'reversed';

    public const STATES = [self::RUNNING, self::FINISHED, self::RETURNED, self::ENDED, self::REVERSED];

    protected $table = 'salon_packages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'back_percent' => 'integer', 'sold_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalonPackageLine::class, 'package_id')->orderBy('sort');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(SalonPackageUse::class, 'package_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SalonPlanEvent::class, 'package_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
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

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('salon_packages.state', self::RUNNING);
    }

    /** Its last day is over (it may still have uses in it). */
    public function isOver(?string $day = null): bool
    {
        return $this->ends_on !== null && $this->ends_on->toDateString() < ($day ?? Carbon::now('Asia/Dhaka')->toDateString());
    }

    /** A use may be taken out of it today. */
    public function usable(?string $day = null): bool
    {
        return $this->state === self::RUNNING && ! $this->isOver($day);
    }

    public function leftUses(): int
    {
        return $this->state === self::REVERSED ? 0 : (int) $this->lines->sum(fn (SalonPackageLine $l) => $l->left());
    }

    /** What is still owed in services. */
    public function leftPaisa(): int
    {
        return $this->state === self::REVERSED ? 0 : (int) $this->lines->sum(fn (SalonPackageLine $l) => $l->leftPaisa());
    }

    /** The word for the list: over its date is not a state of its own. */
    public function stateLabel(): string
    {
        return (string) __('salon_packages.states.'.($this->state === self::RUNNING && $this->isOver() ? 'over' : $this->state));
    }

    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->name_en) ? (string) $this->name_en : (string) $this->name;
    }

    public function auditType(): string
    {
        return 'salon_package';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
