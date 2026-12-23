<?php

namespace App\Modules\LaundryPrices\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M43.02 A kind of clothes a laundry takes in. Written by App\Modules\LaundryPrices\Support\Catalog. Added by hand (batch 27). */
class LaundryGarment extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected $attributes = ['pieces' => 1, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['pieces' => 'integer', 'active' => 'boolean', 'sort' => 'integer'];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(LaundryPrice::class, 'garment_id')->withoutGlobalScope('business');
    }

    /** Name in the page language (or the one given). */
    public function label(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'en' && filled($this->name_en) ? (string) $this->name_en : (string) $this->name_bn;
    }

    public function auditType(): string
    {
        return 'laundry_garment';
    }

    public function auditLabel(): string
    {
        return (string) $this->name_bn;
    }
}
