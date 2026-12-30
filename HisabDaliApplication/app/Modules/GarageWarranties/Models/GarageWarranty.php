<?php

namespace App\Modules\GarageWarranties\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.05 What the garage stands for after a bill. Written only by Support\Cover. Added by hand (batch 47). */
class GarageWarranty extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const COVERS = ['labour', 'labour_parts'];

    public const STANDS = 'stands';

    /** The bill was taken back, or it was written by mistake. */
    public const GONE = 'gone';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d', 'start_km' => 'integer', 'until_km' => 'integer', 'whole' => 'boolean'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(GarageVehicle::class, 'vehicle_id')->withoutGlobalScope('business');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(GarageJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(GarageBill::class, 'bill_id')->withoutGlobalScope('business');
    }

    /** Which work, in words. */
    public function workText(): string
    {
        return $this->whole ? (string) __('garage_warranties.whole') : (string) $this->name;
    }

    /** "12-01-2027 পর্যন্ত বা 48,000 কিমি পর্যন্ত, যেটা আগে আসে". */
    public function untilText(): string
    {
        return (string) __('garage_warranties.until.'.($this->until_km === null ? 'day' : ($this->until_on === null ? 'km' : 'both')), ['day' => Display::date($this->until_on), 'km' => Display::quantity($this->until_km ?? 0)]);
    }

    public function coversText(): string
    {
        return (string) __('garage_warranties.covers.'.$this->covers);
    }

    /** Not over on this day and at this meter; without a known meter only the day counts. */
    public function runs(string $day, ?int $km): bool
    {
        return $this->state === self::STANDS && ($this->until_on === null || $day <= $this->until_on->toDateString()) && ($this->until_km === null || $km === null || $km <= $this->until_km);
    }
}
