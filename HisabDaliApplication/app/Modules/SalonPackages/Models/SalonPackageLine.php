<?php

namespace App\Modules\SalonPackages\Models;

use App\Modules\SalonServices\Models\SalonService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.03 One service of a sold package: how many times it was bought, its part of the price, what is used and what was given up. The last use takes what rounding leaves. Written only by Packages. Added by hand (batch 26). */
class SalonPackageLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'salon_package_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['uses' => 'integer', 'paisa' => 'integer', 'used' => 'integer', 'used_paisa' => 'integer', 'gone' => 'integer', 'gone_paisa' => 'integer', 'sort' => 'integer'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SalonPackage::class, 'package_id')->withoutGlobalScope('business');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(SalonService::class, 'service_id')->withoutGlobalScope('business');
    }

    public function left(): int
    {
        return max(0, $this->uses - $this->used - $this->gone);
    }

    public function leftPaisa(): int
    {
        return max(0, $this->paisa - $this->used_paisa - $this->gone_paisa);
    }

    /** What the next use is worth. */
    public function nextWorth(): int
    {
        return $this->left() <= 1 ? $this->leftPaisa() : min($this->leftPaisa(), intdiv($this->paisa, max(1, $this->uses)));
    }
}
