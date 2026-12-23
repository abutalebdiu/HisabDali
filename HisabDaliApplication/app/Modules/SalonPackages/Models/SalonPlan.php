<?php

namespace App\Modules\SalonPackages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SalonServices\Models\SalonService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** M42.03 What a salon offers to be paid ahead: a package ("10 facials for ৳8,000, 6 months") or a membership card (a fee, months, percent off). Made by the owner, none at the start. What was sold keeps its own copy. Added by hand (batch 26). */
class SalonPlan extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const PACKAGE = 'package';

    public const CARD = 'card';

    public const KINDS = [self::PACKAGE, self::CARD];

    public const ACTIVE = 'active';

    public const ARCHIVED = 'archived';

    protected $table = 'salon_plans';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'months' => 'integer', 'services_bp' => 'integer', 'goods_bp' => 'integer', 'back_percent' => 'integer'];
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(SalonService::class, 'salon_plan_services', 'plan_id', 'service_id')->withoutGlobalScope('business')
            ->withPivot('uses', 'sort')->orderBy('salon_plan_services.sort');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('salon_plans.status', self::ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function isCard(): bool
    {
        return $this->kind === self::CARD;
    }

    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->name_en) ? (string) $this->name_en : (string) $this->name;
    }

    public function auditType(): string
    {
        return 'salon_plan';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
